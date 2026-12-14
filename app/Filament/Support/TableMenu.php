<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;

/**
 * Menu titik tiga (⋮) di atas tabel. Isinya: Filter, Pilih kolom (membuka panel bawaan Filament), lalu aksi ekspor / cetak.
 * Panel bawaan Filament tetap dipakai (state filter & kolom tidak berubah); tombol ikonnya disembunyikan lewat CSS.
 */
class TableMenu
{
    /** Item "Filter" dan "Pilih kolom": mengklik tombol bawaan Filament yang disembunyikan. */
    public static function viewItems(): array
    {
        $open = fn (string $sel) => "setTimeout(() => document.querySelector('{$sel} .fi-dropdown-trigger')?.dispatchEvent(new MouseEvent('mousedown', { button: 0, bubbles: true })), 80)";
        return [
            Action::make('menu_filter')->label('Filter')->icon(Heroicon::OutlinedFunnel)
                ->badge(fn ($livewire) => ($n = $livewire->getTable()->getActiveFiltersCount()) ? $n : null)
                ->alpineClickHandler($open('.fi-ta-filters-dropdown')),
            Action::make('menu_columns')->label('Pilih kolom')->icon(Heroicon::OutlinedViewColumns)
                ->alpineClickHandler($open('.fi-ta-col-manager-dropdown')),
        ];
    }

    public static function make(array $items): ActionGroup
    {
        return ActionGroup::make($items)->icon(Heroicon::OutlinedEllipsisVertical)->iconButton()->label('Menu tabel')->tooltip('Menu tabel')->dropdownPlacement('bottom-end');
    }
}
