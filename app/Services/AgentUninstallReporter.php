<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetAgentEvent;
use App\Models\AssetAnomalyLog;

/** Peristiwa dari agent sendiri (saat ini: di-uninstall) -> jejak peristiwa + anomali kritis + notifikasi ke Tim IT. */
class AgentUninstallReporter
{
    public function report(Asset $asset, array $details, ?\DateTimeInterface $at = null): AssetAgentEvent
    {
        $event = app(AgentMetricRecorder::class)->event($asset, 'uninstalled', $details, 'agent', $at);

        $open = AssetAnomalyLog::where('asset_id', $asset->id)->where('code', 'agent_uninstalled')->whereNull('resolved_at')->first();
        if ($open) {
            $open->update(['last_seen_at' => now(), 'details' => $details]);

            return $event;
        }

        $log = AssetAnomalyLog::create([
            'asset_id' => $asset->id, 'code' => 'agent_uninstalled', 'severity' => 'critical',
            'detected_at' => $at ?? now(), 'last_seen_at' => now(), 'details' => $details,
        ]);
        $asset->forceFill(['agent_status' => 'offline'])->save();

        if (in_array('agent_uninstalled', (array) config('agent.notify_anomalies', []), true)) {
            $this->notify($asset, $details);
            $log->update(['notified_at' => now()]);
        }

        return $event;
    }

    private function notify(Asset $asset, array $details): void
    {
        $by = trim((string) ($details['by'] ?? '')) ?: 'tidak diketahui';
        $host = trim((string) ($details['hostname'] ?? '')) ?: ($asset->agentHeartbeat?->hostname ?? '-');
        try {
            app(NotificationService::class)->notify(['Admin', 'Staff IT'], 'SIMA Agent di-uninstall',
                "{$asset->asset_tag} ({$host}) — agent dicopot oleh {$by}.", 'warning');
            TelegramNotifier::notifyText("⚠️ <b>SIMA Agent di-uninstall</b>\n\n<b>Aset:</b> " . e($asset->asset_tag) . "\n<b>Komputer:</b> " . e($host) . "\n<b>Oleh:</b> " . e($by));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
