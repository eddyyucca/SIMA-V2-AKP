<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetMetricHourly;
use App\Models\AssetMetricLog;

/** Deret waktu CPU/RAM satu perangkat untuk grafik: 24 jam dari titik mentah, 7/30 hari dari ringkasan per jam. */
class AgentMetricSeries
{
    public const RANGES = ['24h' => 24, '7d' => 168, '30d' => 720];

    /**
     * @return array{range: string, step: int, from: int, to: int, points: list<array{t: int, cpu: ?int, cpu_max: ?int, ram: ?int, ram_max: ?int}>}
     */
    public function for(Asset $asset, string $range = '24h'): array
    {
        $range = array_key_exists($range, self::RANGES) ? $range : '24h';
        $to = now();
        $from = $to->copy()->subHours(self::RANGES[$range]);

        if ($range === '24h') {
            $points = AssetMetricLog::where('asset_id', $asset->id)->where('reported_at', '>=', $from)->orderBy('reported_at')
                ->get(['reported_at', 'cpu_avg', 'cpu_max', 'ram_avg', 'ram_max'])
                ->map(fn ($r) => ['t' => $r->reported_at->getTimestamp(), 'cpu' => $r->cpu_avg, 'cpu_max' => $r->cpu_max, 'ram' => $r->ram_avg, 'ram_max' => $r->ram_max]);
            $step = 300;
        } else {
            $points = AssetMetricHourly::where('asset_id', $asset->id)->where('hour', '>=', $from)->orderBy('hour')
                ->get(['hour', 'cpu_avg', 'cpu_max', 'ram_avg', 'ram_max'])
                ->map(fn ($r) => ['t' => $r->hour->getTimestamp(), 'cpu' => $r->cpu_avg, 'cpu_max' => $r->cpu_max, 'ram' => $r->ram_avg, 'ram_max' => $r->ram_max]);
            $step = 3600;
        }

        return ['range' => $range, 'step' => $step, 'from' => $from->getTimestamp(), 'to' => $to->getTimestamp(), 'points' => $points->values()->all()];
    }

    /**
     * Path SVG (garis putus di celah data > 3 langkah) untuk satu kunci pada kanvas w×h dengan sumbu 0–100%.
     *
     * @param array{from: int, to: int, step: int, points: list<array<string, mixed>>} $series
     */
    public static function path(array $series, string $key, int $w, int $h): string
    {
        $span = max(1, $series['to'] - $series['from']);
        $d = '';
        $prev = null;
        foreach ($series['points'] as $p) {
            if ($p[$key] === null) {
                $prev = null;
                continue;
            }
            $x = round(($p['t'] - $series['from']) / $span * $w, 1);
            $y = round($h - ($p[$key] / 100) * $h, 1);
            $d .= ($prev !== null && $p['t'] - $prev <= $series['step'] * 3 ? 'L' : 'M') . "{$x} {$y} ";
            $prev = $p['t'];
        }

        return trim($d);
    }
}
