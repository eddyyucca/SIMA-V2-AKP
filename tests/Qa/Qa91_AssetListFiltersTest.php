<?php

namespace Tests\Qa;

use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Models\Asset;
use App\Models\Category;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Filter daftar Aset: opsi hanya yang relevan (kategori bertipe aset), dan setiap filter benar-benar menyaring. */
class Qa91_AssetListFiltersTest extends QaTestCase
{
    private function list()
    {
        $this->as($this->staff());
        return Livewire::test(ListAssets::class)->set('tableRecordsPerPage', 100);
    }

    private function filterOptions(string $filter): array
    {
        return $this->list()->instance()->getTable()->getFilter($filter)->getOptions();
    }

    public function test_category_filter_lists_only_asset_type_categories(): void
    {
        $opts = $this->filterOptions('category_id');
        $this->assertNotEmpty($opts);
        $this->assertEqualsCanonicalizing(Category::where('type', 'asset')->pluck('name', 'id')->all(), $opts);
        foreach (Category::where('type', '!=', 'asset')->pluck('id') as $id) {
            $this->assertArrayNotHasKey($id, $opts, 'kategori accessory/consumable/komponen tidak boleh muncul');
        }
    }

    public function test_category_filter_returns_only_that_category(): void
    {
        $cat = Asset::where('ownership', 'owned')->whereNotNull('category_id')->firstOrFail()->category_id;
        $expected = Asset::where('ownership', 'owned')->where('category_id', $cat)->pluck('id');
        $other = Asset::where('ownership', 'owned')->where('category_id', '!=', $cat)->pluck('id');

        $t = $this->list()->filterTable('category_id', $cat)
            ->assertCanSeeTableRecords(Asset::whereIn('id', $expected)->get());
        if ($other->isNotEmpty()) $t->assertCanNotSeeTableRecords(Asset::whereIn('id', $other)->get());
    }

    public function test_brand_model_and_location_options_only_contain_values_in_use(): void
    {
        $usedBrands = Asset::where('ownership', 'owned')->whereNotNull('brand_id')->pluck('brand_id')->unique()->all();
        foreach (array_keys($this->filterOptions('brand_id')) as $id) $this->assertContains($id, $usedBrands);

        $usedLoc = Asset::where('ownership', 'owned')->whereNotNull('location_id')->pluck('location_id')->unique()->all();
        foreach (array_keys($this->filterOptions('location_id')) as $id) $this->assertContains($id, $usedLoc);

        $usedModels = Asset::where('ownership', 'owned')->whereNotNull('asset_model_id')->pluck('asset_model_id')->unique()->all();
        foreach (array_keys($this->filterOptions('asset_model_id')) as $id) $this->assertContains($id, $usedModels);
    }

    public function test_status_condition_and_model_filters_narrow_the_list(): void
    {
        $a = Asset::where('ownership', 'owned')->firstOrFail();
        $this->list()->filterTable('status', $a->status)
            ->assertCanSeeTableRecords(Asset::where('ownership', 'owned')->where('status', $a->status)->get())
            ->assertCanNotSeeTableRecords(Asset::where('ownership', 'owned')->where('status', '!=', $a->status)->get());
        $this->list()->filterTable('condition', $a->condition)
            ->assertCanSeeTableRecords(Asset::where('ownership', 'owned')->where('condition', $a->condition)->get());
        if ($a->asset_model_id) {
            $this->list()->filterTable('asset_model_id', $a->asset_model_id)
                ->assertCanSeeTableRecords(Asset::where('ownership', 'owned')->where('asset_model_id', $a->asset_model_id)->get())
                ->assertCanNotSeeTableRecords(Asset::where('ownership', 'owned')->where('asset_model_id', '!=', $a->asset_model_id)->get());
        }
    }
}
