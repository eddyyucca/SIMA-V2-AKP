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
            @php
                $vals = collect($series['points'])->pluck($key)->filter(fn ($v) => $v !== null);
                $peaks = collect($series['points'])->pluck($key.'_max')->filter(fn ($v) => $v !== null);
                $lastVal = $vals->last();
                $span = max(1, $series['to'] - $series['from']);
                $PL = 34; // ruang label sumbu Y
            @endphp
            <div style="margin:12px 0 4px;display:flex;gap:14px;align-items:baseline;flex-wrap:wrap">
                <strong style="color:{{ $color }}">{{ trans($lbl) }}</strong>
                <span class="am-muted" style="font-size:12px">{{ trans('agent.log_stat_last') }} <strong>{{ $lastVal !== null ? $lastVal.'%' : $dash }}</strong></span>
                <span class="am-muted" style="font-size:12px">{{ trans('agent.log_stat_avg') }} <strong>{{ $vals->isNotEmpty() ? round($vals->avg()).'%' : $dash }}</strong></span>
                <span class="am-muted" style="font-size:12px">{{ trans('agent.log_stat_peak') }} <strong>{{ $peaks->isNotEmpty() ? $peaks->max().'%' : $dash }}</strong></span>
            </div>
            <svg viewBox="0 0 {{ $W + $PL }} {{ $H + 16 }}" style="width:100%;height:auto;max-height:190px;background:rgba(127,127,127,.06);border-radius:6px" role="img" aria-label="{{ trans($lbl) }}">
                @foreach ([0, 25, 50, 75, 100] as $g)
                    @php $gy = 8 + $H - $g / 100 * $H; @endphp
                    <line x1="{{ $PL }}" x2="{{ $W + $PL }}" y1="{{ $gy }}" y2="{{ $gy }}" stroke="currentColor" stroke-opacity=".14" stroke-dasharray="3 4" />
                    <text x="{{ $PL - 5 }}" y="{{ $gy + 3 }}" text-anchor="end" font-size="10" fill="currentColor" fill-opacity=".65">{{ $g }}%</text>
                @endforeach
                <g transform="translate({{ $PL }} 8)">
                    <path d="{{ \App\Services\AgentMetricSeries::path($series, $key.'_max', $W, $H) }}" fill="none" stroke="{{ $color }}" stroke-opacity=".28" stroke-width="1" />
                    <path d="{{ \App\Services\AgentMetricSeries::path($series, $key, $W, $H) }}" fill="none" stroke="{{ $color }}" stroke-width="1.8" stroke-linejoin="round" />
                    @foreach ($series['points'] as $p)
                        @if ($p[$key] !== null)
                            <circle cx="{{ round(($p['t'] - $series['from']) / $span * $W, 1) }}" cy="{{ round($H - $p[$key] / 100 * $H, 1) }}" r="4" fill="{{ $color }}" fill-opacity="0">
                                <title>{{ \Illuminate\Support\Carbon::createFromTimestamp($p['t'])->format('d/m H:i') }} — {{ trans($lbl) }} {{ $p[$key] }}%@if($p[$key.'_max'] !== null) (puncak {{ $p[$key.'_max'] }}%)@endif</title>
                            </circle>
                        @endif
                    @endforeach
                </g>
            </svg>
        @endforeach
        <p class="am-muted" style="margin:8px 0 0">{{ trans('agent.log_chart_note', ['from' => \Illuminate\Support\Carbon::createFromTimestamp($series['from'])->format('d/m H:i'), 'to' => \Illuminate\Support\Carbon::createFromTimestamp($series['to'])->format('d/m H:i')]) }}</p>
    @endif
</div>

@if (count($series['points']) >= 1)
    <div class="am-card"><h4>{{ trans('agent.log_readings_title') }}</h4>
        <div class="am-scroll" style="max-height:340px"><table class="am-table"><thead><tr><th>{{ trans('agent.when') }}</th><th>CPU {{ trans('agent.log_col_avg') }}</th><th>CPU {{ trans('agent.log_col_peak') }}</th><th>RAM {{ trans('agent.log_col_avg') }}</th><th>RAM {{ trans('agent.log_col_peak') }}</th></tr></thead><tbody>
            @foreach (array_reverse(array_slice($series['points'], -48)) as $p)
                <tr><td style="white-space:nowrap">{{ \Illuminate\Support\Carbon::createFromTimestamp($p['t'])->format('d/m/Y H:i') }}</td>
                    <td>{{ $p['cpu'] !== null ? $p['cpu'].'%' : $dash }}</td><td>{{ $p['cpu_max'] !== null ? $p['cpu_max'].'%' : $dash }}</td>
                    <td>{{ $p['ram'] !== null ? $p['ram'].'%' : $dash }}</td><td>{{ $p['ram_max'] !== null ? $p['ram_max'].'%' : $dash }}</td></tr>
            @endforeach</tbody></table></div></div>
@endif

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
