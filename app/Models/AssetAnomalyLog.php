<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu anomali perangkat dengan waktu mulai dan selesai (resolved_at kosong = masih berlangsung). */
class AssetAnomalyLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['asset_id', 'code', 'severity', 'detected_at', 'last_seen_at', 'resolved_at', 'details', 'notified_at'];

    protected $casts = ['detected_at' => 'datetime', 'last_seen_at' => 'datetime', 'resolved_at' => 'datetime', 'notified_at' => 'datetime', 'details' => 'array'];

    public function asset(): BelongsTo { return $this->belongsTo(Asset::class); }

    public function scopeOpen(Builder $q): Builder { return $q->whereNull('resolved_at'); }
}
