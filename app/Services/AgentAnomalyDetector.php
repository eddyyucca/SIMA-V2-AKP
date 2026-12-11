<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetAnomalyLog;
use App\Models\AssetMetricHourly;
use App\Models\AssetMetricLog;
use Illuminate\Support\Collection;

/**
 * Log anomali SIMA Asset Agent: mengubah kondisi sesaat menjadi RIWAYAT (mulai, terakhir terlihat, selesai).
 * Sumber: (1) beban CPU/RAM berkelanjutan dan tidak wajar dari asset_metric_logs, (2) aturan peringatan yang
 * relevan untuk keamanan/identitas (AgentAlertRules), (3) agent yang diam lama. Anomali "agent_uninstalled"
 * dibuka oleh AgentUninstallReporter dan ditutup saat agent melapor lagi, jadi tidak dikelola di sini.
 * Anomali hanyalah SINYAL untuk ditinjau, bukan bukti pelanggaran.
 */
class AgentAnomalyDetector
{
    /** Kode aturan peringatan yang dicatat sebagai anomali => kode anomali di log. */
    public const FROM_ALERTS = [
        'serial_mismatch' => 'serial_mismatch',
        'defender_off' => 'defender_off',
        'bitlocker_off' => 'bitlocker_off',
        'disk_full' => 'disk_full',
        'disk_unhealthy' => 'disk_unhealthy',
        'builtin_admin_enabled' => 'builtin_admin_enabled',
        'local_admin_users' => 'local_admin_users',
        'offline_long' => 'agent_silent',
    ];

    public const METRIC_CODES = ['cpu_high_sustained', 'ram_high_sustained', 'cpu_unusual'];

    /** Dikelola detektor ini (sisanya, mis. agent_uninstalled, tidak ditutup otomatis). */
    private function managed(): array
    {
        return [...array_values(self::FROM_ALERTS), ...self::METRIC_CODES];
    }

    /** @return array{opened: int, resolved: int} */
    public function run(): array
    {
        $cfg = config('agent.anomaly');
        $rules = app(AgentAlertRules::class);
        $window = now()->subMinutes($cfg['window_minutes']);

        $recent = AssetMetricLog::where('reported_at', '>=', $window)->orderBy('reported_at')->get(['asset_id', 'reported_at', 'cpu_avg', 'ram_avg'])->groupBy('asset_id');
        $baseline = AssetMetricHourly::where('hour', '>=', now()->subDays(7))->where('hour', '<', now()->subHours(2))
            ->selectRaw('asset_id, avg(cpu_avg) as cpu, count(*) as n')->groupBy('asset_id')->get()->keyBy('asset_id');
        $open = AssetAnomalyLog::open()->whereIn('code', $this->managed())->get()->groupBy('asset_id');

        $opened = $resolved = 0;

        Asset::query()->whereHas('agentHeartbeat')->with('agentHeartbeat')->chunkById(200, function ($assets) use ($rules, $recent, $baseline, $open, $cfg, &$opened, &$resolved) {
            foreach ($assets as $asset) {
                $hb = $asset->agentHeartbeat;
                $active = [];   // code => [severity, details]

                foreach ($rules->evaluate($asset, $hb) as $alert) {
                    if (isset(self::FROM_ALERTS[$alert['code']])) {
                        $active[self::FROM_ALERTS[$alert['code']]] = [$alert['severity'], $alert['params']];
                    }
                }

                $current = ($open[$asset->id] ?? collect())->keyBy('code');
                $active += $this->metricAnomalies($recent[$asset->id] ?? collect(), $baseline[$asset->id] ?? null, $current, $cfg);

                [$o, $r] = $this->sync($asset, $current, $active);
                $opened += $o;
                $resolved += $r;
            }
        });

        return ['opened' => $opened, 'resolved' => $resolved];
    }

    /** @return array<string, array{0: string, 1: array}> */
    private function metricAnomalies(Collection $points, $baseline, Collection $current, array $cfg): array
    {
        $out = [];
        if ($points->isEmpty()) {
            return $out;   // tidak ada data segar: anomali beban dianggap selesai
        }
        $cpu = $points->pluck('cpu_avg')->filter(fn ($v) => $v !== null)->values();
        $ram = $points->pluck('ram_avg')->filter(fn ($v) => $v !== null)->values();
        $enough = fn (Collection $c) => $c->count() >= $cfg['min_samples'];

        // Histeresis: sekali terbuka, baru ditutup bila titik terbaru sudah turun di bawah ambang "selesai".
        if ($cpu->isNotEmpty()) {
            $sustained = $enough($cpu) && $cpu->min() >= $cfg['cpu_high'];
            $stay = $current->has('cpu_high_sustained') && $cpu->last() >= $cfg['cpu_clear'];
            if ($sustained || $stay) {
                $out['cpu_high_sustained'] = ['warning', ['avg' => (int) round($cpu->avg()), 'max' => (int) $cpu->max(), 'minutes' => $cfg['window_minutes']]];
            }
        }
        if ($ram->isNotEmpty()) {
            $sustained = $enough($ram) && $ram->min() >= $cfg['ram_high'];
            $stay = $current->has('ram_high_sustained') && $ram->last() >= $cfg['ram_clear'];
            if ($sustained || $stay) {
                $out['ram_high_sustained'] = ['warning', ['avg' => (int) round($ram->avg()), 'max' => (int) $ram->max(), 'minutes' => $cfg['window_minutes']]];
            }
        }

        // Tidak wajar dibanding kebiasaan perangkat itu sendiri (butuh riwayat cukup; yang sudah "tinggi" tidak digandakan).
        if ($baseline && (int) $baseline->n >= 24 && $cpu->count() >= 3 && ! isset($out['cpu_high_sustained'])) {
            $base = (float) $baseline->cpu;
            $recentAvg = $cpu->slice(-3)->avg();
            $limit = max($cfg['unusual_floor'], $base * $cfg['unusual_factor']);
            $stay = $current->has('cpu_unusual') && $recentAvg >= max($cfg['unusual_floor'] - 10, $base * ($cfg['unusual_factor'] - 0.5));
            if ($recentAvg >= $limit || $stay) {
                $out['cpu_unusual'] = ['info', ['now' => (int) round($recentAvg), 'baseline' => (int) round($base)]];
            }
        }

        return $out;
    }

    /** @return array{0: int, 1: int} [dibuka, ditutup] */
    private function sync(Asset $asset, Collection $current, array $active): array
    {
        $opened = $resolved = 0;
        foreach ($active as $code => [$severity, $details]) {
            if ($log = $current->get($code)) {
                $log->update(['last_seen_at' => now(), 'severity' => $severity, 'details' => $details]);
            } else {
                AssetAnomalyLog::create(['asset_id' => $asset->id, 'code' => $code, 'severity' => $severity, 'detected_at' => now(), 'last_seen_at' => now(), 'details' => $details]);
                $opened++;
            }
        }
        foreach ($current as $code => $log) {
            if (! isset($active[$code])) {
                $log->update(['resolved_at' => now()]);
                $resolved++;
            }
        }

        return [$opened, $resolved];
    }
}
