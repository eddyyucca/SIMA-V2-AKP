<?php

namespace Tests\Qa;

use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Filament\Resources\Locations\Pages\ManageLocations;
use App\Models\Asset;
use App\Support\PerPage;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Opsi baris per halaman Filament: 50/100/300/500; "Semua" hanya untuk tabel kecil (hasil ukur: 3.004 aset melampaui memory_limit). */
class Qa95_PerPageOptionsTest extends QaTestCase
{
    public function test_small_table_offers_all_and_defaults_to_50(): void
    {
        $this->as($this->admin());
        $t = Livewire::test(ManageLocations::class)->instance()->getTable();
        $this->assertSame([50, 100, 300, 500, 'all'], $t->getPaginationPageOptions());
        $this->assertSame(50, $t->getDefaultPaginationPageOption());
    }

    public function test_large_table_drops_all(): void
    {
        $this->as($this->admin());
        $base = Asset::firstOrFail()->toArray();
        unset($base['id'], $base['created_at'], $base['updated_at'], $base['deleted_at']);
        $have = Asset::count();
        $rows = [];
        for ($i = 0; $have + $i <= PerPage::FILAMENT_ALL_LIMIT + 5; $i++) {
            $r = $base;
            $r['asset_tag'] = 'PP-' . $i;
            $r['serial_number'] = 'PPSN' . $i;
            foreach ($r as $k => $v) if (is_array($v)) $r[$k] = json_encode($v);
            $rows[] = $r;
        }
        foreach (array_chunk($rows, 300) as $c) DB::table('assets')->insert($c);

        $opts = Livewire::test(ListAssets::class)->instance()->getTable()->getPaginationPageOptions();
        $this->assertSame([50, 100, 300, 500], $opts);
    }
}
