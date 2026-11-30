@php
    $dash = '—';
    $W = 760; $H = 150;
    $labels = ['24h' => trans('agent.range_24h'), '7d' => trans('agent.range_7d'), '30d' => trans('agent.range_30d')];
    $sevTone = ['critical' => 'bad', 'warning' => 'warn', 'info' => 'info'];
    $evTone = ['installed' => 'ok', 'updated' => 'info', 'uninstalled' => 'bad', 'heartbeat_gap' => 'warn'];
    $dur = function ($from, $to) {
        $m = (int) $from->diffInMinutes($to ?? now(), true);
        return $m < 60 ? $m.' mnt' : ($m < 1440 ? intdiv($m, 60).' jam '.($m % 60).' mnt' : intdiv($m, 1440).' hari '.intdiv($m % 1440, 60).' jam');
    };
    $evDetail = function ($e) {
        $d = $e->details ?? [];
        return match ($e->type) {
            'installed' => trans('agent.event_installed_detail', ['version' => $d['agent_version'] ?? '?', 'host' => $d['hostname'] ?? '-']),
            'updated' => trans('agent.event_updated_detail', ['from' => $d['from'] ?? '?', 'to' => $d['to'] ?? '?']),
            'uninstalled' => trans('agent.event_uninstalled_detail', ['by' => $d['by'] ?? '-', 'host' => $d['hostname'] ?? '-']),
            'heartbeat_gap' => trans('agent.event_gap_detail', ['minutes' => $d['minutes'] ?? '?']),
            default => '',
        };
    };
@endphp

<div class="am-card">
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:8px">
        <h4 style="margin:0;flex:1">{{ trans('agent.log_chart_title') }}</h4>
        @foreach ($labels as $key => $label)
            <button type="button" wire:click="setRange('{{ $key }}')" class="am-pill {{ $series['range'] === $key ? 'info' : '' }}" style="cursor:pointer;border:0">{{ $label }}</button>
        @endforeach
    </div>
    @if (count($series['points']) < 2)
        <p class="am-muted" style="margin:0">{{ trans('agent.log_chart_empty') }}</p>
    @else
        @foreach (['cpu' => ['agent.kpi_cpu', '#2563eb'], 'ram' => ['agent.kpi_ram', '#16a34a']] as $key => [$lbl, $color])
            <div style="margin:10px 0 2px;font-size:12px" class="am-muted">{{ trans($lbl) }} (%)</div>
            <svg viewBox="0 0 {{ $W }} {{ $H }}" style="width:100%;height:auto;max-height:170px;background:rgba(127,127,127,.06);border-radius:6px" role="img" aria-label="{{ trans($lbl) }}">
                @foreach ([25, 50, 75] as $g)
                    <line x1="0" x2="{{ $W }}" y1="{{ $H - $g / 100 * $H }}" y2="{{ $H - $g / 100 * $H }}" stroke="currentColor" stroke-opacity=".12" stroke-dasharray="3 4" />
                @endforeach
                <path d="{{ \App\Services\AgentMetricSeries::path($series, $key.'_max', $W, $H) }}" fill="none" stroke="{{ $color }}" stroke-opacity=".28" stroke-width="1" />
                <path d="{{ \App\Services\AgentMetricSeries::path($series, $key, $W, $H) }}" fill="none" stroke="{{ $color }}" stroke-width="1.8" stroke-linejoin="round" />
            </svg>
        @endforeach
        <p class="am-muted" style="margin:8px 0 0">{{ trans('agent.log_chart_note', ['from' => \Illuminate\Support\Carbon::createFromTimestamp($series['from'])->format('d/m H:i'), 'to' => \Illuminate\Support\Carbon::createFromTimestamp($series['to'])->format('d/m H:i')]) }}</p>
    @endif
</div>

@if ($spikes->isNotEmpty())
    <div class="am-card"><h4>{{ trans('agent.log_spikes_title') }}</h4>
        <table class="am-table"><thead><tr><th>{{ trans('agent.when') }}</th><th>CPU</th><th>RAM</th><th>{{ trans('agent.log_top_processes') }}</th></tr></thead><tbody>
            @foreach ($spikes as $s)
                <tr><td style="white-space:nowrap">{{ $s->reported_at->format('d/m/Y H:i') }}</td><td>{{ $s->cpu_max ?? $dash }}%</td><td>{{ $s->ram_max ?? $dash }}%</td>
                    <td>@foreach ($s->top_processes as $p){{ $p['name'] }} @if(isset($p['cpu']))<span class="am-muted">({{ $p['cpu'] }}%@if(isset($p['ram_mb'])) · {{ $p['ram_mb'] }} MB @endif)</span>@endif @if(! $loop->last)· @endif @endforeach</td></tr>
            @endforeach</tbody></table>
        <p class="am-muted" style="margin:8px 0 0">{{ trans('agent.log_spikes_note') }}</p></div>
@endif

<div class="am-card"><h4>{{ trans('agent.log_anomaly_title') }} @if($anomaliesOpen)<span class="am-pill bad">{{ $anomaliesOpen }} {{ trans('agent.log_ongoing') }}</span>@endif</h4>
    @if ($anomalies->isEmpty())
        <p class="am-muted" style="margin:0">{{ trans('agent.log_anomaly_empty') }}</p>
    @else
        <div class="am-scroll" style="max-height:420px"><table class="am-table"><thead><tr><th>{{ trans('agent.log_started') }}</th><th>{{ trans('agent.log_anomaly') }}</th><th>{{ trans('agent.log_level') }}</th><th>{{ trans('agent.log_duration') }}</th><th>{{ trans('agent.log_status') }}</th></tr></thead><tbody>
            @foreach ($anomalies as $an)
                <tr><td style="white-space:nowrap">{{ $an->detected_at->format('d/m/Y H:i') }}</td>
                    <td>{{ trans('agent.anomaly_'.$an->code, $an->details ?? []) }}</td>
                    <td><span class="am-pill {{ $sevTone[$an->severity] ?? '' }}">{{ trans('agent.sev_'.$an->severity) }}</span></td>
                    <td>{{ $dur($an->detected_at, $an->resolved_at) }}</td>
                    <td>@if($an->resolved_at)<span class="am-pill ok">{{ trans('agent.log_resolved') }} {{ $an->resolved_at->format('d/m H:i') }}</span>@else<span class="am-pill bad">{{ trans('agent.log_ongoing') }}</span>@endif</td></tr>
            @endforeach</tbody></table></div>
    @endif
    <p class="am-muted" style="margin:8px 0 0">{{ trans('agent.alerts_note') }}</p>
</div>

<div class="am-card"><h4>{{ trans('agent.log_events_title') }}</h4>
    @if ($events->isEmpty())
        <p class="am-muted" style="margin:0">{{ trans('agent.log_events_empty') }}</p>
    @else
        <div class="am-scroll" style="max-height:360px"><table class="am-table"><thead><tr><th>{{ trans('agent.when') }}</th><th>{{ trans('agent.log_event') }}</th><th>{{ trans('agent.log_detail') }}</th></tr></thead><tbody>
            @foreach ($events as $e)
                <tr><td style="white-space:nowrap">{{ $e->occurred_at->format('d/m/Y H:i') }}</td><td><span class="am-pill {{ $evTone[$e->type] ?? '' }}">{{ trans('agent.event_'.$e->type) }}</span></td><td>{{ $evDetail($e) }}</td></tr>
            @endforeach</tbody></table></div>
    @endif
</div>
