<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetAgentEvent;
use App\Models\AssetAnomalyLog;
use App\Models\AssetHeartbeat;
use App\Models\AssetMetricLog;

/**
 * SIMA Asset Agent v11: mencatat RIWAYAT dari tiap heartbeat (titik CPU/RAM/disk) dan peristiwa siklus agent
 * (terpasang, diperbarui, jeda laporan). Laporan terkini tetap satu baris per aset di asset_heartbeats.
 * Dipanggil SEBELUM baris terkini ditimpa (butuh nilai sebelumnya) dan tidak boleh menggagalkan heartbeat.
 */
class AgentMetricRecorder
{
    /**
     * @param array<string, mixed> $data     isi heartbeat yang sudah divalidasi
     * @param array<string, mixed>|null $metrics rata-rata/maksimum selama jendela sampling agent (v11+), bila ada
     */
    public function record(Asset $asset, array $data, ?AssetHeartbeat $previous, ?array $metrics): void
    {
        $this->recordEvents($asset, $data, $previous);
        $this->recordMetric($asset, $data, $previous, $metrics);
        $this->resolveUninstall($asset);
    }

    private function recordMetric(Asset $asset, array $data, ?AssetHeartbeat $previous, ?array $metrics): void
    {
        $cpuAvg = $metrics['cpu_avg'] ?? $data['cpu_load_percent'] ?? null;
        $cpuMax = $metrics['cpu_max'] ?? $cpuAvg;

        $ramAvg = $metrics['ram_avg'] ?? null;
        if ($ramAvg === null) {
            $total = $data['ram_total_bytes'] ?? $previous?->ram_total_bytes;
            if ($total && isset($data['ram_free_bytes'])) {
                $ramAvg = (int) round(($total - $data['ram_free_bytes']) / $total * 100);
            }
        }
        $ramMax = $metrics['ram_max'] ?? $ramAvg;

        // Laporan inventaris (hanya software/update) tidak membawa beban: bukan titik riwayat.
        if ($cpuAvg === null && $ramAvg === null) {
            return;
        }

        $top = $metrics['top_processes'] ?? null;
        if (! config('agent.store_top_processes') || empty($top)) {
            $top = null;
        }

        AssetMetricLog::create([
            'asset_id' => $asset->id,
            'reported_at' => now(),
            'samples' => (int) ($metrics['samples'] ?? 1),
            'cpu_avg' => $cpuAvg,
            'cpu_max' => $cpuMax,
            'ram_avg' => $ramAvg,
            'ram_max' => $ramMax,
            'disk_used_percent' => $this->diskUsedPercent($data, $previous),
            'agent_version' => $data['agent_version'] ?? $previous?->agent_version,
            'top_processes' => $top,
        ]);
    }

    private function diskUsedPercent(array $data, ?AssetHeartbeat $previous): ?int
    {
        $worst = null;
        foreach (($data['disks'] ?? []) as $d) {
            if (empty($d['total']) || ! isset($d['free'])) {
                continue;
            }
            $p = (int) round(($d['total'] - $d['free']) / $d['total'] * 100);
            $worst = $worst === null ? $p : max($worst, $p);
        }
        if ($worst === null) {
            $total = $data['disk_total_bytes'] ?? $previous?->disk_total_bytes;
            if ($total && isset($data['disk_free_bytes'])) {
                $worst = (int) round(($total - $data['disk_free_bytes']) / $total * 100);
            }
        }

        return $worst === null ? null : max(0, min(100, $worst));
    }

    private function recordEvents(Asset $asset, array $data, ?AssetHeartbeat $previous): void
    {
        if ($previous === null) {
            $this->event($asset, 'installed', ['agent_version' => $data['agent_version'] ?? null, 'hostname' => $data['hostname'] ?? null]);

            return;
        }

        $new = $data['agent_version'] ?? null;
        if ($new !== null && $previous->agent_version !== null && $new > $previous->agent_version) {
            $this->event($asset, 'updated', ['from' => $previous->agent_version, 'to' => $new]);
        }

        // Jeda panjang TANPA restart: agent berhenti/terblokir sementara PC tetap menyala. Mati/tidur-lalu-boot (waktu boot
        // berbeda) sengaja tidak dicatat: itu pola harian yang wajar.
        $hours = (int) config('agent.gap_event_hours', 6);
        if ($previous->reported_at && $previous->reported_at->lt(now()->subHours($hours))
            && isset($data['last_boot_at'], $previous->last_boot_at)
            && $this->sameBoot((string) $data['last_boot_at'], $previous->last_boot_at)) {
            $this->event($asset, 'heartbeat_gap', [
                'minutes' => (int) $previous->reported_at->diffInMinutes(now(), true),
                'last_report' => $previous->reported_at->toIso8601String(),
            ]);
        }
    }

    /** Waktu boot dari agent disimpan sebagai jam dinding laptop; bandingkan dengan cara yang sama (abaikan offset zona). */
    private function sameBoot(string $new, \DateTimeInterface $stored): bool
    {
        $a = \Illuminate\Support\Carbon::parse(\Illuminate\Support\Carbon::parse($new)->format('Y-m-d H:i:s'), 'UTC');
        $b = \Illuminate\Support\Carbon::parse($stored->format('Y-m-d H:i:s'), 'UTC');

        return abs($a->getTimestamp() - $b->getTimestamp()) < 120;
    }

    public function event(Asset $asset, string $type, array $details = [], string $source = 'server', $at = null): AssetAgentEvent
    {
        return AssetAgentEvent::create([
            'asset_id' => $asset->id, 'type' => $type, 'source' => $source,
            'occurred_at' => $at ?? now(), 'details' => $details ?: null, 'created_at' => now(),
        ]);
    }

    /** Agent melapor lagi: uninstall sebelumnya sudah tidak berlaku (dipasang ulang). */
    private function resolveUninstall(Asset $asset): void
    {
        AssetAnomalyLog::where('asset_id', $asset->id)->where('code', 'agent_uninstalled')->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);
    }
}
