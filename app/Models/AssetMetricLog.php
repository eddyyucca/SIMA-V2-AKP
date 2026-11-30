<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu titik riwayat CPU/RAM/disk dari satu heartbeat agent (disimpan 14 hari, lalu hanya ringkasan per jam). */
class AssetMetricLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['asset_id', 'reported_at', 'samples', 'cpu_avg', 'cpu_max', 'ram_avg', 'ram_max', 'disk_used_percent', 'agent_version', 'top_processes'];

    protected $casts = ['reported_at' => 'datetime', 'top_processes' => 'array'];

    public function asset(): BelongsTo { return $this->belongsTo(Asset::class); }
}
