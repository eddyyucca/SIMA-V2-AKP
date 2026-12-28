<?php

namespace Tests\Qa;

use App\Filament\Pages\ImportAssets;
use App\Filament\Resources\Assets\AssetResource;
use App\Filament\Resources\Assets\Pages\CreateAsset;
use App\Filament\Resources\Assets\Pages\EditAsset;
use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Component;
use App\Reports\AssetListReport;
use App\Reports\ReportCatalog;
use App\Services\AccessoryHandoverService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\QaTestCase;

/** Name (spec_data.name) hanya milik Laptop / PC: pembersihan data lama, cadangan & pemulihan, tampilan, dan pencegahan. */
class Qa107_AssetNameOnlyForComputersTest extends QaTestCase
{
    private const DIR = 'asset-name-backup';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::disk('local')->deleteDirectory(self::DIR);
    }

    private function category(string $prefix): Category
    {
        return Category::where('type', 'asset')->where('code_prefix', $prefix)->firstOrFail();
    }

    /** Aset dengan spec_data ditulis langsung ke database, seperti data lama hasil impor SIMA. */
    private function legacyAsset(string $prefix, ?array $spec, array $extra = []): Asset
    {
        $category = $this->category($prefix);
        $asset = Asset::create(['asset_tag' => Asset::generateTag($category), 'category_id' => $category->id, 'status' => 'available', 'condition' => 'good'] + $extra);
        DB::table('assets')->where('id', $asset->id)->update(['spec_data' => $spec === null ? null : json_encode($spec)]);

        return $asset->fresh();
    }

    private function runCommand(array $options = []): string
    {
        $status = Artisan::call('assets:clear-names', $options);
        $output = Artisan::output();      // hanya bisa dibaca sekali
        $this->assertSame(0, $status, $output);

        return $output;
    }

    /** @return array<int, array<string, mixed>> semua kolom semua aset (termasuk yang dihapus), kecuali yang disebut */
    private function snapshot(array $except = []): array
    {
        return DB::table('assets')->orderBy('id')->get()->map(fn ($row) => array_diff_key((array) $row, array_flip($except)))->keyBy('id')->all();
    }

    private function backupFile(): string
    {
        $files = Storage::disk('local')->files(self::DIR);
        $this->assertCount(1, $files);

        return $files[0];
    }

    public function test_dry_run_is_the_default_and_changes_nothing(): void
    {
        $ups = $this->legacyAsset('UPS', ['name' => 'ASSET-UPS3']);
        $this->legacyAsset('MNT', ['name' => 'MON-1']);
        $this->legacyAsset('NB', ['name' => 'L3']);
        $before = $this->snapshot();
        $logs = Activity::count();

        $output = $this->runCommand();

        $this->assertStringContainsString('DRY-RUN: 2 aset', $output);
        $this->assertStringContainsString($ups->asset_tag, $output);
        $this->assertStringContainsString('ASSET-UPS3', $output);
        $this->assertEquals($before, $this->snapshot());
        $this->assertSame($logs, Activity::count());
        $this->assertSame([], Storage::disk('local')->files(self::DIR), 'Simulasi tidak membuat berkas cadangan.');
    }

    public function test_force_clears_only_the_name_of_non_computer_assets(): void
    {
        $laptop = $this->legacyAsset('NB', ['name' => 'L3', 'cpu' => 'i5']);
        $pc = $this->legacyAsset('PC', ['name' => 'PC-GUDANG']);
        $ups = $this->legacyAsset('UPS', ['name' => 'ASSET-UPS3']);
        // kunci di luar Pengaturan, spasi, dan merek tanpa master: hook simpan biasa akan mengubahnya, command tidak boleh
        $monitor = $this->legacyAsset('MNT', ['name' => 'MON, "24"', 'panel' => ' IPS ', 'ram' => '-']);
        DB::table('assets')->where('id', $monitor->id)->update(['brand' => 'merek lama', 'status' => 'disposed']);
        $empty = $this->legacyAsset('PRT', null);
        $before = $this->snapshot(['spec_data', 'updated_at']);

        $this->runCommand(['--force' => true]);

        $this->assertEquals($before, $this->snapshot(['spec_data', 'updated_at']), 'Kolom selain spec_data tidak boleh berubah.');
        $this->assertSame(['name' => 'L3', 'cpu' => 'i5'], $laptop->fresh()->spec_data);
        $this->assertSame(['name' => 'PC-GUDANG'], $pc->fresh()->spec_data);
        $this->assertNull($ups->fresh()->spec_data);
        $this->assertSame($ups->asset_tag, $ups->fresh()->asset_tag);
        $this->assertSame(['panel' => ' IPS ', 'ram' => '-'], $monitor->fresh()->spec_data);
        $this->assertNull($empty->fresh()->spec_data);

        $csv = Storage::disk('local')->get($this->backupFile());
        $this->assertStringStartsWith("id,kode_aset,kategori,name_lama\n", $csv);
        $this->assertStringContainsString("{$ups->id},{$ups->asset_tag},", $csv);
        $this->assertStringNotContainsString($laptop->asset_tag, $csv);

        $log = Activity::where('subject_type', $ups->getMorphClass())->where('subject_id', $ups->id)->latest('id')->firstOrFail();
        $this->assertSame('updated', $log->event);
        $this->assertSame('ASSET-UPS3', data_get($log->properties, 'old.spec_data.name'));
        $this->assertNull(data_get($log->properties, 'attributes.spec_data'));

        $this->assertStringContainsString('Tidak ada Name yang perlu dikosongkan', $this->runCommand(['--force' => true]));
    }

    public function test_restore_brings_every_name_back_and_is_also_a_dry_run_by_default(): void
    {
        $this->legacyAsset('UPS', ['name' => 'ASSET-UPS3']);
        $this->legacyAsset('MNT', ['name' => 'MON, "24"', 'panel' => 'IPS']);
        $names = fn () => DB::table('assets')->selectRaw("id, spec_data->>'name' as name, spec_data->>'panel' as panel")->orderBy('id')->get()->all();
        $before = $names();
        $this->runCommand(['--force' => true]);
        $cleared = $names();
        $this->assertNotEquals($before, $cleared);
        $file = $this->backupFile();

        $this->assertStringContainsString('DRY-RUN: 2 Name', $this->runCommand(['--restore' => $file]));
        $this->assertEquals($cleared, $names());

        $this->assertStringContainsString('Selesai: 2 Name dikembalikan', $this->runCommand(['--restore' => $file, '--force' => true]));
        $this->assertEquals($before, $names());

        $this->assertStringContainsString('Selesai: 0 Name dikembalikan', $this->runCommand(['--restore' => basename($file), '--force' => true]));
    }

    public function test_restore_skips_rows_that_no_longer_match(): void
    {
        $changed = $this->legacyAsset('UPS', ['name' => 'LAMA']);
        $renamed = $this->legacyAsset('MNT', ['name' => 'MON-1']);
        $this->runCommand(['--force' => true]);
        DB::table('assets')->where('id', $changed->id)->update(['spec_data' => json_encode(['name' => 'BARU'])]);
        DB::table('assets')->where('id', $renamed->id)->update(['asset_tag' => 'AKP-IT-MNT-9999']);

        $output = $this->runCommand(['--restore' => $this->backupFile(), '--force' => true]);

        $this->assertStringContainsString('2 baris dilewati', $output);
        $this->assertSame('BARU', $changed->fresh()->spec_data['name']);
        $this->assertNull($renamed->fresh()->spec_data);
    }

    public function test_bad_restore_input_never_changes_data(): void
    {
        $ups = $this->legacyAsset('UPS', ['name' => 'ASSET-UPS3']);
        Storage::disk('local')->put(self::DIR.'/rusak.csv', "id;kode\n1;X\n");

        // "--restore" tanpa nama berkas tidak boleh berubah menjadi perintah mengosongkan
        foreach ([null, '', 'tidak-ada.csv', 'rusak.csv'] as $path) {
            $this->assertSame(1, Artisan::call('assets:clear-names', ['--restore' => $path, '--force' => true]));
        }
        $this->assertSame('ASSET-UPS3', $ups->fresh()->spec_data['name']);
    }

    public function test_deleted_assets_are_reported_but_only_cleared_on_request(): void
    {
        $ups = $this->legacyAsset('UPS', ['name' => 'ASSET-UPS3']);
        $ups->deleteQuietly();

        $this->assertStringContainsString('1 aset yang sudah dihapus', $this->runCommand(['--force' => true]));
        $this->assertSame('ASSET-UPS3', Asset::withTrashed()->find($ups->id)->spec_data['name']);

        $this->runCommand(['--force' => true, '--with-trashed' => true]);
        $this->assertNull(Asset::withTrashed()->find($ups->id)->spec_data);
        $this->assertTrue(Asset::withTrashed()->find($ups->id)->trashed());
    }

    public function test_laptops_in_a_deleted_category_keep_their_name(): void
    {
        $category = Category::create(['name' => 'Notebook', 'type' => 'asset', 'code_prefix' => 'NTB']);
        $laptop = Asset::create(['asset_tag' => 'AKP-IT-NTB-0001', 'category_id' => $category->id, 'status' => 'available', 'condition' => 'good', 'spec_data' => ['name' => 'L2']]);
        $category->deleteQuietly();

        $this->runCommand(['--force' => true]);

        $this->assertSame('L2', $laptop->fresh()->spec_data['name']);
    }

    public function test_list_filter_search_detail_and_exports_show_name_only_for_computers(): void
    {
        $this->as($this->admin());
        $laptop = $this->legacyAsset('NB', ['name' => 'L3-UJI']);
        $ups = $this->legacyAsset('UPS', ['name' => 'ASSET-UPS3']);

        $list = Livewire::test(ListAssets::class)->set('tableRecordsPerPage', 100);
        $list->assertTableColumnStateSet('spec_name', 'L3-UJI', $laptop)->assertTableColumnStateSet('spec_name', null, $ups);
        $this->assertSame(['L3-UJI' => 'L3-UJI'], $list->instance()->getTable()->getFilter('spec_name')->getOptions());
        Livewire::test(ListAssets::class)->searchTable('ASSET-UPS3')->assertCanNotSeeTableRecords([$ups]);
        Livewire::test(ListAssets::class)->searchTable('L3-UJI')->assertCanSeeTableRecords([$laptop]);
        Livewire::test(ListAssets::class)->filterTable('spec_name', 'L3-UJI')->assertCanSeeTableRecords([$laptop])->assertCountTableRecords(1);

        // wire:snapshot = data internal Livewire, bukan isi yang tampil
        $detail = fn (Asset $a) => preg_replace(['/wire:snapshot="[^"]*"/', '/\s+/'], ['', ' '], $this->get(AssetResource::getUrl('view', ['record' => $a]))->assertOk()->getContent());
        $this->assertStringContainsString('<dt>Name Asset</dt><dd>L3-UJI</dd>', $detail($laptop));
        $this->assertStringContainsString('<dt>Name Asset</dt><dd>-</dd>', $detail($ups));
        $this->assertStringNotContainsString('ASSET-UPS3', $detail($ups));

        $assets = Asset::whereKey([$laptop->id, $ups->id])->get();
        foreach ([AssetListReport::build($assets), AssetListReport::build($assets, pretty: true), array_slice(ReportCatalog::build('assets', []), 1)] as [$head, $rows]) {
            $column = array_search('Name Asset', $head, true);
            $this->assertIsInt($column);
            $names = array_column($rows, $column, 0);
            $this->assertSame('L3-UJI', $names[$laptop->asset_tag]);
            $this->assertSame('-', $names[$ups->asset_tag]);
            $this->assertCount(count($head), $rows[0]);
        }
    }

    public function test_name_is_not_stored_when_creating_or_updating_other_categories(): void
    {
        $this->as($this->staff());
        $ups = $this->category('UPS');
        $created = Asset::create(['asset_tag' => Asset::generateTag($ups), 'category_id' => $ups->id, 'status' => 'available', 'condition' => 'good', 'spec_data' => ['name' => 'X', 'ram' => 'Y']]);
        $this->assertSame(['ram' => 'Y'], $created->fresh()->spec_data);

        $tag = Asset::generateTag($ups);
        Livewire::test(CreateAsset::class)->fillForm(['category_id' => $ups->id, 'asset_tag' => $tag, 'condition' => 'good', 'spec_data' => ['name' => 'X']])->call('create')->assertHasNoFormErrors();
        $this->assertNull(Asset::where('asset_tag', $tag)->firstOrFail()->spec_data);

        // menyimpan ulang form tanpa mengubah apa pun ikut membersihkan nilai lama
        $legacy = $this->legacyAsset('UPS', ['name' => 'ASSET-UPS3']);
        Livewire::test(EditAsset::class, ['record' => $legacy->id])->call('save')->assertHasNoFormErrors();
        $this->assertNull($legacy->fresh()->spec_data);
        $this->assertSame($legacy->asset_tag, $legacy->fresh()->asset_tag);

        // laptop yang ternyata salah kategori: Name dilepas, spesifikasi lain tetap
        $laptop = $this->legacyAsset('NB', ['name' => 'L3', 'cpu' => 'i5']);
        $laptop->update(['category_id' => $ups->id]);
        $this->assertSame(['cpu' => 'i5'], $laptop->fresh()->spec_data);
    }

    public function test_name_of_laptop_and_pc_is_still_stored(): void
    {
        foreach (['NB', 'PC'] as $prefix) {
            $asset = $this->legacyAsset($prefix, null);
            $asset->update(['spec_data' => ['name' => 'L1']]);
            $asset->update(['notes' => 'disimpan ulang']);
            $this->assertSame(['name' => 'L1'], $asset->fresh()->spec_data);
        }
    }

    public function test_spreadsheet_import_ignores_name_for_other_categories(): void
    {
        $this->as($this->staff());
        $csv = "kategori,merek,model,serial_number,name\n"
            .$this->category('UPS')->name.",APC,BK650,QA107-UPS,ASSET-UPS3\n"
            .$this->category('NB')->name.",Dell,Latitude 5440,QA107-NB,L3\n";
        Livewire::test(ImportAssets::class)->set('file', UploadedFile::fake()->createWithContent('aset.csv', $csv))->call('import')->assertSet('imported', 2);

        $this->assertNull(Asset::where('serial_number', 'QA107-UPS')->firstOrFail()->spec_data);
        $this->assertSame(['name' => 'L3'], Asset::where('serial_number', 'QA107-NB')->firstOrFail()->spec_data);
    }

    public function test_component_install_cannot_write_a_name_on_other_categories(): void
    {
        $this->as($this->staff());
        $component = Component::where('qty_available', '>', 0)->firstOrFail();
        $monitor = $this->legacyAsset('MNT', null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Name hanya untuk aset kategori Laptop / PC');
        app(AccessoryHandoverService::class)->installComponents($monitor, [['component_id' => $component->id, 'qty' => 1]], [], 'Upgrade', spec: ['key' => 'name', 'value' => 'X']);
    }
}
