<?php

namespace Tests\Qa;

use App\Filament\Resources\Accessories\Pages\ManageAccessories;
use App\Filament\Resources\ArrivalPlans\Pages\ViewArrivalPlan;
use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Filament\Resources\Consumables\Pages\ManageConsumables;
use App\Filament\Resources\Locations\Pages\ManageLocations;
use App\Models\ArrivalPlan;
use App\Models\Asset;
use App\Models\Consumable;
use App\Services\ArrivalPlanService;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\QaTestCase;

/** "Pilih kolom": semua kolom bisa dilepas / dicentang. "Tambah Aset" pada rencana kedatangan: laptop yang tidak bebas tetap ketemu beserta alasannya. */
class Qa109_ColumnManagerAndAssetSearchTest extends QaTestCase
{
    /** @return array<string, array{class-string}> */
    public static function tables(): array
    {
        return ['aset' => [ListAssets::class], 'accessories' => [ManageAccessories::class], 'consumable' => [ManageConsumables::class], 'lokasi' => [ManageLocations::class]];
    }

    #[DataProvider('tables')]
    public function test_every_column_can_be_hidden_and_has_a_name_in_the_panel(string $page): void
    {
        $this->as($this->admin());
        $columns = Livewire::test($page)->assertSee('Centang semua')->instance()->getTable()->getColumns();
        $this->assertNotEmpty($columns);
        foreach ($columns as $column) {
            $this->assertTrue($column->isToggleable(), $column->getName());
            $this->assertNotSame('', trim((string) $column->getLabel()), $column->getName());
        }
    }

    public function test_only_the_ticked_columns_are_shown_and_reset_brings_the_rest_back(): void
    {
        $this->as($this->admin());
        $page = Livewire::test(ManageConsumables::class)->assertTableColumnVisible('name')->assertCanRenderTableColumn('qty');
        $default = $page->get('tableColumns');
        $only = array_map(fn (array $c) => ['isToggled' => $c['name'] === 'name'] + $c, $default);

        $page->call('applyTableColumnManager', $only)->assertCanRenderTableColumn('name');
        foreach (['qty', 'min_qty', 'category.name', 'location.name'] as $hidden) {
            $page->assertCanNotRenderTableColumn($hidden);
        }

        $page->call('resetTableColumnManager')->assertCanRenderTableColumn('qty')->assertCanRenderTableColumn('category.name')->assertCanNotRenderTableColumn('stock_value');
    }

    public function test_consumable_is_still_found_by_the_printer_it_fits(): void
    {
        $this->as($this->admin());
        $ink = Consumable::create(['name' => 'TINTA 001 BLACK', 'unit' => 'botol', 'compatible_with' => 'EPSON L4150, L4160, L6160, L6170, L14150', 'qty' => 3, 'min_qty' => 1, 'unit_price' => 1000]);
        Livewire::test(ManageConsumables::class)->searchTable('L14150')->assertCanSeeTableRecords([$ink])->assertCountTableRecords(1);
    }

    public function test_plan_picker_lists_assets_that_cannot_be_chosen_with_the_reason(): void
    {
        $this->as($this->staff());
        $free = $this->freeAsset();
        $free->update(['serial_number' => 'BEBAS123']);
        $held = $this->held();
        $held->update(['serial_number' => 'DIPAKAI456']);
        $reserved = Asset::where('status', 'available')->whereNull('employee_id')->whereDoesntHave('reservationItem')->whereKeyNot($free->id)->firstOrFail();
        [$plan, $other] = [$this->plan('Calon A'), $this->plan('Calon B')];
        app(ArrivalPlanService::class)->addAsset($other, $reserved);

        $page = Livewire::test(ViewArrivalPlan::class, ['record' => $plan->getKey()])->mountAction('addAsset')
            ->assertFormFieldExists('asset_id', checkFieldUsing: function (Select $field) use ($free, $held, $reserved, $other): bool {
                $options = $field->getOptions();
                $this->assertStringContainsString('SN BEBAS123', $options['Bisa dipilih'][$free->id]);
                $this->assertStringContainsString('SN DIPAKAI456', $options['Tidak bisa dipilih'][$held->id]);
                $this->assertStringContainsString('Dipakai: '.$held->employee->name, $options['Tidak bisa dipilih'][$held->id]);
                $this->assertStringContainsString("Dicadangkan: Calon B ({$other->plan_no})", $options['Tidak bisa dipilih'][$reserved->id]);
                $this->assertSame([], array_intersect_key($options['Bisa dipilih'], $options['Tidak bisa dipilih']));
                $this->assertFalse($field->isOptionDisabled($free->id, ''));
                $this->assertTrue($field->isOptionDisabled($held->id, ''));

                return true;
            });

        foreach ([$held, $reserved] as $taken) {
            $page->setActionData(['asset_id' => $taken->id])->callMountedAction()->assertHasActionErrors(['asset_id']);
        }
        $page->setActionData(['asset_id' => $free->id])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame([$free->id], $plan->items()->pluck('asset_id')->all());
    }

    private function plan(string $name): ArrivalPlan
    {
        return app(ArrivalPlanService::class)->create(['name' => $name, 'arrival_date' => today()->addWeek()->toDateString()]);
    }
}
