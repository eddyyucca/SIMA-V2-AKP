<?php

namespace Tests\Qa;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\AssetAssignments\Pages\ManageAssetAssignments;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Models\Location;
use App\Reports\ReportCatalog;
use App\Services\AssetService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Kolom "Dari" di riwayat pemegang mencatat lokasi asal yang sebenarnya, bukan selalu stok IT. */
class Qa105_AssignmentOriginLocationTest extends QaTestCase
{
    private function location(string $name): Location
    {
        return Location::where('name', $name)->first() ?? Location::create(['name' => $name]);
    }

    /** @return list<array{string, string, string}> jenis, dari, kepada; urut dari yang paling awal */
    private function history(Asset $asset): array
    {
        return AssetAssignment::where('asset_id', $asset->id)->orderBy('id')->get()
            ->map(fn (AssetAssignment $r) => [$r->type, $r->originName(), $r->destinationName()])->all();
    }

    /** Jeda waktu antarperpindahan supaya log audit tiap baris bisa dibedakan. */
    private function step(\Closure $move): AssetAssignment
    {
        $this->travel(1)->minutes();

        return $move(app(AssetService::class));
    }

    /** TRAP 2 -> stok -> GEREJA -> stok -> GEREJA; pengembalian lewat formulir di halaman aset. */
    private function moveAround(): Asset
    {
        $this->as($this->staff());
        $asset = $this->freeAsset();
        $asset->update(['location_id' => $this->location('Kantor Pusat')->id]);
        $this->location('ROOM SERVER');
        [$trap, $gereja] = [$this->location('TRAP 2'), $this->location('GEREJA')];
        $return = function () use ($asset) {
            $this->travel(1)->minutes();
            Livewire::test(ViewAsset::class, ['record' => $asset->id])->callAction('checkin')->assertHasNoActionErrors();
        };

        $this->step(fn ($s) => $s->checkout($asset->fresh(), null, ['location_id' => $trap->id]));
        $return();
        $this->step(fn ($s) => $s->checkout($asset->fresh(), null, ['location_id' => $gereja->id]));
        $return();
        $this->step(fn ($s) => $s->checkout($asset->fresh(), null, ['location_id' => $gereja->id]));

        return $asset->fresh();
    }

    private const EXPECTED = [
        ['checkout', 'Lokasi: Kantor Pusat', 'Lokasi: TRAP 2'],
        ['checkin', 'Lokasi: TRAP 2', 'ROOM SERVER'],
        ['checkout', 'ROOM SERVER', 'Lokasi: GEREJA'],
        ['checkin', 'Lokasi: GEREJA', 'ROOM SERVER'],
        ['checkout', 'ROOM SERVER', 'Lokasi: GEREJA'],
    ];

    public function test_history_records_the_location_an_asset_came_from(): void
    {
        $asset = $this->moveAround();
        $this->assertSame(self::EXPECTED, $this->history($asset));

        Livewire::test(ViewAsset::class, ['record' => $asset->id])->assertSeeInOrder(['Riwayat pemegang', 'Lokasi: GEREJA', 'Lokasi: TRAP 2', 'Lokasi: Kantor Pusat']);
        $sub = 'Lokasi: GEREJA → ROOM SERVER';
        Livewire::test(Dashboard::class)->assertSee($sub);
        $rows = array_values(array_filter(ReportCatalog::build('asset_history', [])[2], fn ($r) => $r[0] === $asset->asset_tag && $r[2] !== 'Perbaikan'));
        $this->assertSame(array_map(fn ($e) => [$e[1], $e[2]], self::EXPECTED), array_map(fn ($r) => [$r[3], $r[4]], $rows));
    }

    public function test_returned_asset_is_no_longer_recorded_at_the_old_location(): void
    {
        $this->as($this->staff());
        $asset = $this->freeAsset();
        $stock = $this->location('ROOM SERVER');
        $this->step(fn ($s) => $s->checkout($asset, null, ['location_id' => $this->location('GEREJA')->id]));
        $this->step(fn ($s) => $s->checkin($asset->fresh()));
        $this->assertSame($stock->id, $asset->fresh()->location_id);
    }

    public function test_return_to_another_location_and_employee_moves_keep_their_names(): void
    {
        $this->as($this->staff());
        $asset = $this->freeAsset();
        $asset->update(['location_id' => $this->location('Kantor Pusat')->id]);
        $emp = Employee::where('status', 'active')->firstOrFail();

        $this->step(fn ($s) => $s->checkout($asset->fresh(), $emp));
        $this->step(fn ($s) => $s->checkin($asset->fresh()));                                                      // lokasi tidak diganti = stok IT
        $this->step(fn ($s) => $s->checkout($asset->fresh(), $emp));
        $this->step(fn ($s) => $s->checkin($asset->fresh(), ['location_id' => $this->location('Cabang Palu')->id]));
        $this->step(fn ($s) => $s->checkout($asset->fresh(), $emp));

        $this->assertSame([
            ['checkout', 'Lokasi: Kantor Pusat', $emp->name],
            ['checkin', $emp->name, 'ROOM SERVER'],
            ['checkout', 'ROOM SERVER', $emp->name],
            ['checkin', $emp->name, 'Lokasi: Cabang Palu'],
            ['checkout', 'Lokasi: Cabang Palu', $emp->name],
        ], $this->history($asset));
    }

    public function test_list_can_be_searched_by_origin_location(): void
    {
        $asset = $this->moveAround();
        $rows = AssetAssignment::where('asset_id', $asset->id)->orderBy('id')->get();
        Livewire::test(ManageAssetAssignments::class)->searchTable('TRAP 2')
            ->assertCanSeeTableRecords([$rows[0], $rows[1]])->assertCanNotSeeTableRecords([$rows[2], $rows[3], $rows[4]]);
    }

    public function test_old_history_is_restored_from_the_audit_log(): void
    {
        $asset = $this->moveAround();
        $migration = require database_path('migrations/2026_12_28_000002_add_from_location_to_asset_assignments.php');
        DB::table('asset_assignments')->update(['from_location_id' => null]);
        $migration->backfill();
        $this->assertSame(self::EXPECTED, $this->history($asset));

        // tanpa log audit: hanya yang pasti (kembali dari penempatan tepat sebelumnya) yang diisi, sisanya tidak ditebak
        DB::table('asset_assignments')->update(['from_location_id' => null]);
        DB::table('activity_log')->delete();
        $migration->backfill();
        $this->assertSame(['ROOM SERVER', 'Lokasi: TRAP 2', 'ROOM SERVER', 'Lokasi: GEREJA', 'ROOM SERVER'], array_column($this->history($asset), 1));
    }

    public function test_old_returns_that_kept_the_placement_location_still_read_as_returned_to_stock(): void
    {
        $this->as($this->staff());
        $asset = $this->freeAsset();
        $gereja = $this->location('GEREJA');
        // formulir lama mengisi lokasi pengembalian dengan lokasi penempatan
        $this->step(fn ($s) => $s->checkout($asset, null, ['location_id' => $gereja->id]));
        $this->step(fn ($s) => $s->checkin($asset->fresh(), ['location_id' => $gereja->id]));
        $this->step(fn ($s) => $s->checkout($asset->fresh(), null, ['location_id' => $gereja->id]));
        $history = $this->history($asset);
        $this->assertSame(['checkin', 'Lokasi: GEREJA', 'ROOM SERVER'], $history[1]);
        $this->assertSame(['checkout', 'ROOM SERVER', 'Lokasi: GEREJA'], $history[2]);
    }
}
