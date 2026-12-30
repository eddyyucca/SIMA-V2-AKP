<?php

namespace App\Filament\Resources\AssetModels;

use App\Filament\Resources\AssetModels\Pages\ManageAssetModels;
use App\Filament\Support\WithTrashed;
use App\Models\AssetModel;
use App\Models\Brand;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class AssetModelResource extends Resource
{
    use WithTrashed;

    protected static ?string $model = AssetModel::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;
    protected static string|UnitEnum|null $navigationGroup = 'Master Data';
    protected static ?int $navigationSort = 7;
    protected static ?string $modelLabel = 'Model';
    protected static ?string $pluralModelLabel = 'Model';
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('brand_id')->label('Merek')->required()->searchable()->preload()->live()
                ->options(fn () => Brand::orderBy('name')->pluck('name', 'id'))
                ->createOptionForm([\App\Filament\Support\QuickAdd::nameInput('Nama merek', 'brands', message: 'Merek ini sudah ada.')])
                ->createOptionUsing(fn (array $data) => Brand::resolve($data['name'])->id),
            Select::make('category_id')->label('Kategori aset')->searchable()->options(fn () => Category::where('type', 'asset')->pluck('name', 'id')),
            TextInput::make('name')->label('Nama model')->required()->maxLength(150)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('brand_id', $get('brand_id')))
                ->validationMessages(['unique' => 'Model ini sudah ada pada merek tersebut.']),
            FileUpload::make('photo_path')->label('Foto model')->image()->maxSize(5120)->disk('public')->imageResizeMode('contain')->imageResizeTargetWidth('1600')->imageResizeTargetHeight('1600')->imageResizeUpscale(false)->visibility('public')->directory('models')
                ->helperText('Tampil pada semua aset bermodel ini yang belum punya foto sendiri.'),
            Textarea::make('default_specs')->label('Spesifikasi bawaan')->helperText('Terisi otomatis ke spesifikasi aset baru yang memakai model ini.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['brand', 'category'])->withCount('assets'))->columns([
            \Filament\Tables\Columns\ImageColumn::make('photo_path')->label('Foto')->circular()->imageSize(40)->checkFileExistence(false)->extraImgAttributes(['loading' => 'lazy', 'decoding' => 'async'])
                ->getStateUsing(fn ($record) => \App\Support\Thumb::url($record->photo_path, 96)),
            TextColumn::make('brand.name')->label('Merek')->searchable()->sortable(),
            TextColumn::make('name')->label('Model')->searchable()->sortable()->weight('bold'),
            TextColumn::make('category.name')->label('Kategori'),
            TextColumn::make('default_specs')->label('Spesifikasi bawaan')->limit(50)->toggleable(),
            TextColumn::make('assets_count')->label('Jumlah aset')->sortable(),
        ])->groups([
            Group::make('category_id')->label('Kategori')->collapsible()
                ->getTitleFromRecordUsing(fn (AssetModel $r) => $r->category?->name ?? 'Tanpa kategori')
                ->orderQueryUsing(fn ($query, string $direction) => $query->orderByRaw(self::categoryNameSql() . ' ' . ($direction === 'desc' ? 'desc' : 'asc') . ' nulls last')),
        ])->defaultGroup('category_id')->groupingSettingsHidden()
          ->defaultSort(fn ($query) => $query->orderByRaw('(select b.name from brands b where b.id = asset_models.brand_id)')->orderBy('asset_models.name'))
          ->filters([
            // Merek mengikuti Kategori yang sedang dipilih, supaya tidak menawarkan merek yang tidak punya model di kategori itu.
            SelectFilter::make('brand_id')->label('Merek')->searchable()
                ->options(function ($livewire) {
                    $cat = \App\Filament\Support\FilterScope::value($livewire, 'category_id');
                    $opts = Brand::when($cat, fn ($q) => $q->whereIn('id', AssetModel::where('category_id', $cat)->whereNotNull('brand_id')->select('brand_id')))
                        ->orderBy('name')->pluck('name', 'id')->all();

                    return \App\Filament\Support\FilterScope::keepSelected($opts, \App\Filament\Support\FilterScope::value($livewire, 'brand_id'), fn ($id) => Brand::find($id)?->name);
                }),
            SelectFilter::make('category_id')->label('Kategori')->searchable()->options(fn () => Category::where('type', 'asset')->orderBy('name')->pluck('name', 'id')),
            TrashedFilter::make(),
        ])->recordActions([
            EditAction::make(),
            DeleteAction::make()->before(function (AssetModel $record, Action $action) {
                if ($record->assets()->exists()) {
                    Notification::make()->title('Model masih dipakai')->body('Ada aset yang memakai model ini.')->danger()->send();
                    $action->halt();
                }
            }),
            RestoreAction::make(), \App\Filament\Support\PurgeAction::make(),
        ]);
    }

    /** Nama kategori sebagai kunci urut kelompok (kategori A–Z; model tanpa kategori di akhir). */
    private static function categoryNameSql(): string
    {
        return '(select c.name from categories c where c.id = asset_models.category_id)';
    }

    public static function getPages(): array
    {
        return ['index' => ManageAssetModels::route('/')];
    }
}
