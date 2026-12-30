<?php

namespace Tests\Qa;

use App\Filament\Resources\Consumables\Pages\ManageConsumables;
use App\Filament\Support\ComponentInstallAction;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\Location;
use App\Services\AssetService;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Kotak pilihan aset menampilkan keberadaan aset: tersedia, dipakai siapa / di mana, atau statusnya yang lain. */
class Qa106_AssetPickerStatusTest extends QaTestCase
{
    private function asset(array $over = []): Asset
    {
        $asset = $this->freeAsset();
        $asset->update($over + ['brand' => 'EPSON', 'model' => 'L15150', 'serial_number' => 'X7GT001234']);

        return $asset->fresh();
    }

    public function test_label_tells_whether_an_asset_is_available_or_who_or_where_it_is_used(): void
    {
        $this->as($this->staff());
        $stock = Location::firstOrCreate(['name' => 'ROOM SERVER']);
        $gereja = Location::create(['name' => 'GEREJA']);
        $emp = Employee::where('status', 'active')->firstOrFail();
        $asset = $this->asset(['location_id' => $stock->id]);
        $label = fn () => Asset::pickerOptions()[$asset->id];
        $head = "{$asset->asset_tag} — EPSON L15150 · SN X7GT001234 · ";

        $this->assertSame($head . 'Tersedia di ROOM SERVER', $label());

        app(AssetService::class)->checkout($asset->fresh(), null, ['location_id' => $gereja->id]);
        $this->assertSame($head . 'Dipakai di GEREJA', $label());

        app(AssetService::class)->checkin($asset->fresh());
        app(AssetService::class)->checkout($asset->fresh(), $emp);
        $this->assertSame($head . "Dipakai: {$emp->name}", $label());

        foreach (['borrowed' => "Dipinjam: {$emp->name}", 'repair' => "Dalam Perbaikan (pemegang: {$emp->name})", 'lost' => "Hilang (pemegang: {$emp->name})"] as $status => $note) {
            DB::table('assets')->where('id', $asset->id)->update(['status' => $status]);
            $this->assertSame($head . $note, $label());
        }
        DB::table('assets')->where('id', $asset->id)->update(['status' => 'disposed', 'employee_id' => null]);
        $this->assertSame($head . 'Scrap', $label());
        DB::table('assets')->where('id', $asset->id)->update(['status' => 'available', 'location_id' => null]);
        $this->assertSame($head . 'Tersedia', $label());
    }

    public function test_serial_number_is_part_of_the_label_so_the_search_box_finds_it(): void
    {
        $asset = $this->asset();
        $head = "{$asset->asset_tag} — EPSON L15150";
        foreach (['PF3K9' => ' · SN PF3K9', 'SN-LNV-0001' => ' · SN-LNV-0001', '-' => '', '' => ''] as $serial => $shown) {
            $asset->update(['serial_number' => $serial]);
            $this->assertStringStartsWith("{$head}{$shown} · Tersedia", Asset::pickerOptions()[$asset->id]);
        }
    }

    public function test_stock_out_to_a_device_shows_the_note(): void
    {
        $this->as($this->staff());
        $asset = $this->asset();
        Livewire::test(ManageConsumables::class)
            ->mountAction('stock_out_header')
            ->setActionData(['target' => 'asset'])
            ->assertFormFieldExists('asset_id', checkFieldUsing: fn (Select $f) => $f->getOptions()[$asset->id] === $asset->optionLabel());
    }

    public function test_every_asset_picker_uses_the_same_label_without_a_query_per_row(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $this->assertStringNotContainsString('[$a->id => "{$a->asset_tag}', file_get_contents($file->getPathname()), $file->getPathname());
        }

        DB::enableQueryLog();
        $options = ComponentInstallAction::assetOptions();
        $this->assertGreaterThan(5, count($options));
        $this->assertLessThanOrEqual(4, count(DB::getQueryLog()));
    }
}
