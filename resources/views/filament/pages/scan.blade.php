<x-filament-panels::page>
    {{-- Pemindai barcode/QR USB atau Bluetooth (mengetik seperti keyboard + Enter): ketukan di luar kolom isian diarahkan ke kolom kode, dan fokus kembali setelah scan --}}
    <div x-data x-init="
        const f = () => { const i = document.getElementById('scan-code'); if (i && document.activeElement !== i) i.focus(); };
        window.addEventListener('keydown', e => { const t = e.target; if (e.ctrlKey || e.metaKey || e.altKey || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable) return; if (e.key.length === 1) f(); });
        Livewire.hook('morph.updated', () => $nextTick(() => { if (document.activeElement === document.body) f(); })); f();
    " style="display:none"></div>
    <div style="max-width:560px">
        <x-scanner />
        <div style="margin-top:16px;display:flex;gap:8px">
            <input type="text" wire:model="code" wire:keydown.enter="submitManual" id="scan-code" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="Atau ketik / scan kode aset atau serial number" autofocus
                   style="flex:1;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;background:transparent;color:inherit">
            <button type="button" wire:click="submitManual" style="padding:8px 16px;border-radius:8px;background:#374151;color:#fff">Cari</button>
        </div>

        @if($card)
            @php $h = $card['holder']; $sc = match ($card['status_key']) { 'available' => 'var(--akp-success)', 'deployed' => 'var(--akp-info)', 'repair' => 'var(--akp-warning)', default => 'var(--akp-muted-2)' }; @endphp
            <style>
                .sc-card{margin-top:20px;width:100%;max-width:720px;background:#fff;border:1px solid var(--akp-line);border-radius:var(--akp-r-lg);box-shadow:var(--akp-shadow);overflow:hidden}
                .dark .sc-card{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.1)}
                .sc-top{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px 18px;background:linear-gradient(120deg,var(--akp-navy),var(--akp-blue));color:#fff}
                .sc-top small{opacity:.8;font-weight:600;letter-spacing:.04em}.sc-top b{font-size:.95rem}
                .sc-badge{font-size:.75rem;font-weight:700;padding:3px 12px;border-radius:var(--akp-r-pill);background:#fff;color:#0f1c33;display:inline-flex;align-items:center;gap:6px}
                .sc-badge i{width:8px;height:8px;border-radius:50%;display:inline-block}
                .sc-facts{display:grid;grid-template-columns:1.45fr 1.1fr 1fr;gap:1px;background:var(--akp-line)}
                .sc-facts>div{background:#fff;padding:14px 16px;min-width:0}.dark .sc-facts>div{background:#111827}
                .sc-facts span{display:block;font-size:.7rem;font-weight:700;letter-spacing:.06em;color:var(--akp-muted);text-transform:uppercase}
                .sc-facts b{display:block;margin-top:4px;font-size:1rem;font-weight:800;overflow-wrap:anywhere;user-select:all}
                .sc-body{padding:14px 18px 16px}
                .sc-body table{border-collapse:collapse;font-size:.9rem}.sc-body td{padding:3px 16px 3px 0}.sc-body td:first-child{color:var(--akp-muted)}
                @media(max-width:640px){.sc-facts{grid-template-columns:1fr}}
            </style>
            <div class="sc-card">
                <div class="sc-top"><div><small>{{ strtoupper($card['category'] ?? 'ASET') }}</small><br><b>{{ $card['name'] }}</b></div><span class="sc-badge"><i style="background:{{ $sc }}"></i>{{ $card['status'] }}</span></div>
                <div class="sc-facts">
                    <div><span>Nomor Aset</span><b>{{ $card['tag'] }}</b></div>
                    <div><span>Serial Number</span><b>{{ $card['serial'] }}</b></div>
                    <div><span>Pemegang saat ini</span><b style="{{ $h ? '' : 'color:var(--akp-muted);font-weight:600' }}">{{ $h ? $h['name'] : (($card['placed'] ?? false) ? 'Di lokasi (tanpa penerima)' : 'Belum ada pemegang (stok IT)') }}@if($h && $h['resigned']) <small style="color:var(--akp-danger);font-size:.75rem">(resigned)</small>@endif</b></div>
                </div>
                <div class="sc-body">
                    @if($h)
                        <table>
                            <tr><td>NIK</td><td><b>{{ $h['nik'] }}</b></td></tr>
                            <tr><td>Department</td><td><b>{{ $h['department'] }}</b></td></tr>
                            <tr><td>Jabatan</td><td><b>{{ $h['position'] }}</b></td></tr>
                            <tr><td>Lokasi</td><td><b>{{ $card['location'] }}</b></td></tr>
                            @if($h['since'])<tr><td>Sejak</td><td>{{ $h['since'] }}@if($h['bast']) · {{ $h['bast'] }}@endif</td></tr>@endif
                        </table>
                    @else
                        <table><tr><td>Lokasi</td><td><b>{{ $card['location'] }}</b></td></tr></table>
                    @endif
                    <div style="margin-top:12px"><a href="{{ $card['url'] }}" style="color:var(--akp-blue);font-weight:600">Buka detail aset →</a></div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
