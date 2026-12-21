<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AssetAssignment extends Model
{
    protected $guarded = [];
    protected $casts = ['assigned_at' => 'datetime', 'equipment_updated_at' => 'datetime'];

    public const TYPES = ['checkout' => 'Serah Terima', 'checkin' => 'Pengembalian', 'transfer' => 'Mutasi'];

    /** Nomor BAST aset: IT/BAST/2026/11/0053 (urut per bulan). Format lama (tanpa "IT/") dikonversi oleh perintah bast:renumber-assets. */
    public const NUMBER_PREFIX = 'IT/BAST/';
    public const LEGACY_NUMBER_PREFIX = 'BAST/';

    /** Jenis yang punya dokumen BAST (nomor, PDF, tanda tangan). Pengembalian hanya dicatat sebagai riwayat, tanpa file. */
    public const DOCUMENT_TYPES = ['checkout', 'transfer'];

    public static function typeHasDocument(string $type): bool { return in_array($type, self::DOCUMENT_TYPES, true); }

    /**
     * BAST hanya ada bila serah terima / mutasi punya karyawan penerima. Penempatan aset ke sebuah lokasi
     * (checkout tanpa penerima) cukup dicatat di riwayat: tanpa nomor, tanda tangan, PDF, dan email.
     * Baris lama yang sudah terlanjur bernomor atau ber-PDF (mis. hasil impor SIMA, penerimanya tidak tertaut)
     * tetap dihitung berdokumen supaya dokumennya tidak hilang dari daftar dan tetap bisa dibuka.
     */
    public function hasDocument(): bool
    {
        return self::typeHasDocument((string) $this->type)
            && ($this->to_employee_id !== null || filled($this->bast_number) || filled($this->bast_pdf_path));
    }

    /** Baris yang berdokumen BAST, sebagai query. Pasangan dari hasDocument(). */
    public function scopeWithDocument(Builder $q): Builder
    {
        return $q->whereIn('type', self::DOCUMENT_TYPES)
            ->where(fn (Builder $q) => $q->whereNotNull('to_employee_id')->orWhereNotNull('bast_number')->orWhereNotNull('bast_pdf_path'));
    }

    /** Waktu acuan kelengkapan pada dokumen BAST ini: terakhir diperbarui, atau tanggal BAST. */
    public function equipmentAsOf(): \Illuminate\Support\Carbon
    {
        return $this->equipment_updated_at ?? $this->assigned_at;
    }

    public function asset() { return $this->belongsTo(Asset::class)->withTrashed(); }
    public function from() { return $this->belongsTo(Employee::class, 'from_employee_id'); }
    public function to() { return $this->belongsTo(Employee::class, 'to_employee_id'); }
    public function location() { return $this->belongsTo(Location::class); }
    public function bastFiles() { return $this->hasMany(AssetBastFile::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
