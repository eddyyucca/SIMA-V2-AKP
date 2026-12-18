<?php

namespace Tests\Qa;

use App\Models\Asset;
use App\Models\Category;
use App\Services\DepreciationService;
use App\Support\DataVersion;
use App\Support\Thumb;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\QaTestCase;

/** Optimasi kecepatan: thumbnail foto, cache berversi (Dashboard/filter), dan indeks database. */
class Qa77_PerformanceTest extends QaTestCase
{
    private function fakePhoto(string $path, int $w = 1600, int $h = 900): void
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 30, 120, 200));
        ob_start(); imagepng($im); $png = (string) ob_get_clean();
        Storage::disk('public')->put($path, $png);
    }

    public function test_thumbnail_is_small_square_jpeg_and_served_by_route_then_statically(): void
    {
        $path = 'assets/qa77-' . uniqid() . '.png';
        $this->fakePhoto($path);

        $url = Thumb::url($path, 96);
        $this->assertStringContainsString('/thumb/96/' . $path, $url);                    // belum ada: lewat rute pembuat

        $this->as($this->admin());
        $res = $this->get($url)->assertOk();
        $this->assertSame('image/jpeg', $res->headers->get('content-type'));
        $this->assertStringContainsString('max-age=604800', $res->headers->get('cache-control'));

        $thumb = Thumb::relative($path, 96);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($thumb));
        $this->assertSame([96, 96], [$w, $h]);
        $this->assertLessThan(Storage::disk('public')->size($path) / 5, Storage::disk('public')->size($thumb));

        $this->assertStringContainsString('/storage/' . $thumb, Thumb::url($path, 96));   // sudah ada: berkas statis, tanpa PHP
        Storage::disk('public')->delete([$path, $thumb]);
    }

    public function test_thumbnail_rejects_bad_sizes_missing_files_and_path_traversal(): void
    {
        $this->as($this->admin());
        $this->get('/thumb/77/assets/x.png')->assertNotFound();
        $this->get('/thumb/96/assets/tidak-ada.png')->assertNotFound();
        $this->assertNull(Thumb::url('../../.env', 96));
        $this->assertNull(Thumb::make('../../.env', 96));
        $this->assertNull(Thumb::url(null));
        auth()->logout();
        $this->get('/thumb/96/assets/x.png')->assertRedirect();                              // wajib login
    }

    public function test_data_version_cache_is_refreshed_when_assets_change_but_not_on_agent_heartbeat(): void
    {
        $calls = 0;
        $key = 'qa77-' . uniqid();   // cache bertahan antar-run: kunci unik
        $get = function () use (&$calls, $key) { return DataVersion::remember($key, 600, function () use (&$calls) { $calls++; return Asset::count(); }); };
        $first = $get(); $get();
        $this->assertSame(1, $calls);                                                         // kedua kali dari cache

        $a = Asset::firstOrFail();
        $a->forceFill(['agent_last_seen' => now(), 'agent_status' => 'online'])->save();      // detak agen
        $get();
        $this->assertSame(1, $calls, 'detak agen tidak boleh menghapus cache');

        $a->update(['notes' => 'ubah ' . uniqid()]);                                          // perubahan data sungguhan
        $get();
        $this->assertSame(2, $calls);
        $this->assertSame($first, $get());
    }

    public function test_depreciation_totals_follow_data_changes_despite_cache(): void
    {
        $dep = app(DepreciationService::class);
        $before = $dep->totals(now());
        $this->assertSame($before, $dep->totals(now()));

        Asset::create(['asset_tag' => 'QA77-' . uniqid(), 'category_id' => Category::where('type', 'asset')->value('id'), 'brand' => 'X', 'model' => 'Y',
            'serial_number' => 'QA77' . uniqid(), 'purchase_date' => now()->subMonths(2)->toDateString(), 'purchase_price' => 12000000, 'status' => 'available', 'condition' => 'good', 'ownership' => 'owned']);
        $after = $dep->totals(now());
        $this->assertSame($before['count'] + 1, $after['count']);
        $this->assertGreaterThan($before['cost'], $after['cost']);
    }

    public function test_depreciation_profile_memo_notices_changed_inputs_and_returns_private_dates(): void
    {
        $dep = app(DepreciationService::class);
        $a = Asset::whereNotNull('purchase_date')->where('purchase_price', '>', 0)->firstOrFail();
        $p1 = $dep->profile($a);
        $p1['start']->addYears(5);                                                            // pemanggil mengubah salinannya
        $this->assertSame($a->purchase_date->copy()->startOfMonth()->toDateString(), $dep->profile($a)['start']->toDateString());

        $a->purchase_price = (float) $a->purchase_price * 2;
        $this->assertEquals(round($dep->profile($a)['cost'], 2), round((float) $a->purchase_price, 2));
    }

    public function test_foreign_key_and_search_indexes_exist(): void
    {
        $has = fn (string $table, string $col) => \DB::selectOne("select count(*) c from pg_index i join pg_class t on t.oid = i.indrelid join pg_attribute a on a.attrelid = t.oid and a.attnum = any(i.indkey) where t.relname = ? and a.attname = ?", [$table, $col])->c > 0;
        foreach ([['assets', 'category_id'], ['assets', 'employee_id'], ['assets', 'asset_model_id'], ['assets', 'location_id'], ['assets', 'brand_id'], ['asset_assignments', 'asset_id'], ['asset_assignments', 'to_employee_id']] as [$t, $c]) {
            $this->assertTrue($has($t, $c), "$t.$c belum berindeks");
        }
    }

    /** Cache produksi (database) melarang objek: nilai yang di-cache harus array/skalar, dan hasilnya tetap Collection setelah dibaca. */
    public function test_dashboard_cache_survives_real_serialization_without_objects(): void
    {
        config(['cache.stores.array.serialize' => true, 'cache.serializable_classes' => false]);
        Cache::purge('array');
        $this->as($this->admin());

        $dash = \Livewire\Livewire::test(\App\Filament\Pages\Dashboard::class)->instance();
        $fresh = $dash->departmentData();
        $cached = $dash->departmentData();                       // kedua kali dibaca dari cache yang benar-benar diserialisasi

        foreach (['rows', 'topCats', 'categories'] as $k) {
            $this->assertInstanceOf(\Illuminate\Support\Collection::class, $cached[$k]);
            $this->assertSame($fresh[$k]->all(), $cached[$k]->all());
        }
        $this->get(\App\Filament\Pages\Dashboard::getUrl())->assertOk();
        $this->get(\App\Filament\Pages\Dashboard::getUrl())->assertOk();   // request kedua: kena cache
        $dep = app(DepreciationService::class);
        $this->assertSame($dep->totals(now()), $dep->totals(now()));
    }
}
