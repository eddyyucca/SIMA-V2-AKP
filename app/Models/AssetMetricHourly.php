<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ringkasan CPU/RAM per jam (tersimpan 1 tahun) dari asset_metric_logs. */
class AssetMetricHourly extends Model
{
    protected $table = 'asset_metric_hourly';

    public $timestamps = false;

    protected $fillable = ['asset_id', 'hour', 'samples', 'cpu_avg', 'cpu_max', 'ram_avg', 'ram_max', 'disk_used_percent'];

    protected $casts = ['hour' => 'datetime'];
}
