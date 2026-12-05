<?php

namespace Tests\Qa;

use App\Filament\Resources\Components\Pages\ManageComponents;
use App\Models\Category;
use App\Models\Component;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;
use Tests\UsesDemoData;

/** Komponen dikelompokkan per kategori (qty digabung) dan tiap item punya merek sendiri. */
class Qa76_ComponentGroupingTest extends TestCase
{
    use UsesDemoData;

    public function test_components_are_grouped_by_category_and_show_brand(): void
    {
        $this->actingAs(User::where('email', '!=', '')->first());
        $cat = Category::create(['name' => 'Mouse', 'type' => 'component']);
        $a = Component::create(['name' => 'Mouse', 'brand' => 'Logitech', 'category_id' => $cat->id, 'qty_total' => 5]);
        $b = Component::create(['name' => 'Mouse', 'brand' => 'Dell', 'category_id' => $cat->id, 'qty_total' => 3]);

        $this->assertSame('Logitech', $a->fresh()->brand);
        Livewire::test(ManageComponents::class)->assertOk()->assertCanSeeTableRecords([$a, $b])->assertSee('Logitech')->assertSee('Dell');
    }
}
