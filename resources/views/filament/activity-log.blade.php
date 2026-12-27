@php
    $warna = ['success' => '#15803d', 'warning' => '#b45309', 'danger' => '#b91c1c', 'info' => '#1d4ed8', 'gray' => '#475569'];
@endphp
<div class="text-sm" style="max-height:60vh;overflow:auto">
    @forelse($entries as $e)
        <div style="padding:10px 0;border-top:1px solid rgba(127,127,127,.2)">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
                <span style="display:inline-block;padding:2px 9px;border-radius:9px;font-size:11px;font-weight:700;color:#fff;background:{{ $warna[$e['color']] ?? $warna['gray'] }}">{{ $e['event'] }}</span>
                <b>{{ $e['by'] }}</b>
                <span style="color:#8b97b0">{{ $e['at']?->translatedFormat('d M Y · H:i') }}</span>
            </div>
            @if($e['changes'])
                <table style="width:100%;border-collapse:collapse;margin-top:6px">
                    <tbody>
                    @foreach($e['changes'] as $c)
                        <tr>
                            <td style="width:30%;padding:3px 10px 3px 0;color:#64748b;vertical-align:top">{{ $c['label'] }}</td>
                            <td style="padding:3px 0;vertical-align:top;word-break:break-word">
                                @if($c['from'] !== null)<span style="color:#94a3b8;text-decoration:line-through">{{ $c['from'] }}</span> <span style="color:#94a3b8">→</span> @endif
                                <span>{{ $c['to'] ?? '(dikosongkan)' }}</span>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <div style="color:#8b97b0;margin-top:4px">Tidak ada nilai yang berubah.</div>
            @endif
        </div>
    @empty
        <div style="color:#8b97b0;padding:10px 0">Belum ada log perubahan untuk data ini.</div>
    @endforelse
    @if($entries->count() >= 50)
        <div style="color:#8b97b0;padding:10px 0;border-top:1px solid rgba(127,127,127,.2)">Hanya 50 perubahan terakhir yang ditampilkan.</div>
    @endif
</div>
