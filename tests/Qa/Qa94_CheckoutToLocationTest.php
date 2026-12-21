<?php

namespace Tests\Qa;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanPage;
use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Models\Location;
use App\Services\AssetService;
use App\Support\BastDocument;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Checkout ke lokasi: penerima opsional, status tetap Dipakai, lokasi tujuan wajib bila tanpa penerima, dan tanpa penerima tidak ada BAST. */
class Qa94_CheckoutToLocationTest extends QaTestCase
{
    private function place(?Asset $asset = null): array
    {
        $this->as($this->staff());
        $asset ??= $this->freeAsset();
        $loc = Location::where('id', '!=', (int) $asset->location_id)->firstOrFail();
        $row = app(AssetService::class)->checkout($asset, null, ['location_id' => $loc->id, 'condition' => 'good']);
        return [$asset->fresh(), $loc, $row];
    }

    public function test_checkout_without_recipient_requires_a_target_location(): void
    {
        $this->as($this->staff());
        $a = $this->freeAsset();
        $this->expectException(\InvalidArgumentException::class);
        app(AssetService::class)->checkout($a, null, ['condition' => 'good']);
    }

    public function test_checkout_to_location_keeps_status_deployed_without_holder(): void
    {
        [$a, $loc, $row] = $this->place();

        $this->assertSame('deployed', $a->status);
        $this->assertNull($a->employee_id);
        $this->assertSame($loc->id, $a->location_id);
        $this->assertNull($row->to_employee_id);
        $this->assertTrue($a->isPlacedAtLocation());
    }

    public function test_placement_without_a_recipient_has_no_bast_but_is_still_recorded(): void
    {
        [$a, , $row] = $this->place();

        // penempatan ke lokasi bukan serah terima: tanpa nomor, tanda tangan, dan PDF
        $this->assertNull($row->bast_number);
        $this->assertNull($row->bast_pdf_path);
        $this->assertNull($row->signature_receiver_path);
        $this->assertFalse($row->hasDocument());
        $this->assertFalse(AssetAssignment::query()->withDocument()->whereKey($row->id)->exists());

        // riwayatnya tetap tercatat pada asetnya
        $this->assertTrue($a->assignments()->whereKey($row->id)->exists());
    }

    public function test_handover_with_a_recipient_still_gets_a_bast(): void
    {
        $this->as($this->staff());
        $emp = Employee::where('status', 'active')->firstOrFail();
        $row = app(AssetService::class)->checkout($this->freeAsset(), $emp, ['condition' => 'good']);

        $this->assertNotEmpty($row->bast_number);
        $this->assertTrue($row->hasDocument());
        $this->assertTrue(AssetAssignment::query()->withDocument()->whereKey($row->id)->exists());
        $this->assertSame($emp->name, BastDocument::build($row->fresh('to'))['taker']['name']);
    }

    public function test_checkout_with_recipient_still_works_and_resigned_is_still_refused(): void
    {
        $this->as($this->staff());
        $emp = Employee::where('status', 'active')->firstOrFail();
        $a = $this->freeAsset();
        $row = app(AssetService::class)->checkout($a, $emp, ['condition' => 'good']);
        $this->assertSame($emp->id, $a->fresh()->employee_id);
        $this->assertSame($emp->id, $row->to_employee_id);
        $this->assertFalse($a->fresh()->isPlacedAtLocation());

        $emp->update(['status' => 'resigned']);
        $this->expectException(\InvalidArgumentException::class);
        app(AssetService::class)->checkout($this->freeAsset(), $emp, ['condition' => 'good']);
    }

    public function test_placed_asset_can_be_checked_in_back_to_stock(): void
    {
        [$a] = $this->place();
        app(AssetService::class)->checkin($a, ['condition' => 'good']);
        $a = $a->fresh();
        $this->assertSame('available', $a->status);
        $this->assertFalse($a->isPlacedAtLocation());
    }

    public function test_placed_asset_is_not_unheld_and_is_found_by_its_own_filter(): void
    {
        [$a] = $this->place();
        $this->assertFalse(Asset::unheld()->whereKey($a->id)->exists());
        $this->assertTrue(Asset::placedAtLocation()->whereKey($a->id)->exists());

        $list = fn () => Livewire::test(ListAssets::class)->set('tableRecordsPerPage', 100);
        $list()->filterTable('di_lokasi', true)->assertCanSeeTableRecords([$a]);
        $list()->filterTable('tanpa_pemegang', true)->assertCanNotSeeTableRecords([$a]);
    }

    public function test_dashboard_does_not_count_placed_assets_as_deployed_without_name(): void
    {
        $this->as($this->staff());
        $nh = fn () => collect(Livewire::test(Dashboard::class)->instance()->statusMatrix('category')['rows'] ?? [])->sum('deployed_nh');
        $before = $nh();
        $this->place();
        $this->assertSame($before, $nh(), 'aset yang sengaja ditempatkan di lokasi bukan anomali');
    }

    public function test_view_asset_checkout_action_allows_empty_recipient_but_requires_location(): void
    {
        $this->as($this->staff());
        $a = $this->freeAsset();
        $loc = Location::where('id', '!=', (int) $a->location_id)->firstOrFail();

        Livewire::test(ViewAsset::class, ['record' => $a->id])
            ->callAction('checkout', ['employee_id' => null, 'location_id' => null, 'condition' => 'good'])
            ->assertHasActionErrors(['location_id']);
        $this->assertSame('available', $a->fresh()->status);

        Livewire::test(ViewAsset::class, ['record' => $a->id])
            ->callAction('checkout', ['employee_id' => null, 'location_id' => $loc->id, 'condition' => 'good'])
            ->assertHasNoActionErrors();
        $this->assertTrue($a->fresh()->isPlacedAtLocation());
    }

    public function test_scan_card_marks_asset_placed_at_location(): void
    {
        [$a, $loc] = $this->place();
        $card = ScanPage::assetCard($a);
        $this->assertTrue($card['placed']);
        $this->assertNull($card['holder']);
        $this->assertSame($loc->name, $card['location']);
    }
}
