<?php

namespace App\Filament\Support;

use App\Models\Component;
use App\Models\Consumable;
use App\Models\Vendor;
use App\Services\StockService;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Edit Accessories / Consumable / Komponen: semua isian boleh diubah (salah input, revisi data).
 * Kolom stok tidak ditimpa langsung: selisihnya dicatat sebagai pergerakan "Koreksi" lewat StockService,
 * sehingga riwayat stok, stok tersedia, dan notifikasi stok minimum tetap konsisten.
 * Isian pembelian (tanggal, No. PO, vendor, harga) mengoreksi pembelian terakhir, supaya barang dan riwayatnya tidak pernah berbeda.
 */
class StockEditAction
{
    /** Kolom stok tiap jenis barang. */
    public static function stockColumn(Model|string $item): string
    {
        $class = is_string($item) ? $item : $item::class;
        return $class === Consumable::class ? 'qty' : 'qty_total';
    }

    /** Isian stok: "Stok awal" saat dibuat, "Total stok" saat diedit (perubahan = koreksi tercatat). */
    public static function stockField(string $class, string $label = 'Stok awal'): TextInput
    {
        $integer = $class !== Consumable::class;
        $field = TextInput::make(static::stockColumn($class))
            ->label(fn (string $operation) => $operation === 'edit' ? 'Total stok' : $label)
            ->numeric()->default(0)->minValue(0)->maxValue(1000000)
            // kosong saat dibuat = 0; kosong saat diedit = tidak diubah (jangan sampai stok terhapus tidak sengaja)
            ->dehydrateStateUsing(fn ($state, string $operation, ?Model $record) => filled($state) ? $state : ($operation === 'edit' && $record ? $record->{static::stockColumn($record)} : 0))
            ->helperText(fn (string $operation) => $operation === 'edit'
                ? 'Hanya untuk koreksi; selisihnya tercatat di riwayat stok. Pembelian baru lewat Stok Masuk.'
                : 'Isi jumlah stok saat barang pertama kali dicatat.')
            ->live(onBlur: true);
        return $integer ? $field->integer() : $field;
    }

    /** Alasan koreksi: muncul saat edit, wajib bila stok diubah. */
    public static function reasonField(string $class): Textarea
    {
        $col = static::stockColumn($class);
        return Textarea::make('stock_reason')->label('Alasan koreksi stok')->rows(2)->maxLength(250)
            ->columnSpanFull()
            ->visibleOn('edit')
            ->visible(fn ($get, ?Model $record) => $record && filled($get($col)) && (float) $get($col) !== (float) $record->{$col})
            ->required(fn ($get, ?Model $record) => $record && filled($get($col)) && (float) $get($col) !== (float) $record->{$col})
            ->placeholder('mis. salah input stok awal, hasil stock opname');
    }

    /** Bagian "Stok": jumlah, batas minimum, dan alasan bila jumlahnya dikoreksi. */
    public static function stockSection(string $class): Section
    {
        $min = TextInput::make('min_qty')->label('Stok minimum')->numeric()->default(0)->minValue(0)->maxValue(1000000)
            ->dehydrateStateUsing(fn ($state) => filled($state) ? $state : 0)
            ->helperText('Diberi tanda merah bila stok sampai di angka ini.');

        return Section::make('Stok')->columns(2)->columnSpanFull()->schema([
            static::stockField($class),
            $class === Consumable::class ? $min : $min->integer(),
            static::reasonField($class),
        ]);
    }

