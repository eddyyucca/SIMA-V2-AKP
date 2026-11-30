<?php

namespace App\Http\Controllers;

use App\Services\AgentAlertReport;
use App\Services\AgentRolloutReport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ekspor CSV dari halaman SIMA Agent (laptop belum terpasang agent, daftar peringatan). Izin: manage inventory. */
class AgentExportController extends Controller
{
    public function rollout(AgentRolloutReport $report): StreamedResponse
    {
        abort_unless(auth()->user()?->can('manage inventory'), 403);

        $data = $report->build(false);
        $stateText = ['token_only' => 'Token dibuat, belum melapor', 'missing' => 'Belum terpasang'];
        $rows = [['Tag aset', 'Nama', 'Model', 'Status aset', 'Lokasi', 'Pengguna', 'Departemen', 'Section', 'Kondisi agent']];
        foreach ($data['pending_all'] as $r) {
            $a = $r['asset'];
            $rows[] = array_map([AgentAlertReport::class, 'safe'], [
                (string) $a->asset_tag, AgentAlertReport::assetName($a), (string) ($a->model ?? ''), $r['status'], $r['location'],
                $r['user'], $r['department'], $r['section'], $stateText[$r['state']] ?? $r['state'],
            ]);
        }

        return $this->csv($rows, 'laptop-belum-terpasang-agent-' . now()->format('Ymd') . '.csv');
    }

    public function alerts(Request $request, AgentAlertReport $report): StreamedResponse
    {
        abort_unless(auth()->user()?->can('manage inventory'), 403);

        $severity = in_array($request->query('tingkat'), AgentAlertReport::SEVERITIES, true) ? $request->query('tingkat') : null;

        return $this->csv($report->csvRows($severity), 'peringatan-agent-' . ($severity ?? 'semua') . '-' . now()->format('Ymd') . '.csv');
    }

    /** Log anomali (tampil=open|all, tingkat=critical|warning|info). */
    public function anomalies(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->can('manage inventory'), 403);

        $q = \App\Models\AssetAnomalyLog::with('asset')->orderByDesc('detected_at');
        if ($request->query('tampil') !== 'all') {
            $q->open();
        }
        if (in_array($request->query('tingkat'), ['critical', 'warning', 'info'], true)) {
            $q->where('severity', $request->query('tingkat'));
        }

        $rows = [['Tag aset', 'Anomali', 'Kode', 'Tingkat', 'Mulai', 'Terakhir terlihat', 'Selesai']];
        foreach ($q->limit(5000)->get() as $r) {
            $rows[] = array_map([AgentAlertReport::class, 'safe'], [
                (string) ($r->asset?->asset_tag ?? ''), trans('agent.anomaly_' . $r->code, $r->details ?? []), $r->code, trans('agent.sev_' . $r->severity),
                $r->detected_at?->format('Y-m-d H:i') ?? '', $r->last_seen_at?->format('Y-m-d H:i') ?? '', $r->resolved_at?->format('Y-m-d H:i') ?? 'berlangsung',
            ]);
        }

        return $this->csv($rows, 'anomali-agent-' . now()->format('Ymd') . '.csv');
    }

    /** CSV UTF-8 dengan BOM supaya Excel membaca aksara non-Latin dengan benar. */
    private function csv(array $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) fputcsv($out, $row);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
