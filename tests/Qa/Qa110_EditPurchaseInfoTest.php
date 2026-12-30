<?php

namespace Tests\Qa;

use App\Filament\Resources\Accessories\Pages\ManageAccessories;
use App\Filament\Resources\Components\Pages\ManageComponents;
use App\Filament\Resources\Consumables\Pages\ManageConsumables;
use App\Filament\Resources\Licenses\Pages\ManageLicenses;
use App\Models\Accessory;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\StockReceipt;
use App\Models\Vendor;
use App\Services\StockService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\QaTestCase;

/** Tanggal beli & No. PO bisa diubah dari form barang, dan selalu sama dengan pembelian terakhir di riwayat. */
class Qa110_EditPurchaseInfoTest extends QaTestCase
{
    /** @return array<string, array{class-string, class-string<Model>, string, string}> */
    public static function stockPages(): array
    {
        return [
            'accessories' => [ManageAccessories::class, Accessory::class, 'qty_total', 'unit_price'],
            'consumable' => [ManageConsumables::class, Consumable::class, 'qty', 'unit_price'],
            'komponen' => [ManageComponents::class, Component::class, 'qty_total', 'price'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->as($this->staff());
    }

    private function edit(string $page, Model $item, array $data)
    {
        return Livewire::test($page)->callAction(TestAction::make('edit')->table($item), $data);
    }

    /** Barang dengan dua pembelian: 10 hari lalu (PO-LAMA) dan 4 hari lalu (PO-BARU). */
    private function item(string $model): Model
    {
        $item = $model::create(['name' => 'Barang QA110', 'min_qty' => 1] + ($model === Consumable::class ? [] : ['qty_total' => 0]));
        foreach ([[10, 'PO-LAMA', 1000], [4, 'PO-BARU', 2000]] as [$days, $po, $price]) {
            app(StockService::class)->move($item, 'in', 5, ['vendor_id' => Vendor::firstOrFail()->id, 'unit_price' => $price, 'reference_no' => $po, 'received_at' => now()->subDays($days)->toDateString()]);
        }

        return $item->fresh();
    }

    #[DataProvider('stockPages')]
    public function test_editing_date_and_po_corrects_the_latest_purchase_only(string $page, string $model, string $stock, string $price): void
    {
        $item = $this->item($model);
        Livewire::test($page)->mountAction(TestAction::make('edit')->table($item))
            ->assertSchemaStateSet(['purchase_date' => now()->subDays(4)->toDateString(), 'reference_no' => 'PO-BARU']);

        $this->edit($page, $item, ['purchase_date' => now()->subDays(2)->toDateString(), 'reference_no' => 'PO-BENAR'])->assertHasNoActionErrors();

        $item->refresh();
        $this->assertSame([now()->subDays(2)->toDateString(), 'PO-BENAR', 2000.0, 10.0], [$item->purchase_date->toDateString(), $item->reference_no, (float) $item->{$price}, (float) $item->{$stock}]);
        $this->assertSame(['PO-LAMA', 'PO-BENAR'], $item->receipts()->orderBy('received_at')->pluck('reference_no')->all());
        $this->assertSame($item->purchase_date->toDateString(), $item->latestReceipt()->received_at->toDateString());
        $this->artisan('inventory:audit')->assertSuccessful();
    }

    #[DataProvider('stockPages')]
    public function test_imported_item_without_purchases_can_still_store_date_and_po(string $page, string $model, string $stock, string $price): void
    {
        $item = $model::create(['name' => 'Impor QA110', 'min_qty' => 0, $stock => 0]);
        DB::table($item->getTable())->where('id', $item->id)->update([$stock => 6] + ($stock === 'qty' ? [] : ['qty_available' => 6]));

        $this->edit($page, $item->fresh(), ['purchase_date' => '2025-03-10', 'reference_no' => 'PO-IMPOR'])->assertHasNoActionErrors();

        $item->refresh();
        $this->assertSame(['2025-03-10', 'PO-IMPOR', 6.0, 0], [$item->purchase_date->toDateString(), $item->reference_no, (float) $item->{$stock}, $item->receipts()->count()]);

        // Stok Masuk berikutnya memperbarui isian itu
        app(StockService::class)->move($item, 'in', 1, ['unit_price' => 900, 'reference_no' => 'PO-MASUK', 'received_at' => now()->toDateString()]);
        $item->refresh();
        $this->assertSame([now()->toDateString(), 'PO-MASUK', 900.0], [$item->purchase_date->toDateString(), $item->reference_no, (float) $item->{$price}]);
    }

    #[DataProvider('stockPages')]
    public function test_new_item_records_date_and_po_on_its_first_purchase(string $page, string $model, string $stock, string $price): void
    {
        Livewire::test($page)->callAction('create', ['name' => 'Baru QA110', $stock => 3, $price => 1500, 'purchase_date' => '2026-01-15', 'reference_no' => 'PO-AWAL'])->assertHasNoActionErrors();
        $receipt = $model::where('name', 'Baru QA110')->firstOrFail()->receipts()->sole();
        $this->assertSame(['2026-01-15', 'PO-AWAL', 1500.0], [$receipt->received_at->toDateString(), $receipt->reference_no, (float) $receipt->unit_price]);
        $this->assertSame('2026-01-15', $receipt->movement->moved_at->toDateString());

        // tanpa tanggal = hari ini
        Livewire::test($page)->callAction('create', ['name' => 'Baru QA110 B', $stock => 3])->assertHasNoActionErrors();
        $this->assertSame(now()->toDateString(), $model::where('name', 'Baru QA110 B')->firstOrFail()->purchase_date->toDateString());
    }

    public function test_saving_other_fields_leaves_purchases_untouched(): void
    {
        $item = $this->item(Consumable::class);
        $before = StockReceipt::orderBy('id')->get()->toArray();
        // harga barang lama yang sudah terlanjur berbeda dari riwayatnya tidak boleh diam-diam mengubah riwayat
        DB::table('consumables')->where('id', $item->id)->update(['unit_price' => 7777]);
        $this->edit(ManageConsumables::class, $item->fresh(), ['name' => 'Ganti nama QA110', 'min_qty' => 3])->assertHasNoActionErrors();
        $this->assertSame($before, StockReceipt::orderBy('id')->get()->toArray());
        $this->assertSame(['Ganti nama QA110', 7777.0], [$item->fresh()->name, (float) $item->fresh()->unit_price]);
    }

    public function test_purchase_date_is_validated(): void
    {
        $item = $this->item(Consumable::class);
        foreach ([null, now()->addDay()->toDateString(), now()->subDays(11)->toDateString()] as $bad) {
            $this->edit(ManageConsumables::class, $item, ['purchase_date' => $bad])->assertHasActionErrors(['purchase_date']);
        }
        // sama dengan tanggal pembelian sebelumnya masih boleh: pembelian ini tetap yang terakhir
        $this->edit(ManageConsumables::class, $item, ['purchase_date' => now()->subDays(10)->toDateString(), 'reference_no' => null])->assertHasNoActionErrors();
        $this->assertNull($item->fresh()->reference_no);
        $this->artisan('inventory:audit')->assertSuccessful();
    }

    public function test_correcting_the_history_updates_the_item(): void
    {
        $item = $this->item(Accessory::class);
        $item->latestReceipt()->update(['reference_no' => 'PO-DARI-RIWAYAT']);
        $this->assertSame('PO-DARI-RIWAYAT', $item->fresh()->reference_no);
        $item->latestReceipt()->delete();
        $this->assertSame(['PO-LAMA', now()->subDays(10)->toDateString()], [$item->fresh()->reference_no, $item->fresh()->purchase_date->toDateString()]);
    }

    public function test_license_po_can_be_edited(): void
    {
        $license = License::firstOrFail();
        $this->edit(ManageLicenses::class, $license, ['purchase_date' => '2026-02-01', 'po_pr_no' => 'PO-LIS-1'])->assertHasNoActionErrors();
        $this->assertSame(['2026-02-01', 'PO-LIS-1'], [$license->fresh()->purchase_date->toDateString(), $license->fresh()->po_pr_no]);
    }
}
