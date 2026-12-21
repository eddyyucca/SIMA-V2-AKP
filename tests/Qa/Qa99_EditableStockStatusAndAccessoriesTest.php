<?php

namespace Tests\Qa;

use App\Filament\Pages\Reports;
use App\Filament\Resources\Accessories\Pages\ManageAccessories;
use App\Filament\Resources\Assets\Pages\EditAsset;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Filament\Resources\Components\Pages\ManageComponents;
use App\Filament\Resources\Consumables\Pages\ManageConsumables;
use App\Filament\Resources\Disposals\Pages\ManageDisposals;
use App\Models\Accessory;
use App\Models\AccessoryHandover;
use App\Models\Asset;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Employee;
use App\Models\Repair;
use App\Services\AccessoryHandoverService;
use App\Services\AssetService;
use App\Services\DisposalService;
use App\Support\BastDocument;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\QaTestCase;

/**
 * Accessories / Consumable / Komponen bisa diedit penuh (stok = koreksi tercatat), status aset bisa diubah manual dengan alasan,
 * stok keluar memuat beberapa model sekaligus, accessories kelengkapan muncul di BAST aset, dan slide laporan rapi untuk 1..n kategori.
 */
class Qa99_EditableStockStatusAndAccessoriesTest extends QaTestCase
{
    public static function kinds(): array
    {
        return [
            'accessory' => [ManageAccessories::class, fn () => Accessory::create(['name' => 'Mouse Q99', 'qty_total' => 10, 'min_qty' => 0, 'unit_price' => 50000]), 'qty_total', 'unit_price'],
            'consumable' => [ManageConsumables::class, fn () => Consumable::create(['name' => 'Kertas Q99', 'unit' => 'rim', 'qty' => 10, 'min_qty' => 0, 'unit_price' => 50000]), 'qty', 'unit_price'],
            'component' => [ManageComponents::class, fn () => Component::create(['name' => 'SSD Q99', 'qty_total' => 10, 'min_qty' => 0, 'price' => 50000]), 'qty_total', 'price'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kinds')]
    public function test_every_field_is_editable_and_stock_change_is_recorded_as_correction(string $page, \Closure $make, string $stockCol, string $priceCol): void
    {
        $this->as($this->staff());
        $item = $make();

        Livewire::test($page)->callAction(TestAction::make('edit')->table($item), [
            'name' => 'Nama Dikoreksi', $stockCol => 7, $priceCol => 65000, 'stock_reason' => 'Salah input stok awal',
        ])->assertHasNoActionErrors();

        $item->refresh();
        $this->assertSame('Nama Dikoreksi', $item->name);
        $this->assertEquals(7, $item->{$stockCol});
        $this->assertEquals(65000, $item->{$priceCol});
        if ($item instanceof Accessory || $item instanceof Component) $this->assertSame(7, (int) $item->qty_available);
        $m = $item->movements()->where('type', 'adjust')->latest('id')->first();
        $this->assertNotNull($m, 'selisih stok tercatat sebagai Koreksi');
        $this->assertEquals(-3, (float) $m->qty);
        $this->assertSame('Salah input stok awal', $m->notes);
    }

    public function test_stock_correction_requires_reason_and_cannot_drop_below_items_out(): void
    {
        $this->as($this->staff());
        $acc = Accessory::create(['name' => 'Charger Q99', 'qty_total' => 5, 'min_qty' => 0]);
        Livewire::test(ManageAccessories::class)->callAction(TestAction::make('edit')->table($acc), ['qty_total' => 4, 'stock_reason' => ''])
            ->assertHasActionErrors(['stock_reason' => 'required']);

        app(AccessoryHandoverService::class)->checkout(Employee::where('status', 'active')->firstOrFail(), [['item' => 'accessory:' . $acc->id, 'qty' => 3]]);
        Livewire::test(ManageAccessories::class)->callAction(TestAction::make('edit')->table($acc->fresh()), ['qty_total' => 2, 'stock_reason' => 'hitung fisik'])
            ->assertNotified('Perubahan tidak disimpan');
        $this->assertSame([5, 2], [(int) $acc->fresh()->qty_total, (int) $acc->fresh()->qty_available], 'tidak berubah: 3 unit sedang dipegang');

        // tanpa perubahan stok: alasan tidak wajib, tidak ada pergerakan koreksi
        Livewire::test(ManageAccessories::class)->callAction(TestAction::make('edit')->table($acc->fresh()), ['name' => 'Charger Q99 65W'])->assertHasNoActionErrors();
        $this->assertSame(0, $acc->movements()->where('type', 'adjust')->count());
    }

    public function test_header_stock_out_takes_two_or_more_models_in_one_document(): void
    {
        $this->as($this->staff());
        $a = Accessory::create(['name' => 'Mouse', 'brand_model' => 'Logitech M90', 'qty_total' => 5, 'min_qty' => 0]);
        $b = Accessory::create(['name' => 'Mouse', 'brand_model' => 'HP X200', 'qty_total' => 5, 'min_qty' => 0]);
        $emp = Employee::where('status', 'active')->firstOrFail();

        Livewire::test(ManageAccessories::class)->callAction('stock_out_header', [
            'lines' => [['item_id' => $a->id, 'qty' => 2], ['item_id' => $b->id, 'qty' => 1]], 'target' => 'employee', 'employee_id' => $emp->id,
        ])->assertHasNoActionErrors()->assertNotified();

        $h = AccessoryHandover::latest('id')->first();
        $this->assertSame(2, $h->items()->count(), 'dua model dalam satu BAST');
        $this->assertSame([3, 4], [(int) $a->fresh()->qty_available, (int) $b->fresh()->qty_available]);
    }

    public function test_manual_status_change_with_reason_and_guards(): void
    {
        $this->as($this->staff());
        $svc = app(AssetService::class);
        $a = $this->freeAsset();

        // langsung dari form edit: alasan wajib bila status diganti
        Livewire::test(EditAsset::class, ['record' => $a->getKey()])
            ->fillForm(['status' => 'repair'])->call('save')->assertHasFormErrors(['status_reason' => 'required']);
        $this->assertSame('available', $a->fresh()->status);
        Livewire::test(EditAsset::class, ['record' => $a->getKey()])
            ->fillForm(['status' => 'repair', 'status_reason' => 'Layar berkedip'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('repair', $a->fresh()->status);
        $this->assertSame(1, Repair::where('asset_id', $a->id)->where('status', '!=', 'done')->count(), 'tiket perbaikan dibuat');

        $svc->changeStatus($a->fresh(), 'available', 'Ternyata hanya kabel longgar');
        $this->assertSame('available', $a->fresh()->status);
        $this->assertSame(0, Repair::where('asset_id', $a->id)->where('status', '!=', 'done')->count(), 'tiket terbuka ditutup');
        $this->assertTrue(\Spatie\Activitylog\Models\Activity::where('subject_id', $a->id)->where('description', 'like', 'Status diubah manual%')->exists());

        foreach ([['deployed', 'belum punya pemegang'], ['disposed', 'tidak bisa dipilih manual'], ['available', 'sudah Tersedia']] as [$to, $msg]) {
            try { $svc->changeStatus($a->fresh(), $to, 'x'); $this->fail("$to harus ditolak"); }
            catch (\InvalidArgumentException $e) { $this->assertStringContainsString($msg, $e->getMessage()); }
        }
        $this->expectException(\InvalidArgumentException::class);
        $svc->changeStatus($a->fresh(), 'lost', '   ');
    }

    public function test_accessories_added_to_asset_appear_in_bast_equipment_and_can_be_removed(): void
    {
        $this->as($this->staff());
        $asset = $this->freeAsset();
        $emp = Employee::where('status', 'active')->firstOrFail();
        $svc = app(AssetService::class);
        $as = $svc->checkout($asset, $emp, ['condition' => 'good']);
        $charger = Accessory::create(['name' => 'Charger Q99', 'qty_total' => 4, 'min_qty' => 0]);
        $bag = Accessory::create(['name' => 'Tas Laptop Q99', 'qty_total' => 4, 'min_qty' => 0]);

        Livewire::test(ViewAsset::class, ['record' => $asset->getKey()])->callAction('add_accessories', [
            'lines' => [['accessory_id' => $charger->id, 'qty' => 1], ['accessory_id' => $bag->id, 'qty' => 1]],
        ])->assertHasNoActionErrors()->assertNotified();

        $asset->refresh();
        $this->assertSame(['Charger Q99', 'Tas Laptop Q99'], $asset->attachedAccessories()->map(fn ($r) => $r['accessory']->name)->sort()->values()->all());
        $this->assertSame(3, (int) $charger->fresh()->qty_available);
        $this->assertFalse($svc->equipmentOutdated($asset), 'BAST pemegang langsung diperbarui');
        $names = collect(BastDocument::build($as->fresh())['extras'])->pluck('name')->implode('|');
        $this->assertStringContainsString('Charger Q99', $names);
        $this->assertStringContainsString('Tas Laptop Q99', $names);

        Livewire::test(ViewAsset::class, ['record' => $asset->getKey()])->callAction('remove_accessories', ['accessory_id' => $bag->id, 'qty' => 1, 'condition' => 'good'])
            ->assertHasNoActionErrors();
        $this->assertSame(['Charger Q99'], $asset->fresh()->attachedAccessories()->map(fn ($r) => $r['accessory']->name)->all());
        $this->assertSame(4, (int) $bag->fresh()->qty_available);
        $this->assertStringNotContainsString('Tas Laptop Q99', collect(BastDocument::build($as->fresh())['extras'])->pluck('name')->implode('|'));
    }

    public function test_report_breakdown_stays_within_slide_rows_for_any_number_of_categories(): void
    {
        $mk = fn (string $cat, string $model, string $st) => (object) ['status' => $st, 'cat' => $cat, 'model' => $model];
        $key = fn ($a) => $a->cat;
        $sub = fn ($a) => $a->model;

        // 2 kategori: kategori + model terbanyak, tidak lebih dari TABLE_ROWS baris
        $two = collect([$mk('Laptop', 'A', 'deployed'), $mk('Laptop', 'A', 'available'), $mk('Laptop', 'B', 'repair'), $mk('PC', 'C', 'deployed')]);
        $rows = Reports::breakdown($two, $key, 'kategori', $sub);
        $this->assertLessThanOrEqual(Reports::TABLE_ROWS, count($rows));
        $this->assertSame(['Laptop', 'A', 'B', 'PC', 'C'], array_column($rows, 'label'));
        $this->assertSame([false, true, true, false, true], array_column($rows, 'sub'));
        $this->assertSame([3, 1, 1, 1, 0], [$rows[0]['total'], $rows[0]['used'], $rows[0]['spare'], $rows[3]['total'], $rows[3]['repair']]);

        // banyak kategori: TABLE_ROWS - 1 terbesar + "Lainnya", total tetap utuh
        $many = collect(range(1, Reports::TABLE_ROWS + 3))->flatMap(fn ($i) => array_fill(0, $i, $mk("K$i", 'M', 'deployed')));
        $rows = Reports::breakdown($many, $key, 'kategori', $sub);
        $this->assertCount(Reports::TABLE_ROWS, $rows);
        $this->assertStringStartsWith('Lainnya (4 kategori)', end($rows)['label']);
        $this->assertSame($many->count(), array_sum(array_column($rows, 'total')));
    }

    public function test_report_breakdown_counts_scrap_in_its_own_column(): void
    {
        $mk = fn (string $cat, string $st) => (object) ['status' => $st, 'cat' => $cat];
        $rows = Reports::breakdown(
            collect([$mk('Printer', 'deployed'), $mk('Printer', 'disposed'), $mk('Printer', 'lost'), $mk('Printer', 'repair'), $mk('Printer', 'available')]),
            fn ($a) => $a->cat, 'kategori'
        );

        // scrap punya kolom sendiri: tidak lagi menumpang di "Lainnya", dan tidak hilang dari total
        $this->assertSame(1, $rows[0]['scrap']);
        $this->assertSame(1, $rows[0]['other'], 'hanya hilang yang masuk Lainnya');
        $this->assertSame(5, $rows[0]['total']);
        $this->assertSame($rows[0]['total'], $rows[0]['used'] + $rows[0]['spare'] + $rows[0]['repair'] + $rows[0]['other'] + $rows[0]['scrap']);
    }

    public function test_scrap_has_status_tabs_and_detail_can_approve(): void
    {
        $this->as($this->admin());
        $d = app(DisposalService::class)->request($this->freeAsset()->id, 'Rusak total');
        Livewire::test(ManageDisposals::class)->assertSee('Menunggu')->set('activeTab', 'approved')->assertCanNotSeeTableRecords([$d])
            ->set('activeTab', 'pending')->assertCanSeeTableRecords([$d]);
        Livewire::test(ManageDisposals::class)->callAction(TestAction::make('approve')->table($d), ['method' => 'ewaste'])->assertHasNoActionErrors();
        $this->assertSame('approved', $d->fresh()->status);
    }

    public function test_dashboard_has_month_picker_without_low_stock_card_and_report_without_spare_panel(): void
    {
        $this->as($this->admin());
        $this->get(\App\Filament\Pages\Dashboard::getUrl())->assertOk()
            ->assertSee('Semua bulan')->assertSee('Pos belanja')->assertDontSee('Stok ≤ minimum');
        $this->get(Reports::getUrl())->assertOk()
            ->assertDontSee('SPARE STATUS')->assertSee('Komposisi Status')->assertDontSee('Nilai perolehan aktif');
    }

    public function test_edit_form_rejects_status_change_that_breaks_holder_rules(): void
    {
        $this->as($this->staff());
        $a = $this->freeAsset();
        Livewire::test(EditAsset::class, ['record' => $a->getKey()])
            ->fillForm(['status' => 'deployed', 'status_reason' => 'coba'])->call('save')
            ->assertNotified('Perubahan tidak disimpan');
        $this->assertSame('available', $a->fresh()->status, 'Dipakai tanpa pemegang ditolak');
    }
}
