<?php

namespace App\Filament\Support;

use App\Filament\Resources\AccessoryHandovers\AccessoryHandoverResource;
use App\Filament\Pages\StockHistory\AccessoryStockHistory;
use App\Filament\Pages\StockHistory\ComponentStockHistory;
use App\Filament\Pages\StockHistory\ConsumableStockHistory;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Vendor;
use App\Services\AccessoryHandoverService;
use App\Services\StockService;
use Filament\Notifications\Notification;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Tombol di samping "Buat ..." pada halaman Accessories, Consumable, dan Komponen: Riwayat Stok, Stok Masuk, Stok Keluar.
 * Semuanya bermuara ke StockService / BAST yang sama dengan aksi per baris, jadi data antar halaman selalu nyambung.
 */
class StockHeaderActions
{
    /** @param class-string $class model barang (Accessory | Consumable | Component) */
    public static function make(string $class): array
    {
        return [static::history($class), static::stockIn($class), static::stockOut($class)];
    }

    private static function canManage(): bool { return auth()->user()?->can('manage inventory') ?? false; }

    private static function items(string $class): array
    {
        return $class::orderBy('name')->get()->mapWithKeys(function ($i) use ($class) {
            $left = $class === Consumable::class ? (float) $i->qty . ' ' . $i->unit : $i->qty_available;
            $model = $class === Accessory::class ? $i->brand_model : ($class === Component::class ? $i->brand : null);   // bedakan barang sejenis beda model
            return [$i->id => $i->code . ' — ' . $i->name . (filled($model) ? ' · ' . $model : '') . ' (stok ' . $left . ')'];
        })->all();
    }

    /** Riwayat Stok milik jenis barang itu sendiri (tidak ada halaman gabungan). */
    public static function historyUrl(string $class): string
    {
        return [Accessory::class => AccessoryStockHistory::class, Consumable::class => ConsumableStockHistory::class, Component::class => ComponentStockHistory::class][$class]::getUrl();
    }

    public static function history(string $class): Action
    {
        return Action::make('stock_history')->label('Riwayat Stok')->icon(Heroicon::OutlinedClock)->color('gray')
            ->url(static::historyUrl($class));
    }

    public static function stockIn(string $class): Action
    {
        $integer = $class !== Consumable::class;
        return Action::make('stock_in_header')->label('Stok Masuk')->icon(Heroicon::OutlinedPlusCircle)->color('gray')
            ->visible(fn () => static::canManage())
            ->modalHeading('Stok masuk (pembelian)')
            ->modalDescription('Pilih barang yang dibeli. Tercatat sebagai riwayat pembelian (vendor, harga, tanggal) dan langsung menambah stok.')
            ->fillForm(['received_at' => now()->toDateString()])
            ->schema([
                Select::make('item_id')->label('Barang')->required()->searchable()->live()->options(fn () => static::items($class))
                    ->afterStateUpdated(function ($state, $set) use ($class) {
                        $i = $state ? $class::find($state) : null;
                        if ($i) { $set('vendor_id', $i->vendor_id); $set('unit_price', $i->{$i->priceColumn()}); }
                    }),
                Select::make('vendor_id')->label('Vendor / pemasok')->required()->searchable()
                    ->options(fn () => Vendor::orderBy('name')->pluck('name', 'id'))
                    ->createOptionForm([TextInput::make('name')->label('Nama vendor')->required()])
                    ->createOptionUsing(fn (array $data) => Vendor::create($data)->id),
                TextInput::make('qty')->label('Jumlah')->numeric()->maxValue(1000000)->required()->minValue($integer ? 1 : 0.01)->rules($integer ? ['integer'] : []),
                TextInput::make('unit_price')->label('Harga satuan')->numeric()->maxValue(100000000000)->prefix('Rp')->required()->minValue(0),
                DatePicker::make('received_at')->label('Tanggal terima')->required()->maxDate(now()),
                TextInput::make('reference_no')->label('No. PO / Invoice')->maxLength(100),
                Textarea::make('notes')->label('Catatan'),
            ])
            ->action(fn (array $data, Action $action) => Ui::run(
                fn () => app(StockService::class)->move($class::findOrFail($data['item_id']), 'in', $integer ? (int) $data['qty'] : (float) $data['qty'], [
                    'vendor_id' => $data['vendor_id'], 'unit_price' => (float) $data['unit_price'], 'received_at' => $data['received_at'],
                    'reference_no' => $data['reference_no'] ?? null, 'notes' => $data['notes'] ?? null, 'reason' => 'Pembelian',
                ]),
                'Pembelian dicatat: stok, harga terakhir, dan riwayat sudah diperbarui', $action));
    }

