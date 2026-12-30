<?php

namespace App\Filament\Support;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use App\Models\Vendor;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Tombol "Log Perubahan" untuk satu baris data: siapa yang menginput, kapan, dan kolom apa yang berubah.
 *
 * Datanya sudah lama direkam oleh trait Audited (spatie/laravel-activitylog); yang belum ada hanyalah cara melihatnya.
 */
class ActivityLogAction
{
    /** Kolom yang tidak perlu ditampilkan: hanya ramai, tidak menjelaskan apa pun ke pengguna. */
    private const HIDDEN = ['id', 'created_at', 'updated_at', 'deleted_at', 'remember_token', 'password',
        // brand/model berisi salinan nama dari brand_id/asset_model_id (lihat Asset::saving); menampilkan keduanya hanya mengulang
        'brand', 'model'];

    /** Kolom nominal rupiah. */
    private const MONEY = ['purchase_price', 'rental_monthly_cost', 'rental_deposit', 'unit_price', 'price', 'total', 'salvage_value'];

    /** Nama kolom dalam bahasa Indonesia; yang tidak terdaftar ditampilkan apa adanya (underscore jadi spasi). */
    private const LABELS = [
        'asset_tag' => 'Kode aset', 'name' => 'Nama', 'serial_number' => 'Serial number', 'status' => 'Status',
        'condition' => 'Kondisi', 'category_id' => 'Kategori', 'brand_id' => 'Merek', 'asset_model_id' => 'Model',
        'location_id' => 'Lokasi', 'employee_id' => 'Pemegang', 'vendor_id' => 'Vendor', 'department_id' => 'Department',
        'purchase_date' => 'Tanggal beli', 'purchase_price' => 'Harga beli', 'warranty_until' => 'Garansi sampai',
        'po_pr_no' => 'No. PO / PR', 'reference_no' => 'No. PO / Invoice', 'unit_price' => 'Harga satuan', 'price' => 'Harga', 'compatible_with' => 'Kompatibel untuk', 'qty_total' => 'Total stok',
        'notes' => 'Catatan', 'specs' => 'Spesifikasi', 'spec_data' => 'Spesifikasi terstruktur',
        'qty' => 'Jumlah', 'qty_available' => 'Stok tersedia', 'min_qty' => 'Stok minimum', 'unit' => 'Satuan',
        'type' => 'Tipe', 'parent_asset_id' => 'Terpasang di', 'ownership' => 'Kepemilikan', 'brand' => 'Merek', 'model' => 'Model',
        'photo_path' => 'Foto', 'documents' => 'Dokumen', 'pic_id' => 'PIC IT', 'status_reason' => 'Alasan ubah status',
        'useful_life_years' => 'Umur ekonomis', 'residual_percent' => 'Nilai residu', 'capacity_gb' => 'Kapasitas (GB)',
    ];

    /** Kolom kunci asing: nilainya angka, yang berguna bagi pembaca adalah namanya. */
    private const RELATIONS = [
        'category_id' => Category::class, 'brand_id' => Brand::class,
        'asset_model_id' => AssetModel::class, 'location_id' => Location::class,
        'employee_id' => Employee::class, 'vendor_id' => Vendor::class,
        'department_id' => Department::class, 'parent_asset_id' => Asset::class,
        'pic_id' => User::class, 'user_id' => User::class,
    ];

    private const EVENTS = [
        'created' => ['Dibuat', 'success'],
        'updated' => ['Diubah', 'warning'],
        'deleted' => ['Dihapus', 'danger'],
        'restored' => ['Dipulihkan', 'info'],
    ];

    public static function make(): Action
    {
        return Action::make('activity_log')->label('Log Perubahan')->icon(Heroicon::OutlinedClock)->color('gray')
            ->modalHeading(fn (Model $record) => 'Log perubahan: '.static::title($record))
            ->modalDescription('Siapa yang menginput dan mengubah data ini, beserta nilai sebelum dan sesudahnya.')
            ->modalContent(fn (Model $record) => view('filament.activity-log', ['entries' => static::entries($record)]))
            ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('3xl');
    }

    private static function title(Model $record): string
    {
        return (string) ($record->getAttribute('asset_tag') ?: $record->getAttribute('name') ?: '#'.$record->getKey());
    }

