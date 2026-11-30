<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jejak siklus hidup agent di satu perangkat: terpasang, diperbarui, di-uninstall, jeda laporan. */
class AssetAgentEvent extends Model
{
    public const TYPES = ['installed', 'updated', 'uninstalled', 'heartbeat_gap'];
    /** Jenis yang boleh dilaporkan oleh agent sendiri (sisanya dicatat server dari heartbeat). */
    public const AGENT_REPORTABLE = ['uninstalled'];

    public $timestamps = false;

    protected $fillable = ['asset_id', 'type', 'source', 'occurred_at', 'details', 'created_at'];

    protected $casts = ['occurred_at' => 'datetime', 'created_at' => 'datetime', 'details' => 'array'];

    public function asset(): BelongsTo { return $this->belongsTo(Asset::class); }
}