    /** Bagian pembelian: saat dibuat = pembelian awal; saat diedit = pembelian terakhir. */
    public static function purchaseSection(string $class): Section
    {
        return Section::make(fn (string $operation) => $operation === 'edit' ? 'Pembelian terakhir' : 'Pembelian awal')
            ->description(fn (string $operation, ?Model $record) => match (true) {
                $operation !== 'edit' => 'Dicatat sebagai pembelian pertama bila stok awal diisi.',
                static::hasReceipts($record) => 'Terisi otomatis dari Stok Masuk terbaru. Mengubahnya di sini ikut mengoreksi pembelian itu di riwayat dan laporan.',
                default => 'Barang ini belum punya riwayat pembelian. Isian ini diperbarui otomatis saat ada Stok Masuk.',
            })
            ->columns(2)->columnSpanFull()->schema([
                DatePicker::make('purchase_date')->label('Tanggal beli')->maxDate(now())
                    ->required(fn (?Model $record) => static::hasReceipts($record))
                    ->rule(fn (?Model $record) => static::staysLatest($record))
                    ->helperText(fn (string $operation) => $operation === 'edit' ? null : 'Kosong = hari ini.'),
                TextInput::make('reference_no')->label('No. PO / Invoice')->maxLength(100),
                QuickAdd::vendor(Select::make('vendor_id')->label('Vendor')->options(fn () => Vendor::orderBy('name')->pluck('name', 'id'))),
                TextInput::make(static::priceColumn($class))->label('Harga satuan')->numeric()->prefix('Rp')->default(0)->minValue(0)->maxValue(100000000000)
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? $state : 0),
            ]);
    }

    private static function priceColumn(string $class): string
    {
        return $class === Component::class ? 'price' : 'unit_price';
    }

    private static function hasReceipts(?Model $record): bool
    {
        return (bool) $record?->receipts()->exists();
    }

    /** Tanggal baru tidak boleh membuat pembelian ini kalah baru dari pembelian lain: yang tampil di form akan berganti ke pembelian itu. */
    private static function staysLatest(?Model $record): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($record) {
            [$latest, $previous] = $record ? $record->receipts()->orderByDesc('received_at')->orderByDesc('id')->limit(2)->get()->pad(2, null)->all() : [null, null];
            if (! $previous) return;
            $day = Carbon::parse($value)->toDateString();
            $other = $previous->received_at->toDateString();
            if ($day < $other || ($day === $other && $latest->id < $previous->id)) {
                $fail('Ada pembelian lain tanggal ' . $previous->received_at->format('d/m/Y') . '. Untuk tanggal yang lebih lama, koreksi lewat menu Riwayat Pembelian Stok.');
            }
        };
    }

    /** Isian pembelian yang diubah pengguna diteruskan ke pembelian terakhir (bila ada). Dipanggil sebelum barangnya disimpan. */
    private static function syncLatestReceipt(Model $record, array $data): void
    {
        $price = $record->priceColumn();
        $new = ['purchase_date' => null, 'reference_no' => null, 'vendor_id' => null, $price => 0];
        foreach ($new as $key => $_) $new[$key] = array_key_exists($key, $data) ? $data[$key] : $record->{$key};
        $day = fn ($value) => filled($value) ? Carbon::parse($value)->toDateString() : null;

        $changed = $day($new['purchase_date']) !== $day($record->purchase_date)
            || (string) $new['reference_no'] !== (string) $record->reference_no
            || (int) $new['vendor_id'] !== (int) $record->vendor_id
            || abs((float) $new[$price] - (float) $record->{$price}) >= 0.005;
        if (! $changed || ! ($receipt = $record->latestReceipt())) return;

        $receipt->update([
            'received_at' => $day($new['purchase_date']) ?? $receipt->received_at, 'reference_no' => $new['reference_no'],
            'vendor_id' => $new['vendor_id'], 'unit_price' => $new[$price],
        ]);
    }

    public static function make(): EditAction
    {
        return EditAction::make()->using(function (Model $record, array $data, EditAction $action) {
            $col = static::stockColumn($record);
            $reason = trim((string) ($data['stock_reason'] ?? ''));
            $target = array_key_exists($col, $data) ? (float) $data[$col] : null;
            unset($data[$col], $data['qty_available'], $data['stock_reason']);

            try {
                DB::transaction(function () use ($record, $data, $col, $target, $reason) {
                    static::syncLatestReceipt($record, $data);
                    $record->update($data);
                    if ($target === null) return;
                    $delta = $target - (float) $record->fresh()->{$col};
                    if ($record instanceof Consumable) $delta = round($delta, 2);
                    if ($delta == 0) return;
                    app(StockService::class)->move($record, 'adjust', $delta, [
                        'reason' => 'Koreksi stok (edit data)',
                        'notes' => $reason !== '' ? mb_substr($reason, 0, 250) : null,
                    ]);
                });
            } catch (\InvalidArgumentException $e) {
                Notification::make()->danger()->title('Perubahan tidak disimpan')
                    ->body(str_contains($e->getMessage(), 'melebihi') || str_contains($e->getMessage(), 'tidak valid')
                        ? 'Total stok tidak boleh lebih kecil dari jumlah yang sedang dipegang / terpasang. ' . $e->getMessage()
                        : $e->getMessage())
                    ->send();
                $action->halt();
            }
            return $record;
        });
    }
}
