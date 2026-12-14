<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class Disposal extends Model
{
    use Audited;
    protected $guarded = [];
    protected $casts = ['approved_at' => 'datetime', 'data_wiped' => 'boolean'];

    public const METHODS = ['sell' => 'Jual', 'auction' => 'Lelang', 'donate' => 'Donasi', 'ewaste' => 'E-waste'];

    /**
     * Nomor dokumen Berita Acara Penghapusan: IT/DSPL/<tahun>/<bulan>/<nomor urut 4 digit>.
     * Bulan = bulan persetujuan (pengajuan yang belum disetujui memakai bulan pengajuan); nomor urut = urutan pengajuan pada bulan itu.
     * Tetap sama untuk pengajuan yang sama.
     */
    public function documentNumber(): string
    {
        $when = $this->approved_at ?? $this->created_at ?? now();
        $col = $this->approved_at ? 'approved_at' : 'created_at';
        $seq = $this->id
            ? static::query()->when($this->approved_at, fn ($q) => $q->where('status', 'approved'))->whereBetween($col, [$when->copy()->startOfMonth(), $when->copy()->endOfMonth()])->where('id', '<=', $this->id)->count()
            : 1;
        return 'IT/DSPL/' . $when->format('Y') . '/' . $when->format('m') . '/' . str_pad((string) max($seq, 1), 4, '0', STR_PAD_LEFT);
    }

    public function asset() { return $this->belongsTo(Asset::class)->withTrashed(); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
