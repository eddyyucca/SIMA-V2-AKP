<?php

namespace Tests\Qa;

use App\Filament\Resources\Accessories\Pages\ManageAccessories;
use App\Filament\Resources\AssetModels\Pages\ManageAssetModels;
use App\Filament\Resources\Assets\Pages\EditAsset;
use App\Filament\Resources\Components\Pages\ManageComponents;
use App\Filament\Resources\Consumables\Pages\ManageConsumables;
use App\Filament\Resources\Employees\Pages\ManageEmployees;
use App\Filament\Resources\Licenses\Pages\ManageLicenses;
use App\Filament\Resources\StockReceipts\Pages\ManageStockReceipts;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Employee;
use App\Models\License;
use App\Models\Location;
use App\Models\StockReceipt;
use App\Models\Vendor;
use App\Support\FriendlyErrors;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\QaTestCase;

/** Tombol (+) di dalam form UBAH: aturan nama unik tidak boleh memakai data yang sedang diubah (beda tabel -> galat SQL). */
class Qa108_InlineCreateWhileEditingTest extends QaTestCase
{
    /** @return array<string, array{class-string, class-string}> */
    public static function stockPages(): array
    {
        return ['accessories' => [ManageAccessories::class, Accessory::class], 'consumable' => [ManageConsumables::class, Consumable::class], 'komponen' => [ManageComponents::class, Component::class]];
    }

    #[DataProvider('stockPages')]
    public function test_category_location_and_vendor_can_be_added_while_editing_stock_items(string $page, string $model): void
    {
        $this->as($this->admin());
        $form = Livewire::test($page)->mountAction(TestAction::make(EditAction::class)->table($model::firstOrFail()));
        foreach (['category_id' => Category::class, 'location_id' => Location::class, 'vendor_id' => Vendor::class] as $field => $master) {
            $form->callAction(TestAction::make('createOption')->schemaComponent($field), ['name' => "Baru QA108 $field"])->assertHasNoActionErrors();
            $this->assertTrue($master::where('name', "Baru QA108 $field")->exists(), $field);
        }
    }

    public function test_brand_location_and_vendor_can_be_added_while_editing_an_asset(): void
    {
        $this->as($this->admin());
        $asset = Asset::where('ownership', 'owned')->firstOrFail();
        $form = Livewire::test(EditAsset::class, ['record' => $asset->id]);
        foreach (['brand_id', 'location_id', 'vendor_id'] as $field) {
            $form->callAction(TestAction::make('createOption')->schemaComponent($field), ['name' => "Baru QA108 $field"])->assertHasNoActionErrors();
        }
        $this->assertDatabaseHas('brands', ['name' => 'Baru QA108 brand_id']);
    }

    public function test_vendor_and_brand_can_be_added_while_editing_other_records(): void
    {
        $this->as($this->admin());
        foreach ([[ManageLicenses::class, License::class, 'vendor_id'], [ManageStockReceipts::class, StockReceipt::class, 'vendor_id'], [ManageEmployees::class, Employee::class, 'department_id'], [ManageAssetModels::class, AssetModel::class, 'brand_id']] as [$page, $model, $field]) {
            Livewire::test($page)->mountAction(TestAction::make(EditAction::class)->table($model::firstOrFail()))
                ->callAction(TestAction::make('createOption')->schemaComponent($field), ['name' => 'Baru QA108 '.class_basename($model)])->assertHasNoActionErrors();
        }
        $this->assertSame(2, Vendor::where('name', 'like', 'Baru QA108%')->count());
        $this->assertTrue(Brand::where('name', 'Baru QA108 AssetModel')->exists());
    }

    public function test_existing_names_are_rejected_regardless_of_letter_case(): void
    {
        $this->as($this->admin());
        Category::create(['name' => 'Tinta QA108', 'type' => 'consumable']);
        Category::create(['name' => 'Kabel QA108', 'type' => 'accessory']);
        $form = Livewire::test(ManageConsumables::class)->mountAction(TestAction::make(EditAction::class)->table(Consumable::firstOrFail()));
        $form->callAction(TestAction::make('createOption')->schemaComponent('category_id'), ['name' => ' TINTA qa108 '])->assertHasActionErrors(['name']);
        $this->assertSame(1, Category::whereRaw("lower(name) = 'tinta qa108'")->count());

        // nama yang sama pada jenis lain boleh
        Livewire::test(ManageConsumables::class)->mountAction(TestAction::make(EditAction::class)->table(Consumable::firstOrFail()))
            ->callAction(TestAction::make('createOption')->schemaComponent('category_id'), ['name' => 'Kabel QA108'])->assertHasNoActionErrors();
        $this->assertSame(2, Category::where('name', 'Kabel QA108')->count());
    }

