<?php

namespace Tests\Qa;

use App\Filament\Resources\AssetModels\Pages\ManageAssetModels;
use App\Filament\Resources\Assets\Pages\CreateAsset;
use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Filament\Support\ActivityLogAction;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Opsi filter Merek/Model mengikuti Kategori yang dipilih, dan tiap baris punya log perubahannya sendiri. */
class Qa103_ScopedFiltersAndActivityLogTest extends QaTestCase
{
    private function laptopCategory(): Category
    {
        return Category::where('type', 'asset')->where('name', 'Laptop')->firstOrFail();
    }

    /** @return array<array-key, string> */
    private function filterOptions(string $filter, array $active = []): array
    {
        $page = Livewire::test(ListAssets::class);
        foreach ($active as $name => $value) {
            $page->set("tableFilters.{$name}.value", $value);
        }

        return $page->instance()->getTable()->getFilter($filter)->getOptions();
    }

    public function test_model_options_follow_the_selected_category(): void
    {
        $this->as($this->admin());
        $laptop = $this->laptopCategory();

        $all = $this->filterOptions('asset_model_id');
        $scoped = $this->filterOptions('asset_model_id', ['category_id' => $laptop->id]);

        $this->assertNotEmpty($scoped, 'Kategori Laptop harus punya model.');
        $this->assertLessThan(count($all), count($scoped), 'Memilih kategori harus mempersempit daftar model.');

        $laptopModels = AssetModel::whereIn('id', Asset::where('ownership', 'owned')->where('category_id', $laptop->id)->select('asset_model_id'))->pluck('id')->all();
        foreach (array_keys($scoped) as $id) {
            $this->assertContains((int) $id, $laptopModels, 'Model di luar kategori Laptop tidak boleh muncul.');
        }
    }

    public function test_brand_options_follow_the_selected_category(): void
    {
        $this->as($this->admin());
        $laptop = $this->laptopCategory();

        $all = $this->filterOptions('brand_id');
        $scoped = $this->filterOptions('brand_id', ['category_id' => $laptop->id]);

        $this->assertNotEmpty($scoped);
        $this->assertLessThanOrEqual(count($all), count($scoped));
        $brands = Asset::where('ownership', 'owned')->where('category_id', $laptop->id)->whereNotNull('brand_id')->distinct()->pluck('brand_id')->all();
        foreach (array_keys($scoped) as $id) {
            $this->assertContains((int) $id, $brands);
        }
    }

    public function test_model_options_also_follow_the_selected_brand(): void
    {
        $this->as($this->admin());
        $laptop = $this->laptopCategory();
        $brand = Asset::where('ownership', 'owned')->where('category_id', $laptop->id)->whereNotNull('brand_id')->value('brand_id');

        $byCategory = $this->filterOptions('asset_model_id', ['category_id' => $laptop->id]);
        $byBrand = $this->filterOptions('asset_model_id', ['category_id' => $laptop->id, 'brand_id' => $brand]);

        $this->assertNotEmpty($byBrand);
        $this->assertLessThanOrEqual(count($byCategory), count($byBrand));
        $models = AssetModel::whereIn('id', Asset::where('ownership', 'owned')->where('brand_id', $brand)->select('asset_model_id'))->pluck('id')->all();
        foreach (array_keys($byBrand) as $id) {
            $this->assertContains((int) $id, $models);
        }
    }

    /** Nilai yang sudah terlanjur dipilih tidak boleh hilang dari daftar, walau kategori lalu dipersempit. */
    public function test_selected_value_survives_a_narrower_category(): void
    {
        $this->as($this->admin());
        $laptop = $this->laptopCategory();
        $other = Asset::where('ownership', 'owned')->where('category_id', '!=', $laptop->id)->whereNotNull('asset_model_id')->value('asset_model_id');

        $opts = $this->filterOptions('asset_model_id', ['category_id' => $laptop->id, 'asset_model_id' => $other]);

        $this->assertArrayHasKey($other, $opts, 'Model yang sedang dipilih harus tetap tampil.');
    }

    public function test_brand_filter_on_model_list_follows_category(): void
    {
        $this->as($this->admin());
        $laptop = $this->laptopCategory();

        $page = Livewire::test(ManageAssetModels::class)->set('tableFilters.category_id.value', $laptop->id);
        $opts = $page->instance()->getTable()->getFilter('brand_id')->getOptions();

        $brands = AssetModel::where('category_id', $laptop->id)->whereNotNull('brand_id')->distinct()->pluck('brand_id')->all();
        $this->assertNotEmpty($opts);
        foreach (array_keys($opts) as $id) {
            $this->assertContains((int) $id, $brands);
        }
    }

    public function test_location_is_searchable_on_the_asset_list(): void
    {
        $this->as($this->admin());
        $asset = Asset::where('ownership', 'owned')->whereNotNull('location_id')->with('location')->firstOrFail();

        $rows = Livewire::test(ListAssets::class)->set('tableSearch', $asset->location->name)
            ->instance()->getTable()->getRecords();

        $this->assertTrue($rows->contains('id', $asset->id), 'Mencari nama lokasi harus menemukan asetnya.');
    }

