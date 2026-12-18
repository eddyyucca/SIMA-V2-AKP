<?php

namespace Tests\Qa;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ImportAssets;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Category;
use App\Models\Component;
use App\Models\Employee;
use App\Models\ITRequest;
use App\Models\Location;
use App\Reports\ReportCatalog;
use App\Services\AssetService;
use App\Services\Hris\EmployeeDirectory;
use App\Services\StockService;
use App\Services\WeeklyReportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PhpOffice\PhpPresentation\Shape\Table;
use Tests\QaTestCase;

/** Regresi hasil pemeriksaan kode menyeluruh. */
class Qa101_CodeReviewFixesTest extends QaTestCase
{
    /** Cache seperti di produksi: tersimpan di database dan objek tidak boleh dibaca kembali (serializable_classes = false). */
    private function useProductionCache(): void
    {
        config(['cache.default' => 'database', 'cache.serializable_classes' => false]);
        Cache::purge('database');
        Cache::flush();
    }

    private function fakeHris(): void
    {
        config(['services.hris.url' => 'http://hris.test', 'services.hris.token' => 'tok']);
        Http::fake(['hris.test/*' => Http::sequence()
            ->push(['data' => [
                ['id' => 1, 'employee_no' => '9990001', 'nik_aliases' => ['7770001'], 'name' => 'KARYAWAN SATU', 'is_active' => true],
                ['id' => 2, 'employee_no' => '0990002', 'nik_aliases' => [], 'name' => 'KARYAWAN DUA', 'is_active' => true],
            ], 'meta' => ['last_page' => 1]])
            ->whenEmpty(Http::response('mati', 500))]);
        EmployeeDirectory::$lastError = null;
    }

    private function placedAsset(): Asset
    {
        $asset = $this->freeAsset();
        app(AssetService::class)->checkout($asset, null, ['location_id' => Location::value('id'), 'condition' => 'good']);

        return $asset->fresh();
    }

    public function test_dashboard_department_card_is_read_back_from_the_production_cache(): void
    {
        $this->as($this->staff());
        $this->useProductionCache();

        $first = Livewire::test(Dashboard::class)->assertOk()->instance()->departmentData();
        $second = Livewire::test(Dashboard::class)->assertOk()->instance()->departmentData();   // kali ini dari cache

        $this->assertNotEmpty($second['rows']);
        $this->assertInstanceOf(Collection::class, $second['rows']);
        $this->assertEquals($first['rows']->all(), $second['rows']->all());
    }

    public function test_hris_directory_survives_the_production_cache(): void
    {
        $this->useProductionCache();
        $this->fakeHris();

        $this->assertSame('KARYAWAN SATU', app(EmployeeDirectory::class)->find('9990001')->name);

        $dir = app(EmployeeDirectory::class);
        $this->assertInstanceOf(Collection::class, $dir->all());
        $this->assertSame('KARYAWAN SATU', $dir->find('9990001')->name);
        $this->assertSame('KARYAWAN SATU', $dir->find('7770001')->name, 'NIK alias');
        $this->assertSame('0990002', $dir->find('0990002')->employee_no, 'nol di depan NIK tidak hilang');
        Http::assertSentCount(1);
    }

    public function test_hris_directory_falls_back_to_the_stale_copy_when_hris_is_down(): void
    {
        $this->useProductionCache();
        $this->fakeHris();
        app(EmployeeDirectory::class)->all();

        $this->travel((int) config('services.hris.cache_ttl', 300) + 60)->seconds();

        $this->assertSame('KARYAWAN DUA', app(EmployeeDirectory::class)->find('0990002')?->name);
        $this->assertStringContainsString('500', (string) EmployeeDirectory::$lastError);
    }

    public function test_one_broken_import_row_does_not_lose_the_other_rows(): void
    {
        $this->as($this->staff());
        $csv = "kategori,merek,model,serial_number,tanggal_beli,harga\n"
            . "Laptop,Lenovo,Baris Baik 1,CR-IMP-1,2026-01-05,8500000\n"
            . "Laptop,Lenovo,Harga Kebesaran,CR-IMP-2,2026-01-05,999999999999999999999\n"       // ditolak database
            . "Laptop,Lenovo,Tanggal Salah,CR-IMP-3,bukan tanggal,8500000\n"
            . "Laptop,Lenovo,Harga Teks,CR-IMP-4,2026-01-05,Rp 8.500.000\n"
            . "Laptop,Lenovo,Baris Baik 2,CR-IMP-5,2026-01-05,9000000\n";

        $t = Livewire::test(ImportAssets::class)->set('file', UploadedFile::fake()->createWithContent('aset.csv', $csv))->call('import')->assertOk();

        $this->assertSame(2, $t->get('imported'));
        $this->assertEqualsCanonicalizing(['CR-IMP-1', 'CR-IMP-5'], Asset::where('serial_number', 'like', 'CR-IMP-%')->pluck('serial_number')->all());
        $errors = $t->get('errors_list');
        $this->assertCount(3, $errors);
        $this->assertStringStartsWith('Baris 3:', $errors[0]);
        $this->assertStringNotContainsString('SQLSTATE', implode(' ', $errors), 'pesan database mentah tidak ditampilkan ke pengguna');
        $this->assertStringContainsString('harga', $errors[2]);
    }

    public function test_rental_import_row_with_an_invalid_date_is_reported_not_fatal(): void
    {
        $this->as($this->staff());
        $csv = "kategori,merek,model,serial_number,kepemilikan,sewa_mulai,sewa_berakhir\n"
            . "Laptop,Lenovo,Sewa Salah,CR-RENT-1,sewa,besok-besok,2027-01-01\n";

        $t = Livewire::test(ImportAssets::class)->set('file', UploadedFile::fake()->createWithContent('aset.csv', $csv))->call('import')->assertOk();

        $this->assertSame(0, $t->get('imported'));
        $this->assertCount(1, $t->get('errors_list'));
    }