    public function test_vendor_added_from_stock_in_cannot_be_duplicated(): void
    {
        $this->as($this->staff());
        Vendor::create(['name' => 'PT Ganda QA108']);
        $form = Livewire::test(ManageConsumables::class)->mountAction(TestAction::make('stock_in')->table(Consumable::firstOrFail()));
        $form->callAction(TestAction::make('createOption')->schemaComponent('vendor_id'), ['name' => 'pt ganda qa108'])->assertHasActionErrors(['name']);
        $this->assertSame(1, Vendor::whereRaw("lower(name) = 'pt ganda qa108'")->count());
    }

    public function test_deleted_brand_and_model_can_be_added_again_from_the_asset_form(): void
    {
        $this->as($this->admin());
        $asset = Asset::where('ownership', 'owned')->whereNotNull('asset_model_id')->firstOrFail();
        $brand = Brand::create(['name' => 'Merek QA108']);
        $brand->delete();
        $model = AssetModel::create(['brand_id' => $asset->brand_id, 'name' => 'Model QA108']);
        $model->delete();

        $create = fn (string $field, string $name) => Livewire::test(EditAsset::class, ['record' => $asset->id])
            ->callAction(TestAction::make('createOption')->schemaComponent($field), ['name' => $name]);
        $create('brand_id', 'Merek QA108')->assertHasNoActionErrors();
        $create('asset_model_id', 'MODEL qa108')->assertHasNoActionErrors();
        $this->assertFalse($brand->fresh()->trashed());
        $this->assertFalse($model->fresh()->trashed());
        $this->assertSame($asset->category_id, $model->fresh()->category_id);

        $create('asset_model_id', 'Model QA108')->assertHasActionErrors(['name']);      // sekarang aktif: ditolak dengan pesan jelas
    }

    public function test_system_errors_are_not_blamed_on_the_user_input(): void
    {
        $previous = new PDOException('missing FROM-clause entry');
        $previous->errorInfo = ['42P01', 7, 'missing FROM-clause entry'];

        [$title, $body] = FriendlyErrors::fromQuery(new QueryException('pgsql', 'select 1', [], $previous));

        $this->assertSame('Terjadi kesalahan sistem', $title);
        $this->assertStringContainsString('bukan karena isian Anda', $body);
    }

    /** Menyisir semua form ubah: bisa disimpan apa adanya, dan isian teks tidak boleh lebih panjang dari kolomnya. */
    public function test_every_edit_form_saves_and_limits_text_to_its_column(): void
    {
        $this->as($this->admin());
        $checked = $unlimited = [];
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $record = $resource::getEloquentQuery()->first();
            if (str_contains($resource, 'Agent') || ! $record) {
                continue;
            }
            $columns = collect(Schema::getColumns($record->getTable()))->keyBy('name');
            foreach ($resource::getPages() as $name => $registration) {
                $page = $registration->getPage();
                $isEditPage = is_subclass_of($page, EditRecord::class);
                if (! $isEditPage && ($name !== 'index' || $resource::hasPage('edit'))) {
                    continue;
                }
                $component = $isEditPage ? Livewire::test($page, ['record' => $record->getKey()]) : Livewire::test($page)->mountAction(TestAction::make('edit')->table($record));
                $form = $isEditPage ? $component->instance()->form : $component->instance()->getSchema('mountedActionSchema0');
                if (! $form) {
                    continue;      // halaman tanpa form ubah
                }
                foreach ($form->getFlatFields(withHidden: true) as $key => $field) {
                    if ($field instanceof TextInput && ! $field->isNumeric() && preg_match('/varying\((\d+)\)/', $columns->get($key)['type'] ?? '', $size)
                        && (! $field->getMaxLength() || $field->getMaxLength() > (int) $size[1])) {
                        $unlimited[] = $record->getTable().'.'.$key;
                    }
                }
                $isEditPage ? $component->call('save')->assertHasNoFormErrors() : $component->callMountedAction()->assertHasNoActionErrors();
                $checked[] = $page;
            }
        }
        $this->assertGreaterThanOrEqual(16, count($checked), implode(', ', $checked));
        $this->assertSame([], $unlimited, 'Isian tanpa batas panjang akan ditolak database.');
    }
}