    public function test_model_options_in_the_asset_form_follow_the_category_and_the_brand(): void
    {
        $this->as($this->admin());
        $laptop = $this->laptopCategory();
        $model = AssetModel::where('category_id', $laptop->id)->whereNotNull('brand_id')->firstOrFail();
        $lain = AssetModel::where('brand_id', $model->brand_id)->whereNot('category_id', $laptop->id)->firstOrFail();

        $opsi = [];
        Livewire::test(CreateAsset::class)
            ->fillForm(['category_id' => $laptop->id, 'brand_id' => $model->brand_id])
            ->assertFormFieldExists('asset_model_id', function (Select $field) use (&$opsi) {
                $opsi = $field->getOptions();

                return true;
            });

        $this->assertArrayHasKey($model->id, $opsi, 'Model milik kategori dan merek itu harus muncul.');
        $this->assertArrayNotHasKey($lain->id, $opsi, 'Model merek yang sama tapi beda kategori tidak boleh muncul.');
    }

    public function test_changing_the_category_clears_a_model_from_another_category(): void
    {
        $this->as($this->admin());
        $laptop = $this->laptopCategory();
        $lain = AssetModel::whereNot('category_id', $laptop->id)->whereNotNull('brand_id')->firstOrFail();

        $page = Livewire::test(CreateAsset::class)
            ->fillForm(['category_id' => $lain->category_id, 'brand_id' => $lain->brand_id, 'asset_model_id' => $lain->id]);
        $page->set('data.category_id', $laptop->id);

        $this->assertNull($page->get('data.asset_model_id'), 'Ganti kategori harus mengosongkan model dari kategori lama.');
    }

    /** Data contoh tidak punya spesifikasi "Name", jadi opsi filternya kosong dan kesalahan di sini hanya muncul pada data nyata. */
    public function test_asset_list_opens_and_scopes_name_asset_when_assets_have_a_spec_name(): void
    {
        $this->as($this->admin());
        $laptop = Asset::where('ownership', 'owned')->where('category_id', $this->laptopCategory()->id)->firstOrFail();
        $pc = Asset::where('ownership', 'owned')->whereHas('category', fn ($q) => $q->where('code_prefix', 'PC'))->firstOrFail();
        $laptop->update(['spec_data' => ['name' => ' L3 '] + (array) $laptop->spec_data]);
        $pc->update(['spec_data' => ['name' => 'PC-GUDANG'] + (array) $pc->spec_data]);

        $this->get('/admin/assets?filters[aktif][isActive]=1')->assertOk();

        $this->assertSame(['L3' => 'L3', 'PC-GUDANG' => 'PC-GUDANG'], $this->filterOptions('spec_name'));
        $this->assertSame(['L3' => 'L3'], $this->filterOptions('spec_name', ['category_id' => $laptop->category_id]));

        // kolom berisi larik (spesifikasi) juga harus bisa tampil di log perubahan
        $html = view('filament.activity-log', ['entries' => ActivityLogAction::entries($laptop->fresh())])->render();
        $this->assertStringContainsString('L3', $html);
    }

    public function test_activity_log_lists_who_changed_what(): void
    {
        $this->as($user = $this->admin());
        $asset = Asset::where('ownership', 'owned')->firstOrFail();
        $before = $asset->notes;
        $asset->update(['notes' => 'Catatan uji log '.now()->timestamp]);

        $entries = ActivityLogAction::entries($asset->fresh());

        $this->assertNotEmpty($entries);
        $latest = $entries->first();
        $this->assertSame('Diubah', $latest['event']);
        $this->assertSame($user->name, $latest['by']);
        $catatan = collect($latest['changes'])->firstWhere('label', 'Catatan');
        $this->assertNotNull($catatan, 'Perubahan kolom Catatan harus tercatat.');
        $this->assertSame($before, $catatan['from']);
        $this->assertSame($asset->fresh()->notes, $catatan['to']);
    }

    public function test_activity_log_modal_opens_on_every_module_that_offers_it(): void
    {
        $this->as($this->admin());
        $modul = [
            [ListAssets::class, Asset::where('ownership', 'owned')->firstOrFail()],
            [\App\Filament\Resources\Categories\Pages\ManageCategories::class, Category::firstOrFail()],
            [\App\Filament\Resources\Components\Pages\ManageComponents::class, \App\Models\Component::firstOrFail()],
            [\App\Filament\Resources\Consumables\Pages\ManageConsumables::class, \App\Models\Consumable::firstOrFail()],
        ];
        foreach ($modul as [$halaman, $record]) {
            Livewire::test($halaman)
                ->mountAction(\Filament\Actions\Testing\TestAction::make('activity_log')->table($record))
                ->assertMountedActionModalSee('Log perubahan');
        }
    }
}
