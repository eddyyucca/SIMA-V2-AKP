<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class Disposal extends Model
{
    use Audited;
    protected $guarded = [];
    protected $casts = ['approved_at' => 'datetime', 'data_wiped' => 'boolean'];

    public const METHODS = ['sell' => 'Jual', 'auction' => 'Lelang', 'donate' => 'Donasi', 'ewaste' => 'Limbah'];

    /** Nama file pengajuan scrap yang diunggah (atau nama bawaan untuk dokumen lama). */
    public function documentDownloadName(): string
    {
        $ext = pathinfo((string) $this->ba_pdf_path, PATHINFO_EXTENSION) ?: 'pdf';
        return $this->document_name ?: 'Pengajuan-Scrap-' . $this->id . '.' . $ext;
    }

    public function asset() { return $this->belongsTo(Asset::class)->withTrashed(); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