    /**
     * Entri log terbaru untuk satu record, sudah diterjemahkan jadi daftar perubahan yang bisa dibaca.
     *
     * @return Collection<int, array{event: string, color: string, at: Carbon, by: string, changes: array<int, array{label: string, from: ?string, to: ?string}>}>
     */
    public static function entries(Model $record, int $limit = 50): Collection
    {
        return Activity::query()->with('causer')
            ->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey())
            ->latest('id')->limit($limit)->get()
            ->map(function (Activity $a) {
                [$event, $color] = self::EVENTS[$a->event] ?? [$a->event ?: 'Aktivitas', 'gray'];

                return [
                    'event' => $event,
                    'color' => $color,
                    'at' => $a->created_at,
                    'by' => $a->causer?->getAttribute('name') ?: 'Sistem',
                    'changes' => static::changes($a),
                ];
            });
    }

    /** @return array<int, array{label: string, from: ?string, to: ?string}> */
    private static function changes(Activity $a): array
    {
        $new = (array) data_get($a->properties, 'attributes', []);
        $old = (array) data_get($a->properties, 'old', []);
        // Daftar status/kondisi hanya berlaku untuk Aset; model lain memakai nilai status yang berbeda.
        $enums = $a->subject_type === Asset::class
            ? ['status' => Asset::STATUSES, 'condition' => Asset::CONDITIONS, 'ownership' => ['owned' => 'Milik sendiri', 'rented' => 'Sewa']]
            : [];
        $rows = [];
        foreach ($new as $key => $value) {
            if (in_array($key, self::HIDDEN, true)) {
                continue;
            }
            $before = static::text($old[$key] ?? null, $key, $enums);
            $after = static::text($value, $key, $enums);
            if ($before === $after) {
                continue;
            }
            $rows[] = ['label' => self::LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key)), 'from' => $before, 'to' => $after];
        }

        return $rows;
    }

    /** Nilai apa pun (kunci asing, tanggal, array, boolean, null) jadi satu baris teks pendek yang bisa dibaca. */
    private static function text(mixed $value, string $key = '', array $enums = []): ?string
    {
        $text = match (true) {
            $value === null || $value === '' => null,
            is_bool($value) => $value ? 'Ya' : 'Tidak',
            isset($enums[$key][$value]) => $enums[$key][$value],
            isset(self::RELATIONS[$key]) => static::related($key, $value),
            is_array($value) => static::flatten($value),
            in_array($key, self::MONEY, true) && is_numeric($value) => 'Rp '.number_format((float) $value, 0, ',', '.'),
            default => static::date((string) $value),
        };

        return $text === null ? null : Str::limit(trim(preg_replace('/\s+/', ' ', $text)), 120);
    }

    /** Nama dari baris yang ditunjuk kunci asing; kalau datanya sudah hilang, angkanya ditampilkan apa adanya. */
    private static function related(string $key, mixed $id): string
    {
        static $cache = [];
        $memo = $key.':'.$id;
        if (! array_key_exists($memo, $cache)) {
            $row = (self::RELATIONS[$key])::query()->withoutGlobalScopes()->find($id);
            $cache[$memo] = $row?->getAttribute('asset_tag') ?: $row?->getAttribute('name');
        }

        return (string) ($cache[$memo] ?: '#'.$id);
    }

    /** Array jadi daftar bernilai: daftar biasa dipisah koma, array berpasangan ditulis "kunci: nilai". */
    private static function flatten(array $value): string
    {
        $parts = [];
        foreach ($value as $k => $v) {
            $v = is_array($v) ? static::flatten($v) : (is_bool($v) ? ($v ? 'Ya' : 'Tidak') : (string) $v);
            if ($v === '') {
                continue;
            }
            $parts[] = is_int($k) ? $v : str_replace('_', ' ', (string) $k).': '.$v;
        }

        return implode(', ', $parts);
    }

    /** Tanggal/waktu ISO jadi format lokal; teks lain dikembalikan apa adanya. */
    private static function date(string $value): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}|$)/', $value)) {
            return $value;
        }

        try {
            // Nilai tersimpan dalam UTC; yang dilihat pengguna di formulir adalah waktu lokal aplikasi.
            $at = Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return $value;
        }

        return $at->format($at->format('H:i') === '00:00' ? 'd/m/Y' : 'd/m/Y H:i');
    }
}
