<?php

namespace Tests\Agent;

use App\Filament\Clusters\Agent\Pages\AgentAnomalies;
use App\Filament\Resources\AgentMonitor\AgentMonitorResource;
use App\Filament\Resources\AgentMonitor\Pages\ViewAgentDevice;
use App\Models\Asset;
use App\Models\AssetAgentEvent;
use App\Models\AssetAgentToken;
use App\Models\AssetAnomalyLog;
use App\Models\AssetHeartbeat;
use App\Models\AssetMetricHourly;
use App\Models\AssetMetricLog;
use App\Models\User;
use App\Services\AgentAnomalyDetector;
use App\Services\AgentMetricRollup;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\AgentTestCase;

/** Agent v11: riwayat CPU/RAM, jejak siklus agent (terpasang/diperbarui/uninstall/jeda), dan log anomali. */
class AgentLogsTest extends AgentTestCase
{
    private Asset $asset;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->asset = $this->makeAsset();
        [, $this->token] = AssetAgentToken::issueFor($this->asset, null);
    }

    private function beat(array $extra = []): void
    {
        $this->withToken($this->token)->postJson('/api/agent/v1/heartbeat', $extra + [
            'hostname' => 'PC-LOG', 'agent_version' => 11, 'cpu_load_percent' => 20, 'ram_total_bytes' => 8_000_000_000, 'ram_free_bytes' => 4_000_000_000,
            'last_boot_at' => '2026-12-01T07:00:00+07:00', 'defender_enabled' => true,
        ])->assertOk();
    }

    private function point(int $minutesAgo, int $cpu, int $ram = 40, ?Asset $asset = null): AssetMetricLog
    {
        return AssetMetricLog::create(['asset_id' => ($asset ?? $this->asset)->id, 'reported_at' => now()->subMinutes($minutesAgo), 'cpu_avg' => $cpu, 'cpu_max' => $cpu, 'ram_avg' => $ram, 'ram_max' => $ram]);
    }

    public function test_every_heartbeat_adds_a_history_point_while_the_current_row_stays_single(): void
    {
        $this->beat();
        $this->beat(['cpu_load_percent' => 55, 'ram_free_bytes' => 2_000_000_000]);

        $this->assertSame(1, AssetHeartbeat::where('asset_id', $this->asset->id)->count());
        $logs = AssetMetricLog::where('asset_id', $this->asset->id)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([20, 55], $logs->pluck('cpu_avg')->all());
        $this->assertSame([50, 75], $logs->pluck('ram_avg')->all());
    }

    public function test_v11_metrics_window_overrides_the_single_sample_and_is_not_stored_on_the_current_row(): void
    {
        $this->beat(['metrics' => ['samples' => 5, 'cpu_avg' => 42, 'cpu_max' => 97, 'ram_avg' => 61, 'ram_max' => 64,
            'top_processes' => [['name' => 'chrome', 'cpu' => 60, 'ram_mb' => 900]]]]);

        $log = AssetMetricLog::where('asset_id', $this->asset->id)->firstOrFail();
        $this->assertSame([5, 42, 97, 61, 64], [$log->samples, $log->cpu_avg, $log->cpu_max, $log->ram_avg, $log->ram_max]);
        $this->assertSame('chrome', $log->top_processes[0]['name']);
        $this->assertSame(11, $log->agent_version);

        config(['agent.store_top_processes' => false]);
        $this->beat(['metrics' => ['cpu_avg' => 10, 'top_processes' => [['name' => 'game', 'cpu' => 90]]]]);
        $this->assertNull(AssetMetricLog::where('asset_id', $this->asset->id)->orderByDesc('id')->first()->top_processes);
    }

    public function test_inventory_only_reports_and_bad_metrics_do_not_make_history_points(): void
    {
        $this->withToken($this->token)->postJson('/api/agent/v1/heartbeat', ['software' => [['name' => 'Chrome']], 'agent_version' => 11])->assertOk();
        $this->assertSame(0, AssetMetricLog::count());

        // konvensi API agent: error validasi = HTTP 200 + status "error" (bukan 422)
        $this->withToken($this->token)->postJson('/api/agent/v1/heartbeat', ['metrics' => ['cpu_avg' => 150]])->assertOk()->assertJsonPath('status', 'error');
        $this->assertSame(0, AssetMetricLog::count());
    }

    public function test_events_track_install_update_and_a_long_gap_without_reboot(): void
    {
        $this->beat(['agent_version' => 10]);
        $this->assertSame(['installed'], AssetAgentEvent::pluck('type')->all());

        $this->beat(['agent_version' => 11]);
        $this->assertTrue(AssetAgentEvent::where('type', 'updated')->exists());
        $this->assertSame(['from' => 10, 'to' => 11], AssetAgentEvent::where('type', 'updated')->first()->details);

        // jeda 9 jam, waktu boot sama -> dicatat; jeda dengan boot berbeda (laptop dimatikan semalam) -> tidak
        AssetHeartbeat::where('asset_id', $this->asset->id)->update(['reported_at' => now()->subHours(9)]);
        $this->beat();
        $this->assertSame(1, AssetAgentEvent::where('type', 'heartbeat_gap')->count());

        AssetHeartbeat::where('asset_id', $this->asset->id)->update(['reported_at' => now()->subHours(12)]);
        $this->beat(['last_boot_at' => '2026-12-02T07:00:00+07:00']);
        $this->assertSame(1, AssetAgentEvent::where('type', 'heartbeat_gap')->count());
    }

    public function test_uninstall_event_is_logged_flags_a_critical_anomaly_and_closes_when_the_agent_reports_again(): void
    {
        $this->beat();
        $this->asset->update(['agent_status' => 'online']);

        $this->withToken($this->token)->postJson('/api/agent/v1/events', ['type' => 'uninstalled', 'by' => 'DESKTOP\\budi', 'hostname' => 'PC-LOG'])->assertOk();

        $event = AssetAgentEvent::where('type', 'uninstalled')->firstOrFail();
        $this->assertSame('agent', $event->source);
        $this->assertSame('DESKTOP\\budi', $event->details['by']);
        $this->assertSame('offline', $this->asset->fresh()->agent_status);
        $anomaly = AssetAnomalyLog::open()->where('code', 'agent_uninstalled')->firstOrFail();
        $this->assertSame('critical', $anomaly->severity);
        $this->assertNotNull($anomaly->notified_at);

        // laporan ganda tidak menggandakan anomali
        $this->withToken($this->token)->postJson('/api/agent/v1/events', ['type' => 'uninstalled'])->assertOk();
        $this->assertSame(1, AssetAnomalyLog::where('code', 'agent_uninstalled')->count());

        // dipasang ulang / lapor lagi -> anomali selesai
        $this->beat();
        $this->assertNotNull(AssetAnomalyLog::where('code', 'agent_uninstalled')->first()->resolved_at);
    }

    public function test_event_endpoint_accepts_only_agent_reportable_types_and_needs_a_token(): void
    {
        $this->withToken($this->token)->postJson('/api/agent/v1/events', ['type' => 'installed'])->assertOk()->assertJsonPath('status', 'error');
        $this->withToken($this->token)->postJson('/api/agent/v1/events', [])->assertOk()->assertJsonPath('status', 'error');
        $this->withHeader('Authorization', '')->postJson('/api/agent/v1/events', ['type' => 'uninstalled'])->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer ' . $this->token);
        $this->assertSame(0, AssetAgentEvent::count());

        // jam dari laptop yang jauh meleset tidak dipercaya
        $this->withToken($this->token)->postJson('/api/agent/v1/events', ['type' => 'uninstalled', 'occurred_at' => now()->subYears(3)->toIso8601String()])->assertOk();
        $this->assertTrue(AssetAgentEvent::first()->occurred_at->gt(now()->subMinute()));
    }

    public function test_rollup_summarises_per_hour_and_prunes_old_points(): void
    {
        $hour = now()->subHour()->startOfHour();
        foreach ([[10, 30], [20, 50], [30, 90]] as $i => [$m, $cpu]) {
            AssetMetricLog::create(['asset_id' => $this->asset->id, 'reported_at' => $hour->copy()->addMinutes($m), 'cpu_avg' => $cpu, 'cpu_max' => $cpu + 5, 'ram_avg' => 50, 'ram_max' => 60]);
        }
        AssetMetricLog::create(['asset_id' => $this->asset->id, 'reported_at' => now()->subDays(20), 'cpu_avg' => 5, 'cpu_max' => 5]);
        AssetMetricHourly::create(['asset_id' => $this->asset->id, 'hour' => now()->subDays(400)->startOfHour(), 'samples' => 1, 'cpu_avg' => 1]);

        $r = app(AgentMetricRollup::class)->run();

        $h = AssetMetricHourly::where('asset_id', $this->asset->id)->where('hour', $hour)->firstOrFail();
        $this->assertSame([3, 57, 95, 50, 60], [$h->samples, $h->cpu_avg, $h->cpu_max, $h->ram_avg, $h->ram_max]);
        $this->assertSame(1, $r['pruned_raw']);
        $this->assertSame(1, $r['pruned_hourly']);
        $this->assertSame(3, AssetMetricLog::count());

        // idempoten
        app(AgentMetricRollup::class)->run();
        $this->assertSame(1, AssetMetricHourly::where('asset_id', $this->asset->id)->where('hour', $hour)->count());
    }

    public function test_sustained_high_cpu_opens_an_anomaly_and_closes_with_hysteresis(): void
    {
        $this->beat();
        AssetMetricLog::query()->delete();   // titik dari heartbeat di atas bukan bagian skenario
        foreach ([30, 25, 20, 15, 10, 5] as $m) {
            $this->point($m, 96);
        }
        app(AgentAnomalyDetector::class)->run();
        $a = AssetAnomalyLog::open()->where('code', 'cpu_high_sustained')->firstOrFail();
        $this->assertSame('warning', $a->severity);

        // belum turun di bawah ambang selesai (80) -> tetap terbuka, tidak digandakan
        $this->point(1, 85);
        app(AgentAnomalyDetector::class)->run();
        $this->assertSame(1, AssetAnomalyLog::where('code', 'cpu_high_sustained')->count());
        $this->assertNull($a->fresh()->resolved_at);

        AssetMetricLog::where('asset_id', $this->asset->id)->delete();
        foreach ([30, 20, 10, 5, 1] as $m) {
            $this->point($m, 20);
        }
        app(AgentAnomalyDetector::class)->run();
        $this->assertNotNull($a->fresh()->resolved_at);
    }

    public function test_short_spikes_and_missing_data_do_not_raise_load_anomalies(): void
    {
        $this->beat();
        AssetMetricLog::query()->delete();
        foreach ([30, 25, 20, 15, 10] as $m) {
            $this->point($m, 30);
        }
        $this->point(5, 99);   // satu lonjakan
        app(AgentAnomalyDetector::class)->run();
        $this->assertSame(0, AssetAnomalyLog::where('code', 'cpu_high_sustained')->count());
    }

    public function test_security_state_is_logged_with_start_and_end(): void
    {
        $this->beat(['defender_enabled' => false]);
        app(AgentAnomalyDetector::class)->run();
        $a = AssetAnomalyLog::open()->where('code', 'defender_off')->firstOrFail();
        $this->assertSame('critical', $a->severity);

        $this->beat(['defender_enabled' => true]);
        app(AgentAnomalyDetector::class)->run();
        $this->assertNotNull($a->fresh()->resolved_at);
        $this->assertSame(1, AssetAnomalyLog::where('code', 'defender_off')->count());
    }

    public function test_device_log_tab_and_fleet_anomaly_page_and_csv(): void
    {
        app()->setLocale('id');
        $this->actingAs(User::where('email', 'admin@inventaris.test')->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->beat(['metrics' => ['cpu_avg' => 97, 'cpu_max' => 99, 'ram_avg' => 50, 'top_processes' => [['name' => 'miner.exe', 'cpu' => 95, 'ram_mb' => 300]]]]);
        $this->point(10, 50);
        $this->withToken($this->token)->postJson('/api/agent/v1/events', ['type' => 'uninstalled', 'by' => 'budi'])->assertOk();

        $this->get(AgentMonitorResource::getUrl('view', ['record' => $this->asset]))->assertOk()
            ->assertSee('Log &amp; Anomali', false)->assertSee('miner.exe')->assertSee('Agent di-uninstall')->assertSee('Terpasang');
        Livewire::test(ViewAgentDevice::class, ['record' => $this->asset->id])->call('setRange', '7d')->assertSet('range', '7d')->assertSuccessful();

        $this->get(AgentAnomalies::getUrl())->assertOk()->assertSee($this->asset->asset_tag)->assertSee('Agent di-uninstall');
        $csv = $this->get(route('agent.export.anomalies'))->assertOk()->streamedContent();
        $this->assertStringContainsString($this->asset->asset_tag, $csv);
        $this->assertStringContainsString('agent_uninstalled', $csv);

        $this->withHeader('Authorization', '');
        $this->actingAs(User::where('email', 'user@inventaris.test')->firstOrFail());
        $this->get(route('agent.export.anomalies'))->assertForbidden();
        // ditolak: 403, atau dilempar ke halaman masuk (keduanya tidak menampilkan halaman)
        $r = $this->get(AgentAnomalies::getUrl());
        $this->assertContains($r->status(), [302, 403]);
        $this->assertStringNotContainsString($this->asset->asset_tag, (string) $r->getContent());
    }

    public function test_agent_script_v11_is_consistent_with_the_server(): void
    {
        $agent = file_get_contents(base_path('agent-client/agent.ps1'));
        $update = file_get_contents(base_path('agent-client/agent-update.ps1'));
        $uninstall = file_get_contents(base_path('agent-client/uninstall.ps1'));

        $this->assertMatchesRegularExpression('/^\$AgentVersion = 11\b/m', $update);
        // agent memasang uninstall.ps1 dari salinannya sendiri: isinya harus sama dengan berkas di repo
        $this->assertTrue((bool) preg_match("/\\\$content = @'\\R(.*?)\\R'@/s", $agent, $m), 'here-string uninstall tidak ditemukan');
        $this->assertSame(trim(str_replace("\r\n", "\n", $uninstall)), trim(str_replace("\r\n", "\n", $m[1])));
        $this->assertStringContainsString('/api/agent/v1/events', $uninstall);
        $this->assertStringContainsString('metrics', $agent);
    }
}
