<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Filament\Support\WithTrashed;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

class CategoryResource extends Resource
{
    use WithTrashed;

    protected static ?string $model = Category::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;
    protected static string|UnitEnum|null $navigationGroup = 'Master Data';
    protected static ?int $navigationSort = 1;
    protected static ?string $modelLabel = 'Kategori';
    protected static ?string $pluralModelLabel = 'Kategori';
    protected static ?string $recordTitleAttribute = 'name';

    /** Urutan tampil jenis kategori (juga urutan kelompok di tabel). */
    public const TYPES = ['asset' => 'Aset', 'accessory' => 'Accessories', 'consumable' => 'Consumable', 'component' => 'Komponen'];

    private static function typeOrderSql(): string
    {
        $when = collect(array_keys(self::TYPES))->values()->map(fn ($t, $i) => "when '{$t}' then {$i}")->implode(' ');
        return "(case categories.type {$when} else 99 end)";
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(150)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (\Illuminate\Validation\Rules\Unique $rule, \Filament\Schemas\Components\Utilities\Get $get) => $rule->where('type', $get('type'))->whereNull('deleted_at'))
                ->validationMessages(['unique' => 'Kategori dengan nama ini sudah ada pada jenis yang sama.']),
            Select::make('type')->label('Jenis')->options(self::TYPES)->required()->live(),
            TextInput::make('code_prefix')->label('Prefix kode')->helperText('Contoh: NB, MNT (dipakai untuk kode aset otomatis)')->maxLength(10)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (\Illuminate\Validation\Rules\Unique $rule) => $rule->whereNull('deleted_at'))
                ->validationMessages(['unique' => 'Prefix kode ini sudah dipakai kategori lain.']),
            TextInput::make('useful_life_years')->label('Umur ekonomis (tahun)')->numeric()->integer()->minValue(1)->maxValue(50)
                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('type') === 'asset')
                ->helperText('Dipakai untuk menyusutkan aset kategori ini (garis lurus). Kosong = ' . config('depreciation.default_life_years') . ' tahun.'),
            TextInput::make('residual_percent')->label('Nilai residu (% dari harga beli)')->numeric()->minValue(0)->maxValue(100)->suffix('%')->default(0)->dehydrateStateUsing(fn ($state) => filled($state) ? $state : 0)
                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('type') === 'asset'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(function ($query) {
            // jumlah barang per kategori, dihitung dalam satu query
            return $query->addSelect('categories.*')->selectRaw('(' . self::itemsCountSql() . ') as items_count');
        })->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => self::TYPES[$state] ?? $state),
            TextColumn::make('code_prefix')->label('Prefix'),
            TextColumn::make('items_count')->label('Jumlah')->numeric()->sortable(query: fn ($query, string $direction) => $query->orderBy('items_count', $direction))
                ->alignEnd()->badge()->color(fn ($state) => (int) $state > 0 ? 'primary' : 'gray')->tooltip('Jumlah barang di kategori ini'),
            TextColumn::make('useful_life_years')->label('Umur (tahun)')->placeholder('-'),
            TextColumn::make('residual_percent')->label('Residu')->suffix('%')->placeholder('-'),
        ])->groups([
            Group::make('type')->label('Jenis')->collapsible()
                ->getTitleFromRecordUsing(fn (Category $r) => self::TYPES[$r->type] ?? $r->type)
                ->orderQueryUsing(fn ($query, string $direction) => $query->orderByRaw(self::typeOrderSql() . ($direction === 'desc' ? ' desc' : ''))),
        ])->defaultGroup('type')->groupingSettingsHidden()->defaultSort(fn ($query) => $query->orderByRaw(self::typeOrderSql())->orderBy('categories.name'))->filters([
            SelectFilter::make('type')->label('Jenis')->options(self::TYPES),
            SelectFilter::make('isi')->label('Isi kategori')->options(['filled' => 'Ada barang', 'empty' => 'Kosong (belum ada barang)'])
                ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                    'filled' => $query->whereRaw('(' . self::itemsCountSql() . ') > 0'),
                    'empty' => $query->whereRaw('(' . self::itemsCountSql() . ') = 0'),
                    default => $query,
                }),
            TrashedFilter::make(),
        ])->recordActions([EditAction::make(), \App\Filament\Support\ActivityLogAction::make(), DeleteAction::make(), RestoreAction::make(), \App\Filament\Support\PurgeAction::make()]);
    }

    /** SQL jumlah barang (aset, accessories, consumable, komponen yang belum dihapus) pada kategori. */
    private static function itemsCountSql(): string
    {
        return implode(' + ', array_map(
            fn (string $t) => "(select count(*) from {$t} where {$t}.category_id = categories.id and {$t}.deleted_at is null)",
            ['assets', 'accessories', 'consumables', 'components'],
        ));
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
