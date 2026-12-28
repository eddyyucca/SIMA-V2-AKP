<?php

namespace App\Filament\Resources\AssetAssignments;

use App\Filament\Resources\AssetAssignments\Pages\ManageAssetAssignments;
use App\Models\Asset;
use App\Models\AssetAssignment;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class AssetAssignmentResource extends Resource
{
    protected static ?string $model = AssetAssignment::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;
    protected static string|UnitEnum|null $navigationGroup = 'Transaksi';
    protected static ?int $navigationSort = 1;
    protected static ?string $modelLabel = 'Serah Terima Aset (BAST)';
    protected static ?string $pluralModelLabel = 'Serah Terima Aset (BAST)';

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['asset', 'from', 'to', 'fromLocation', 'location', 'creator', 'bastFiles']))->columns([
            TextColumn::make('bast_number')->label('No. BAST')->searchable()->sortable()
                ->state(fn ($record) => $record->hasDocument() ? $record->bast_number : null)->placeholder('Tanpa BAST'),
            TextColumn::make('assigned_at')->label('Tanggal')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => AssetAssignment::TYPES[$state]),
            TextColumn::make('asset.asset_tag')->label('Aset')->searchable(['asset_tag', 'serial_number']),
            TextColumn::make('from.name')->label('Dari')->state(fn ($record) => $record->originName())
                ->searchable(query: fn ($query, string $search) => $query
                    ->whereHas('from', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('nik', 'like', "%{$search}%")))
                    ->orWhereHas('fromLocation', fn ($q) => $q->where('name', 'like', "%{$search}%"))),
            TextColumn::make('to.name')->label('Kepada')->searchable(['name', 'nik'])
                ->state(fn ($record) => $record->destinationName()),
            TextColumn::make('location.name')->label('Lokasi')->placeholder('-')->searchable()->toggleable(),
            TextColumn::make('condition')->label('Kondisi')->formatStateUsing(fn ($state) => Asset::CONDITIONS[$state] ?? $state),
            TextColumn::make('creator.name')->label('Dicatat oleh')->toggleable(),
        ])->defaultSort('assigned_at', 'desc')
            ->filters([
                SelectFilter::make('type')->label('Jenis')->options(AssetAssignment::TYPES),
                SelectFilter::make('employee')->label('Karyawan (dari / kepada)')->searchable()
                    ->options(fn () => \App\Models\Employee::optionsWithNik())
                    ->query(fn ($query, array $data) => blank($data['value'] ?? null) ? $query
                        : $query->where(fn ($q) => $q->where('to_employee_id', $data['value'])->orWhere('from_employee_id', $data['value']))),
                Filter::make('assigned_at')->label('Tanggal')
                    ->schema([DatePicker::make('from')->label('Dari tanggal'), DatePicker::make('until')->label('Sampai tanggal')])
                    ->query(fn ($query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('assigned_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('assigned_at', '<=', $d)))
                    ->indicateUsing(fn (array $data) => array_values(array_filter([
                        ($data['from'] ?? null) ? 'Dari ' . \Illuminate\Support\Carbon::parse($data['from'])->format('d/m/Y') : null,
                        ($data['until'] ?? null) ? 'Sampai ' . \Illuminate\Support\Carbon::parse($data['until'])->format('d/m/Y') : null,
                    ]))),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                Action::make('bast_view')->label('Lihat')->icon(Heroicon::OutlinedEye)
                    ->visible(fn ($record) => $record->hasDocument())
                    ->url(fn ($record) => route('bast.view', $record), shouldOpenInNewTab: true),
                Action::make('bast_signed')->label('Scan TTD')->icon(Heroicon::OutlinedDocumentCheck)
                    ->visible(fn ($record) => $record->bastFiles->isNotEmpty())
                    ->url(fn ($record) => route('bast.file', $record->bastFiles->sortByDesc('id')->first()), shouldOpenInNewTab: true),
                Action::make('bast')->label('Unduh BAST')->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn ($record) => $record->hasDocument())
                    ->url(fn ($record) => route('bast.download', $record), shouldOpenInNewTab: true),
            ]);
    }

    public static function canCreate(): bool { return false; }

    public static function getPages(): array
    {
        return ['index' => ManageAssetAssignments::route('/')];
    }
}