    public function test_asset_placed_at_a_location_must_be_checked_in_before_it_becomes_available(): void
    {
        $this->as($this->staff());
        $svc = app(AssetService::class);
        $a = $this->placedAsset();

        try {
            $svc->changeStatus($a, 'available', 'salah input');
            $this->fail('aset yang masih ditempatkan harus lewat Checkin');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Checkin', $e->getMessage());
        }

        // perbaikan / hilang lalu kembali Dipakai di lokasi yang sama
        $svc->changeStatus($a->fresh(), 'lost', 'tidak ketemu');
        $svc->changeStatus($a->fresh(), 'deployed', 'ternyata ada');
        $this->assertTrue($a->fresh()->isPlacedAtLocation());
    }

    public function test_found_asset_returns_to_its_location(): void
    {
        $this->as($this->staff());
        $a = $this->placedAsset();
        $a->update(['status' => 'lost']);

        Livewire::test(ViewAsset::class, ['record' => $a->getKey()])->callAction('found');

        $this->assertSame('deployed', $a->fresh()->status);
        $this->assertTrue($a->fresh()->isPlacedAtLocation());
    }

    public function test_available_asset_counts_as_unheld_even_after_an_old_placement(): void
    {
        $a = $this->placedAsset();
        $a->update(['status' => 'available']);      // data lama dari sebelum aturan Checkin

        $this->assertTrue(Asset::unheld()->whereKey($a->id)->exists());
    }

    public function test_audit_accepts_assets_placed_at_a_location_and_components_taken_out(): void
    {
        $this->as($this->staff());
        $this->placedAsset();
        $c = Component::where('qty_available', '>', 1)->firstOrFail();
        app(StockService::class)->move($c, 'out', 1, ['reason' => 'uji audit']);

        $this->artisan('inventory:audit')->assertSuccessful();
    }

    public function test_unknown_stock_movement_type_is_a_business_error(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(StockService::class)->move(Accessory::firstOrFail(), 'salah', 1);
    }

    public function test_asset_history_report_is_chronological_across_years(): void
    {
        $a = $this->freeAsset();
        $emp = Employee::where('status', 'active')->firstOrFail();
        foreach (['2031-02-01 08:00:00', '2030-12-31 08:00:00'] as $i => $at) {
            AssetAssignment::create(['asset_id' => $a->id, 'type' => 'checkout', 'to_employee_id' => $emp->id, 'assigned_at' => $at, 'bast_number' => 'UJI/URUT/' . $i, 'condition' => 'good']);
        }

        [, , $rows] = ReportCatalog::build('asset_history', []);

        $times = collect($rows)->where(0, $a->asset_tag)->pluck(1)->filter(fn ($t) => str_contains($t, '/203'))->values()->all();
        $this->assertSame(['31/12/2030 08:00', '01/02/2031 08:00'], $times);
        $this->assertCount(6, $rows[0], 'kolom tetap sesuai judul');
    }

    public function test_weekly_report_row_numbers_continue_across_slides(): void
    {
        $start = now()->startOfWeek();
        for ($i = 1; $i <= 11; $i++) {
            ITRequest::create(['type' => 'WO', 'title' => "UJI-WO-{$i}", 'requester_name' => 'Uji', 'nik' => '1', 'department' => 'IT', 'description' => 'x', 'status' => 'Pending', 'qty' => 1]);
        }

        $numbers = [];
        foreach (app(WeeklyReportService::class)->generate($start, $start->copy()->endOfWeek())->getAllSlides() as $slide) {
            foreach ($slide->getShapeCollection() as $shape) {
                if (! $shape instanceof Table || ! str_starts_with($shape->getRow(1)->getCell(1)->getPlainText(), 'UJI-WO-')) {
                    continue;
                }
                foreach (array_slice($shape->getRows(), 1) as $row) {
                    $numbers[] = (int) $row->getCell(0)->getPlainText();
                }
            }
        }

        $this->assertSame(range(1, count($numbers)), $numbers);
        $this->assertGreaterThanOrEqual(11, count($numbers));
    }

    public function test_document_downloads_also_require_the_initial_password_to_be_changed(): void
    {
        $u = $this->staff();
        $u->forceFill(['must_change_password' => true])->save();

        $this->as($u)->get(route('template.assets'))->assertRedirect(\App\Filament\Pages\ChangePassword::getUrl());
    }

    /** Aset yang sudah ditautkan keluar dari saringan; penomoran halaman berbasis offset dulu melewatkan baris setelah 1000 pertama. */
    public function test_link_models_command_does_not_skip_rows_beyond_the_first_thousand(): void
    {
        $category = Category::create(['name' => 'Laptop Massal', 'type' => 'asset', 'code_prefix' => 'LMS']);
        $rows = array_map(fn (int $i) => [
            'asset_tag' => sprintf('LMS-%05d', $i), 'category_id' => $category->id, 'brand' => 'Lenovo', 'model' => 'ThinkPad E14',
            'status' => 'available', 'condition' => 'good', 'ownership' => 'owned', 'created_at' => now(), 'updated_at' => now(),
        ], range(1, 1001));
        foreach (array_chunk($rows, 500) as $part) DB::table('assets')->insert($part);

        $this->artisan('assets:link-models')->assertSuccessful();

        $this->assertSame(0, Asset::where('category_id', $category->id)->whereNull('asset_model_id')->count());
    }
}
