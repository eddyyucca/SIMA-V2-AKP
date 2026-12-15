<?php

namespace App\Filament\Resources\StockReceipts;

use App\Filament\Resources\StockReceipts\Pages\ManageStockReceipts;
use App\Models\Accessory;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\StockReceipt;
use App\Models\Vendor;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class StockReceiptResource extends Resource
{
    protected static ?string $model = StockReceipt::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;
    protected static string|UnitEnum|null $navigationGroup = 'Transaksi';
    protected static ?int $navigationSort = 6;
    protected static ?string $modelLabel = 'Pembelian Stok';
    protected static ?string $pluralModelLabel = 'Riwayat Pembelian Stok';

    public const KINDS = [Accessory::class => 'Accessory', Consumable::class => 'Consumable', Component::class => 'Komponen'];

    /** Koreksi data pembelian (vendor, harga, tanggal, no. PO). Jumlah tidak diubah di sini: gunakan koreksi stok. */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            \App\Filament\Support\QuickAdd::vendor(Select::make('vendor_id')->label('Vendor / pemasok')->required()->options(fn () => Vendor::orderBy('name')->pluck('name', 'id'))),
            TextInput::make('unit_price')->label('Harga satuan')->numeric()->maxValue(100000000000)->prefix('Rp')->required()->minValue(0),
            DatePicker::make('received_at')->label('Tanggal terima')->required()->maxDate(now()),
            TextInput::make('reference_no')->label('No. PO / Invoice')->maxLength(100),
            Textarea::make('notes')->label('Catatan'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['stockable', 'vendor', 'creator']))->columns([
            TextColumn::make('received_at')->label('Tanggal')->date('d/m/Y')->sortable(),
            TextColumn::make('stockable_type')->label('Jenis')->formatStateUsing(fn ($state) => self::KINDS[$state] ?? $state)->badge(),
            TextColumn::make('stockable.name')->label('Barang')
                ->searchable(query: fn ($query, string $search) => $query->whereHasMorph('stockable', array_keys(self::KINDS), fn ($q) => $q->where('name', 'like', "%{$search}%"))),
            TextColumn::make('vendor.name')->label('Vendor')->sortable(),
            TextColumn::make('reference_no')->label('No. PO')->searchable(),
            TextColumn::make('qty')->label('Jumlah')->numeric(decimalPlaces: 0),
            TextColumn::make('unit_price')->label('Harga satuan')->money('IDR', locale: 'id')->sortable(),
            TextColumn::make('total')->label('Total')->state(fn ($record) => $record->total)->money('IDR', locale: 'id')
                ->summarize(Summarizer::make()->label('Total belanja')->using(fn ($query) => $query->sum(DB::raw('qty * unit_price')))->money('IDR', locale: 'id')),
            TextColumn::make('creator.name')->label('Dicatat oleh')->toggleable(isToggledHiddenByDefault: true),
        ])->defaultSort('received_at', 'desc')->filters([
            SelectFilter::make('stockable_type')->label('Jenis barang')->options(self::KINDS),
            SelectFilter::make('vendor_id')->label('Vendor')->options(fn () => Vendor::orderBy('name')->pluck('name', 'id')),
            Filter::make('period')->label('Periode')->schema([DatePicker::make('from')->label('Dari tanggal'), DatePicker::make('until')->label('Sampai tanggal')])
                ->query(fn ($query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('received_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('received_at', '<=', $d))),
        ])->recordActions([EditAction::make()->label('Koreksi'), self::deleteAction()])->toolbarActions([BulkActionGroup::make([self::bulkDeleteAction()])]);
    }

    /** Hapus pembelian yang tidak valid; stok boleh ikut dikurangi sebesar jumlah pembelian. */
    public static function deleteAction(): Action
    {
        return Action::make('hapus')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn () => auth()->user()->can('manage inventory'))
            ->modalHeading('Hapus riwayat pembelian?')
            ->modalDescription(fn ($record) => 'Pembelian ' . rtrim(rtrim(number_format((float) $record->qty, 2, ',', '.'), '0'), ',') . ' × ' . ($record->stockable?->name ?? '-') . ' tanggal ' . $record->received_at->format('d/m/Y') . ' akan dihapus. Tindakan ini tercatat di audit log.')
            ->modalSubmitActionLabel('Ya, hapus')
            ->schema([
                Toggle::make('reverse_stock')->label('Kurangi stok sebesar jumlah pembelian ini')->default(true)
                    ->helperText('Aktifkan jika barang dari pembelian ini memang tidak pernah masuk (data salah). Matikan jika hanya riwayat harganya yang keliru dan stok sudah benar.'),
            ])
            ->action(function (array $data, $record, Action $action) {
                \App\Filament\Support\Ui::run(fn () => self::destroyReceipt($record, ! empty($data['reverse_stock'])), 'Pembelian dihapus', $action);
            });
    }

    /** Hapus banyak pembelian sekaligus (centang baris). Tiap baris diproses sendiri; yang gagal dilaporkan dan tidak menggagalkan yang lain. */
    public static function bulkDeleteAction(): BulkAction
    {
        return BulkAction::make('hapus_terpilih')->label('Hapus terpilih')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn () => auth()->user()->can('manage inventory'))
            ->requiresConfirmation()
            ->modalHeading('Hapus pembelian terpilih?')
            ->modalDescription('Pembelian yang dipilih akan dihapus dan tercatat di audit log.')
            ->modalSubmitActionLabel('Ya, hapus')
            ->deselectRecordsAfterCompletion()
            ->schema([
                Toggle::make('reverse_stock')->label('Kurangi stok sebesar jumlah tiap pembelian')->default(true)
                    ->helperText('Aktifkan jika barangnya tidak pernah masuk (data salah). Matikan jika hanya riwayatnya yang keliru dan stok sudah benar.'),
            ])
            ->action(function (array $data, \Illuminate\Support\Collection $records) {
                $ok = 0;
                $failed = [];
                foreach ($records as $record) {
                    try {
                        self::destroyReceipt($record, ! empty($data['reverse_stock']));
                        $ok++;
                    } catch (\InvalidArgumentException $e) {
                        $failed[] = ($record->stockable?->name ?? '-') . ' (' . $record->received_at->format('d/m/Y') . '): ' . $e->getMessage();
                    }
                }
                if ($ok) {
                    \Filament\Notifications\Notification::make()->title("{$ok} pembelian dihapus")->success()->send();
                }
                if ($failed) {
                    \Filament\Notifications\Notification::make()->title(count($failed) . ' pembelian gagal dihapus')->body(implode(' | ', $failed))->danger()->persistent()->send();
                }
            });
    }

    /** Hapus satu pembelian; bila diminta, stok barang dikurangi sebesar jumlahnya (satu transaksi). */
    public static function destroyReceipt(StockReceipt $record, bool $reverseStock): void
    {
        DB::transaction(function () use ($record, $reverseStock) {
            $item = $record->stockable;
            if ($reverseStock && $item && ! $item->trashed()) {
                app(\App\Services\StockService::class)->move($item, 'adjust', -(float) $record->qty, ['reason' => 'Koreksi: pembelian tidak valid dihapus', 'notes' => $record->reference_no ? 'No. PO ' . $record->reference_no : null]);
            }
            $record->delete();
        });
    }

    public static function canCreate(): bool { return false; }

    public static function getPages(): array
    {
        return ['index' => ManageStockReceipts::route('/')];
    }
}
