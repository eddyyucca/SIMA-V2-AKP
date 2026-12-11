<?php

namespace App\Services;

use App\Models\AssetAgentEvent;
use App\Models\AssetMetricHourly;
use App\Models\AssetMetricLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Meringkas titik riwayat (asset_metric_logs) menjadi baris per jam (asset_metric_hourly), lalu memangkas data lama:
 * titik mentah sesudah agent.metric_raw_days, ringkasan sesudah agent.metric_hourly_days. Idempoten: jam yang sama
 * dihitung ulang dari titik mentah yang masih ada, dan ringkasan jam yang titiknya sudah dipangkas tidak disentuh.
 */
class AgentMetricRollup
{
    /** @return array{hours: int, pruned_raw: int, pruned_hourly: int, pruned_events: int} */
    public function run(?Carbon $now = null): array
    {
        $now ??= now();
        // Jam yang sedang berjalan ikut dihitung (nilainya diperbarui pada putaran berikutnya).
        $from = $now->copy()->subHours(3)->startOfHour();

        $driver = DB::connection()->getDriverName();
        $hourExpr = $driver === 'pgsql' ? "date_trunc('hour', reported_at)" : "strftime('%Y-%m-%d %H:00:00', reported_at)";

        $rows = AssetMetricLog::query()->where('reported_at', '>=', $from)
            ->selectRaw("asset_id, {$hourExpr} as hr, count(*) as n, round(avg(cpu_avg)) as cpu_avg, max(cpu_max) as cpu_max, round(avg(ram_avg)) as ram_avg, max(ram_max) as ram_max, max(disk_used_percent) as disk")
            ->groupByRaw("asset_id, {$hourExpr}")->get();

        foreach ($rows as $r) {
            AssetMetricHourly::updateOrCreate(['asset_id' => $r->asset_id, 'hour' => Carbon::parse($r->hr)], [
                'samples' => (int) $r->n,
                'cpu_avg' => $r->cpu_avg === null ? null : (int) $r->cpu_avg, 'cpu_max' => $r->cpu_max,
                'ram_avg' => $r->ram_avg === null ? null : (int) $r->ram_avg, 'ram_max' => $r->ram_max,
                'disk_used_percent' => $r->disk,
            ]);
        }

        $prunedRaw = AssetMetricLog::where('reported_at', '<', $now->copy()->subDays((int) config('agent.metric_raw_days', 14)))->delete();
        $prunedHourly = AssetMetricHourly::where('hour', '<', $now->copy()->subDays((int) config('agent.metric_hourly_days', 365)))->delete();
        // Jeda laporan jumlahnya besar dan hanya berguna untuk penelusuran terkini; peristiwa lain disimpan.
        $prunedEvents = AssetAgentEvent::where('type', 'heartbeat_gap')->where('occurred_at', '<', $now->copy()->subDays(180))->delete();

        return ['hours' => $rows->count(), 'pruned_raw' => $prunedRaw, 'pruned_hourly' => $prunedHourly, 'pruned_events' => $prunedEvents];
    }
}
