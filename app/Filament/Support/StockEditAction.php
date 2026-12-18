<?php

namespace App\Filament\Support;

use App\Models\Consumable;
use App\Services\StockService;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Edit Accessories / Consumable / Komponen: semua isian boleh diubah (salah input, revisi data).
 * Kolom stok tidak ditimpa langsung: selisihnya dicatat sebagai pergerakan "Koreksi" lewat StockService,
 * sehingga riwayat stok, stok tersedia, dan notifikasi stok minimum tetap konsisten.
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
                ? 'Ubah hanya untuk koreksi (salah input / hasil hitung fisik). Selisihnya tercatat sebagai "Koreksi" di riwayat stok. Pembelian baru tetap lewat Stok Masuk.'
                : 'Isi jumlah stok saat barang pertama kali dicatat.')
            ->live(onBlur: true);
        return $integer ? $field->integer() : $field;
    }

    /** Alasan koreksi: muncul saat edit, wajib bila stok diubah. */
    public static function reasonField(string $class): Textarea
    {
        $col = static::stockColumn($class);
        return Textarea::make('stock_reason')->label('Alasan koreksi stok')->rows(2)->maxLength(250)
            ->visibleOn('edit')
            ->visible(fn ($get, ?Model $record) => $record && filled($get($col)) && (float) $get($col) !== (float) $record->{$col})
            ->required(fn ($get, ?Model $record) => $record && filled($get($col)) && (float) $get($col) !== (float) $record->{$col})
            ->placeholder('mis. salah input stok awal, hasil stock opname');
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
