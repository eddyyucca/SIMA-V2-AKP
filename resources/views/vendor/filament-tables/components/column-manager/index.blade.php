{{-- Panel "Pilih kolom" milik Filament (vendor/filament/tables/resources/views/components/column-manager/index.blade.php) dengan dua perubahan:
     1. tombol Terapkan dan Atur ulang ada di baris judul yang menempel di atas, jadi tidak terpotong pada daftar kolom yang panjang;
     2. baris "Centang semua" untuk mencentang / mengosongkan semua kolom sekaligus. --}}
@props([
    'applyAction',
    'columns' => null,
    'hasReorderableColumns',
    'hasToggleableColumns',
    'headingTag' => 'h3',
    'reorderAnimationDuration' => 300,
    'resetActionPosition' => null,
])

<div
    x-data="filamentTableColumnManager({
                columns: $wire.entangle('tableColumns'),
                isLive: {{ $applyAction->isVisible() ? 'false' : 'true' }},
            })"
    class="fi-ta-col-manager akp-colman"
>
    <div
        class="akp-colman-head"
        x-data="{
            leaves(columns) {
                return columns.flatMap((c) => (c.type === 'group' ? (c.columns ?? []) : [c])).filter((c) => ! c.isHidden)
            },
            shown(columns) {
                return this.leaves(columns).filter((c) => c.isToggled || c.isToggleable === false).length
            },
            setAll(columns, value) {
                this.leaves(columns).filter((c) => c.isToggleable !== false).forEach((c) => (c.isToggled = value))
            },
        }"
    >
        <div class="fi-ta-col-manager-header">
            <{{ $headingTag }} class="fi-ta-col-manager-heading">
                {{ __('filament-tables::table.column_manager.heading') }}
            </{{ $headingTag }}>

            <div class="akp-colman-actions">
                <x-filament::link
                    color="gray"
                    tag="button"
                    wire:click="resetTableColumnManager"
                    wire:target="resetTableColumnManager"
                    x-on:click="resetDeferredColumns"
                >
                    {{ __('filament-tables::table.column_manager.actions.reset.label') }}
                </x-filament::link>

                @if ($applyAction->isVisible())
                    {{ $applyAction->label('Terapkan')->size('sm')->extraAttributes([
                        'x-bind:disabled' => 'isLoading || shown(deferredColumns) === 0',
                        'x-bind:class' => "{ 'fi-disabled': shown(deferredColumns) === 0 }",
                    ]) }}
                @endif
            </div>
        </div>

        @if ($hasToggleableColumns)
            <label class="akp-colman-all">
                <input
                    type="checkbox"
                    class="fi-checkbox-input fi-valid"
                    x-bind:checked="shown(deferredColumns) === leaves(deferredColumns).length"
                    x-effect="$el.indeterminate = shown(deferredColumns) > 0 && shown(deferredColumns) < leaves(deferredColumns).length"
                    x-on:change="
                        setAll(deferredColumns, $event.target.checked)
                        deferredColumns = [...deferredColumns]
                        isLive && applyTableColumnManager()
                    "
                />
                <span>Centang semua</span>
                <small
                    x-text="shown(deferredColumns) ? shown(deferredColumns) + ' dari ' + leaves(deferredColumns).length + ' kolom' : 'Pilih minimal satu'"
                    x-bind:class="{ 'akp-colman-warn': shown(deferredColumns) === 0 }"
                    aria-live="polite"
                ></small>
            </label>
        @endif
    </div>

    <x-filament-tables::column-manager.content
        :columns="$columns"
        :has-reorderable-columns="$hasReorderableColumns"
        :has-toggleable-columns="$hasToggleableColumns"
        :reorder-animation-duration="$reorderAnimationDuration"
    />
</div>
