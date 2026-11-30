<x-filament-panels::page>
    <x-am.styles />
    @php
        $tone = ['critical' => 'bad', 'warning' => 'warn', 'info' => 'info'];
        $deviceUrl = fn ($a) => \App\Filament\Resources\AgentMonitor\AgentMonitorResource::getUrl('view', ['record' => $a]).'#log';
        $dur = function ($from, $to) {
            $m = (int) $from->diffInMinutes($to ?? now(), true);
            return $m < 60 ? $m.' mnt' : ($m < 1440 ? intdiv($m, 60).' jam '.($m % 60).' mnt' : intdiv($m, 1440).' hari '.intdiv($m % 1440, 60).' jam');
        };
    @endphp

    <div class="am-head" style="margin-bottom:6px">
        <p class="am-muted" style="margin:0">{{ trans('agent.anomalies_intro') }}</p>
        <a href="{{ route('agent.export.anomalies', ['tampil' => $this->show, 'tingkat' => $this->level]) }}" class="am-btn">⤓ {{ trans('agent.anomalies_export') }}</a>
    </div>

    <div class="am-kpis">
        <x-am.kpi :label="trans('agent.anomalies_kpi_open')" :value="$kpi['open']" :tone="$kpi['open'] ? 'warn' : 'ok'" />
        <x-am.kpi :label="trans('agent.anomalies_kpi_critical')" :value="$kpi['critical']" :tone="$kpi['critical'] ? 'bad' : 'ok'" />
        <x-am.kpi :label="trans('agent.anomalies_kpi_week')" :value="$kpi['week']" tone="neutral" />
        <x-am.kpi :label="trans('agent.anomalies_uninstall_recent')" :value="$kpi['uninstalled']" :tone="$kpi['uninstalled'] ? 'bad' : 'ok'" />
    </div>

    <div class="am-card">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
            @foreach (['open' => trans('agent.anomalies_open_only'), 'all' => trans('agent.anomalies_all')] as $k => $label)
                <button type="button" wire:click="$set('show', '{{ $k }}')" class="am-pill {{ $this->show === $k ? 'info' : '' }}" style="cursor:pointer;border:0">{{ $label }}</button>
            @endforeach
            <span style="flex:1"></span>
            @foreach ([null => trans('agent.anomalies_all'), 'critical' => trans('agent.sev_critical'), 'warning' => trans('agent.sev_warning'), 'info' => trans('agent.sev_info')] as $k => $label)
                <button type="button" wire:click="$set('level', {{ $k === null ? 'null' : "'$k'" }})" class="am-pill {{ $this->level === $k ? 'info' : '' }}" style="cursor:pointer;border:0">{{ $label }}</button>
            @endforeach
        </div>
        @if ($rows->isEmpty())
            <div class="am-callout" style="margin:0;border-color:rgba(0,166,90,.4);background:rgba(0,166,90,.08)">{{ trans('agent.anomalies_empty') }}</div>
        @else
            <div class="am-scroll" style="max-height:none"><table class="am-table"><thead><tr>
                <th>{{ trans('agent.anomalies_asset') }}</th><th>{{ trans('agent.log_anomaly') }}</th><th>{{ trans('agent.log_level') }}</th><th>{{ trans('agent.log_started') }}</th><th>{{ trans('agent.log_duration') }}</th><th>{{ trans('agent.log_status') }}</th></tr></thead><tbody>
                @foreach ($rows as $r)
                    <tr><td>@if($r->asset)<a href="{{ $deviceUrl($r->asset) }}" style="font-weight:600">{{ $r->asset->asset_tag }}</a>@else —@endif</td>
                        <td>{{ trans('agent.anomaly_'.$r->code, $r->details ?? []) }}</td>
                        <td><span class="am-pill {{ $tone[$r->severity] ?? '' }}">{{ trans('agent.sev_'.$r->severity) }}</span></td>
                        <td style="white-space:nowrap">{{ $r->detected_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $dur($r->detected_at, $r->resolved_at) }}</td>
                        <td>@if($r->resolved_at)<span class="am-pill ok">{{ trans('agent.log_resolved') }} {{ $r->resolved_at->format('d/m H:i') }}</span>@else<span class="am-pill bad">{{ trans('agent.log_ongoing') }}</span>@endif</td></tr>
                @endforeach</tbody></table></div>
        @endif
        <p class="am-muted" style="margin:8px 0 0">{{ trans('agent.alerts_note') }}</p>
    </div>
</x-filament-panels::page>