    public const KIND = ['App\\Models\\Accessory' => 'accessory', 'App\\Models\\Consumable' => 'consumable', 'App\\Models\\Component' => 'component'];

    /** Tombol "Stok Keluar" di header: pilih barang + tujuan; hasilnya dokumen BAST yang bisa langsung dicetak. */
    public static function stockOut(string $class): Action
    {
        $kind = self::KIND[$class];
        return Action::make('stock_out_header')->label('Stok Keluar')->icon(Heroicon::OutlinedMinusCircle)->color('gray')
            ->visible(fn () => static::canManage())
            ->modalHeading('Stok keluar')
            ->modalDescription($kind === 'component'
                ? 'Stok keluar = komponen diserahkan ke karyawan / department / lokasi (dokumen BAST). Untuk MEMASANG komponen ke laptop atau PC (upgrade / perbaikan) gunakan tombol "Pasang ke Aset".'
                : 'Setiap stok keluar membuat dokumen BAST.')
            ->modalWidth('3xl')
            ->schema([
                // satu dokumen BAST boleh memuat beberapa barang / model sekaligus (mis. mouse merek A dan merek B)
                Repeater::make('lines')->label('Barang')->required()->minItems(1)->defaultItems(1)
                    ->addAction(fn (\Filament\Actions\Action $action) => $action->label('Tambah Barang')->icon(\Filament\Support\Icons\Heroicon::OutlinedPlus)->button()->color('primary')->size('sm'))->reorderable(false)->columns(4)
                    ->schema([
                        Select::make('item_id')->label('Barang')->required()->searchable()->native(false)->columnSpan(3)
                            ->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems()
                            ->options(fn () => static::items($class)),
                        static::qtyField($kind),
                    ]),
                ...static::outFields($kind, false),
            ])
            ->action(function (array $data, Action $action) use ($kind) {
                $lines = collect($data['lines'] ?? [])->map(fn ($l) => ['item' => $kind . ':' . (int) ($l['item_id'] ?? 0), 'qty' => $l['qty'] ?? null])->all();
                static::runOutLines($action, $kind, $lines, $data);
            });
    }

    /** Isian tujuan stok keluar (dipakai tombol header dan aksi per baris). Perangkat untuk accessories dan consumable (bukan komponen). */
    private static function qtyField(string $kind): TextInput
    {
        return TextInput::make('qty')->label('Jumlah')->numeric()->maxValue(1000000)->required()->default(1)
            ->minValue($kind === 'consumable' ? 0.01 : 1)->rules($kind === 'consumable' ? [] : ['integer']);
    }

    public static function outFields(string $kind, bool $withQty = true): array
    {
        $targets = ['employee' => 'Karyawan', 'department' => 'Department', 'location' => 'Lokasi'] + ($kind !== 'component' ? ['asset' => 'Perangkat'] : []);
        return array_values(array_filter([
            $withQty ? static::qtyField($kind) : null,
            Select::make('target')->label('Tujuan')->options($targets)->default('employee')->live()->required()->native(false),
            Select::make('employee_id')->searchable()->native(false)->options(fn () => Employee::optionsWithNik(true))
                ->label(fn (Get $get) => ($get('target') ?? 'employee') === 'employee' ? 'Karyawan penerima' : 'PIC penerima (opsional)')
                ->required(fn (Get $get) => ($get('target') ?? 'employee') === 'employee'),
            Select::make('department_id')->label('Department')->searchable()->native(false)->options(fn () => Department::options())
                ->visible(fn (Get $get) => $get('target') === 'department')->required(fn (Get $get) => $get('target') === 'department'),
            Select::make('location_id')->label('Lokasi')->searchable()->native(false)->options(fn () => \App\Models\Location::orderBy('name')->pluck('name', 'id'))
                ->visible(fn (Get $get) => $get('target') === 'location')->required(fn (Get $get) => $get('target') === 'location'),
            Select::make('asset_id')->label('Perangkat')->searchable()->native(false)
                ->options(fn () => Asset::orderBy('asset_tag')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->asset_tag} — {$a->brand} {$a->model}"])->all())
                ->visible(fn (Get $get) => $get('target') === 'asset')->required(fn (Get $get) => $get('target') === 'asset'),
            Textarea::make('notes')->label('Catatan (opsional)')->rows(2),
            // tanda tangan langsung di layar (opsional): tercetak di bukti serah terima; yang kosong ditandatangani manual
            \App\Filament\Forms\SignaturePad::handover(),
        ]));
    }

    /** Jalankan stok keluar lewat BAST: sukses -> nomor BAST + tombol cetak; gagal -> alasan, aksi dibatalkan. */
    public static function runOut(Action $action, string $kind, int $itemId, array $data, ?string $title = null): void
    {
        static::runOutLines($action, $kind, [['item' => "$kind:$itemId", 'qty' => $data['qty']]], $data, $title);
    }

    /** Stok keluar beberapa barang dalam satu BAST. $lines = [['item' => 'accessory:1', 'qty' => 2], ...]. */
    public static function runOutLines(Action $action, string $kind, array $lines, array $data, ?string $title = null): void
    {
        $target = $data['target'] ?? 'employee';
        try {
            $employee = ! empty($data['employee_id']) ? Employee::find($data['employee_id']) : null;
            $h = app(AccessoryHandoverService::class)->checkout($employee, $lines, null, $data['notes'] ?? null, [
                'type' => $target, 'department_id' => $data['department_id'] ?? null, 'location_id' => $data['location_id'] ?? null, 'asset_id' => $data['asset_id'] ?? null,
                'signatures' => \App\Filament\Forms\SignaturePad::handoverData($data),
            ]);
        } catch (\InvalidArgumentException $e) {
            Notification::make()->title(($title ?? 'Stok keluar') . ' gagal')->body($e->getMessage())->danger()->send();
            $action->halt();
            return;
        }
        static::handoverNotification($h, ($title ?? 'Stok keluar dicatat') . ' — BAST ' . $h->bast_number)->send();
    }

    /** Notifikasi setelah dokumen dibuat: sudah ditandatangani semua pihak -> tersimpan sebagai dokumen TTD; belum -> cetak, TTD, unggah. */
    public static function handoverNotification(\App\Models\AccessoryHandover $h, string $title): Notification
    {
        $signed = $h->files()->latest('id')->first();
        return $signed
            ? Notification::make()->success()->title($title)->body('Semua pihak sudah tanda tangan: dokumen langsung tersimpan sebagai dokumen bertanda tangan. Tidak perlu cetak & unggah.')
                ->actions([\Filament\Actions\Action::make('open')->label('Lihat Dokumen TTD')->url(route('accessory-bast.file', $signed), shouldOpenInNewTab: true)->button()])
            : Notification::make()->success()->title($title)->body(filled($h->meta['signatures'] ?? null)
                    ? 'Tanda tangan belum lengkap. Cetak dokumen, lengkapi tanda tangan, lalu unggah scan-nya.'
                    : 'Cetak, tanda tangani, lalu unggah scan-nya.')
                ->actions([\Filament\Actions\Action::make('print')->label('Cetak BAST')->url(route('accessory-bast.view', $h), shouldOpenInNewTab: true)->button()]);
    }

    /** Aksi "Keluarkan" per baris barang (consumable / komponen / accessories). */
    public static function rowStockOut(string $class, string $name = 'stock_out', string $label = 'Keluarkan'): Action
    {
        $kind = self::KIND[$class];
        return Action::make($name)->label($label)->icon(Heroicon::OutlinedMinusCircle)
            ->visible(fn () => static::canManage())
            ->modalHeading(fn ($record) => 'Stok keluar: ' . $record->name)
            ->modalDescription($kind === 'component'
                ? 'Stok keluar = komponen diserahkan ke karyawan / department / lokasi (dokumen BAST). Untuk MEMASANG ke laptop atau PC gunakan "Pasang ke Aset".'
                : 'Setiap stok keluar membuat dokumen BAST.')
            ->modalWidth('3xl')
            ->schema(static::outFields($kind))
            ->action(fn (array $data, $record, Action $action) => static::runOut($action, $kind, (int) $record->getKey(), $data));
    }
}
