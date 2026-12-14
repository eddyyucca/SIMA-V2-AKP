<x-filament-panels::page>
    @php
        $sel = '';
        $dl = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" width="16" height="16" style="flex:none"><path d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>';
        $q = $this->query();
    @endphp
    <style>
        .rp-f{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px 14px;margin-bottom:22px;padding:16px;border:1px solid var(--akp-line,#e2e8f1);border-radius:14px;background:#fff}
        .dark .rp-f{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.1)}
        .rp-f label{display:flex;flex-direction:column;gap:5px;font-size:.78rem;font-weight:600;color:#64748b}
        .rp-f select,.rp-f input[type=date]{width:100%;height:38px;padding:0 10px;font-size:.875rem;font-weight:500;color:inherit;background:transparent;border:1px solid #d5dce8;border-radius:10px;transition:border-color .15s,box-shadow .15s}
        .rp-f select:focus,.rp-f input[type=date]:focus{outline:0;border-color:var(--akp-sky);box-shadow:0 0 0 3px rgba(41,170,225,.22)}
        .rp-f .rp-chk{flex-direction:row;align-items:center;gap:8px;align-self:end;height:38px;font-size:.85rem;color:inherit;cursor:pointer}
        .rp-f .rp-chk input{width:16px;height:16px;accent-color:var(--akp-blue)}
        .rp-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px}
        .rp-card{display:flex;flex-direction:column;gap:6px;background:#fff;border:1px solid var(--akp-line,#e2e8f1);border-radius:14px;padding:16px 18px;transition:box-shadow .18s,transform .18s}
        .dark .rp-card{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.1)}
        .rp-card:hover{box-shadow:0 12px 26px -16px rgba(16,38,74,.45);transform:translateY(-1px)}
        .rp-card h4{font-weight:700;font-size:1rem;margin:0}.rp-card p{font-size:.8rem;color:#64748b;margin:0;flex:1}
        .rp-act{display:flex;gap:8px;margin-top:10px}
        .rp-btn{display:inline-flex;align-items:center;gap:6px;height:34px;padding:0 14px;border-radius:9px;font-size:.82rem;font-weight:600;text-decoration:none;border:1px solid #cfe0f1;color:var(--akp-blue);background:#f2f7fc;transition:.15s}
        .rp-btn:hover{background:var(--akp-blue);color:#fff;border-color:var(--akp-blue)}
        .rp-btn.pdf{color:#b13a3a;background:#fbf1f1;border-color:#f0d3d3}.rp-btn.pdf:hover{background:#c24141;color:#fff;border-color:#c24141}
        .rp-save{white-space:nowrap;flex:none;display:inline-flex;align-items:center;gap:7px;background:linear-gradient(135deg,var(--akp-sky),var(--akp-blue));color:#fff;border-radius:10px;padding:8px 16px;font-weight:600;font-size:.85rem;box-shadow:0 8px 18px -8px rgba(31,111,181,.7);transition:.15s}
        .rp-save:hover{transform:translateY(-1px)}.rp-save:disabled{opacity:.6;cursor:wait}
        .rp-h{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 10px}.rp-h b{font-size:1rem}
        .rp-prev{border-radius:14px;overflow:hidden;box-shadow:0 14px 30px -18px rgba(16,38,74,.5);border:1px solid #dbe3f0}
    </style>
    <div class="rp-f">
        <label>Kategori<select wire:model.live="category_id" style="{{ $sel }}"><option value="">Semua</option>@foreach(\App\Models\Category::where('type','asset')->get() as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
        <label>Lokasi<select wire:model.live="location_id" style="{{ $sel }}"><option value="">Semua</option>@foreach(\App\Models\Location::all() as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
        <label>Department<select wire:model.live="department_id" style="{{ $sel }}"><option value="">Semua</option>@foreach(\App\Models\Department::all() as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
        <label>Status<select wire:model.live="status" style="{{ $sel }}"><option value="">Semua</option>@foreach(\App\Models\Asset::STATUSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label>Kondisi<select wire:model.live="condition" style="{{ $sel }}"><option value="">Semua</option>@foreach(\App\Models\Asset::CONDITIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label>Dari tanggal<input type="date" wire:model.live="from" style="{{ $sel }}"></label>
        <label>Sampai tanggal<input type="date" wire:model.live="to" style="{{ $sel }}"></label>
        <label>Tahun (nilai aset)<select wire:model.live="year" style="{{ $sel }}"><option value="">{{ now()->year }} (sekarang)</option>@foreach(range(now()->year - 6, now()->year + 8) as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></label>
        <label class="rp-chk"><input type="checkbox" wire:model.live="low"> Stok saja ≤ minimum (daftar belanja)</label>
    </div>
    @php $snap = $this->snapshot(); @endphp
    <div x-init="$nextTick(() => { fit(); new ResizeObserver(() => fit()).observe($refs.box) })" x-data="{
            busy: false,
            fit() { const b = this.$refs.box, w = this.$refs.wrap; const k = Math.min(1, b.clientWidth / 1100); w.style.transform = 'scale(' + k + ')'; b.style.height = (w.firstElementChild.offsetHeight * k) + 'px'; },
            async save() {
                this.busy = true;
                try {
                    if (! window.html2canvas) await new Promise((ok, no) => { const s = document.createElement('script'); s.src = '{{ asset('vendor/html2canvas.min.js') }}'; s.onload = ok; s.onerror = no; document.head.appendChild(s); });
                    const c = await html2canvas(this.$refs.snap, { scale: 2, backgroundColor: '#eef2f9', useCORS: true, onclone: (d) => { d.querySelectorAll('[x-ref=snap] *, [x-ref=nh] *').forEach(e => { e.style.boxShadow = 'none'; e.style.textOverflow = 'clip'; }); d.querySelectorAll('[x-ref=wrap]').forEach(e => e.style.transform = 'none'); d.querySelectorAll('.rp-prev').forEach(e => e.style.height = 'auto'); } });
                    const a = document.createElement('a');
                    a.download = 'dashboard-' + new Date().toISOString().slice(0, 10) + '.jpg';
                    a.href = c.toDataURL('image/jpeg', 0.95);
                    a.click();
                } catch (e) { alert('Gagal membuat gambar: ' + e); }
                this.busy = false;
            }
        }" style="margin-bottom:20px">
        <div class="rp-h">
            <b>Dashboard untuk slide PPT (ikuti filter Kategori / Lokasi / Department di atas)</b>
            <button type="button" x-on:click="save()" x-bind:disabled="busy" class="rp-save">
                <span x-show="! busy" style="display:inline-flex;align-items:center;gap:7px;white-space:nowrap">{!! $dl !!} Simpan JPG</span><span x-show="busy" x-cloak>Membuat gambar…</span>
            </button>
        </div>
        <div class="rp-prev" x-ref="box"><div x-ref="wrap" style="transform-origin:top left"><div x-ref="snap" style="width:1100px;max-width:none;background:var(--akp-surface);color:#0f1d3a;font-family:'Segoe UI',Arial,Helvetica,sans-serif;line-height:1.35;padding:0 0 18px">
            {{-- header --}}
            <div style="background:linear-gradient(120deg,#0b1a3a 0%,#183068 55%,var(--akp-blue) 100%);color:#fff;padding:30px 40px 34px">
                <div style="font-size:13px;letter-spacing:.18em;color:#9fd3f2;font-weight:700">LAPORAN ASET · PT. ADHI KARTIKO PRATAMA</div>
                <div style="font-size:36px;font-weight:800;margin-top:6px;letter-spacing:-.01em">{{ $snap['title'] }}</div>
                <div style="font-size:15px;color:#c9d7ee;margin-top:6px">{{ $snap['name'] }} · per {{ $snap['date'] }} WITA</div>
            </div>
            {{-- KPI --}}
            <div style="display:flex;gap:14px;padding:0 28px;margin-top:-22px">
                @foreach([['Total Aset',$snap['total'],'unit aktif','var(--akp-info)'],['Terpakai',$snap['used'],$snap['util'].'% utilisasi','var(--akp-success)'],['Spare',$snap['spare'],'siap dipakai','#f2b01e'],['Perbaikan',$snap['repair'],'dalam servis','var(--akp-warning)'],['Scrap',$snap['scrap'],'disposed','var(--akp-danger)']] as [$lbl,$val,$sub,$col])
                    <div style="flex:1;background:#fff;border-radius:16px;padding:16px 14px 14px;border:1px solid #dbe3f0;border-top:5px solid {{ $col }};text-align:center">
                        <div style="font-size:13px;font-weight:800;letter-spacing:.08em;color:{{ $col }};text-transform:uppercase">{{ $lbl }}</div>
                        <div style="font-size:46px;font-weight:800;line-height:1.25;margin:2px 0 8px">{{ number_format($val) }}</div>
                        <div style="font-size:13px;color:var(--akp-muted-2);font-weight:600">{{ $sub }}</div>
                    </div>
                @endforeach
            </div>
            {{-- donut + rincian --}}
            @php $stTotal = max(collect($snap['status'])->sum(1), 1); $circ = 2 * M_PI * 70; $off = 0; @endphp
            <div style="display:flex;gap:14px;padding:0 28px;margin-top:16px">
                <div style="width:380px;background:#fff;border-radius:16px;padding:18px 20px;border:1px solid #dbe3f0">
                    <div style="font-size:16px;font-weight:800;margin-bottom:10px">Komposisi Status</div>
                    <div style="display:flex;align-items:center;gap:16px">
                        <svg width="170" height="170" viewBox="0 0 170 170" style="flex:none">
                            <circle cx="85" cy="85" r="70" fill="none" stroke="#e6ebf5" stroke-width="22"/>
                            @foreach($snap['status'] as [$lbl,$n,$col])
                                @if($n > 0)
                                    @php $len = $n / $stTotal * $circ; @endphp
                                    <circle cx="85" cy="85" r="70" fill="none" stroke="{{ $col }}" stroke-width="22" stroke-dasharray="{{ max($len - 2, 0.5) }} {{ $circ }}" stroke-dashoffset="{{ -$off }}" transform="rotate(-90 85 85)"/>
                                    @php $off += $len; @endphp
                                @endif
                            @endforeach
                            <text x="85" y="86" text-anchor="middle" font-size="34" font-weight="800" fill="#0f1d3a" font-family="Arial">{{ $stTotal }}</text>
                            <text x="85" y="106" text-anchor="middle" font-size="12" fill="#6b7893" font-family="Arial">total aset</text>
                        </svg>
                        <div style="flex:1;font-size:14px">
                            @foreach($snap['status'] as [$lbl,$n,$col])
                                <div style="display:flex;align-items:center;gap:8px;padding:4px 0"><span style="width:11px;height:11px;border-radius:50%;background:{{ $col }};display:inline-block"></span><span style="flex:1">{{ $lbl }}</span><b>{{ $n }}</b></div>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div style="flex:1;background:#fff;border-radius:16px;padding:18px 22px;border:1px solid #dbe3f0">
                    <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:10px">
                        <div style="font-size:16px;font-weight:800">Aset per {{ $snap['groupLabel'] }}</div>
                        <div style="font-size:12px;color:var(--akp-muted-2)">
                            <span style="color:var(--akp-info)">■</span> Dipakai &nbsp;<span style="color:var(--akp-success)">■</span> Spare &nbsp;<span style="color:var(--akp-warning)">■</span> Perbaikan &nbsp;<span style="color:#b6c0d4">■</span> Lainnya
                        </div>
                    </div>
                    @php $mxRow = max($snap['rows']->max('total') ?: 0, 1); @endphp
                    @forelse($snap['rows'] as $label => $r)
                        <div style="display:flex;align-items:center;gap:10px;margin:7px 0">
                            <div style="width:170px;font-size:13px;font-weight:700;white-space:nowrap">{{ $label }}</div>
                            <div style="flex:1;display:flex;height:20px;border-radius:6px;overflow:hidden;background:var(--akp-surface)">
                                <div style="display:flex;width:{{ $r['total'] / $mxRow * 100 }}%">
                                    @foreach([['used','var(--akp-info)'],['spare','var(--akp-success)'],['repair','var(--akp-warning)'],['other','#b6c0d4']] as [$k,$c])
                                        @if($r[$k] > 0)<div style="width:{{ $r[$k] / $r['total'] * 100 }}%;background:{{ $c }}"></div>@endif
                                    @endforeach
                                </div>
                            </div>
                            <div style="width:34px;text-align:right;font-weight:800;font-size:14px">{{ $r['total'] }}</div>
                        </div>
                    @empty
                        <div style="color:var(--akp-muted-2);padding:20px 0">Tidak ada aset.</div>
                    @endforelse
                </div>
            </div>
            {{-- spare --}}
            <div style="margin:16px 28px 0;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #dbe3f0">
                <div style="background:#243556;color:#fff;padding:12px 22px;font-size:16px;font-weight:800;letter-spacing:.06em">SPARE STATUS · {{ $snap['spare'] }} UNIT SIAP DIPAKAI</div>
                @php $mxSp = max($snap['spareRows']->max() ?: 0, 1); @endphp
                @forelse($snap['spareRows'] as $label => $n)
                    <div style="display:flex;align-items:center;gap:12px;padding:8px 22px;border-top:1px solid #edf0f6">
                        <div style="width:330px;font-size:14px;font-weight:700;text-transform:uppercase;white-space:nowrap">{{ $label }}</div>
                        <div style="width:36px;text-align:right;font-weight:800">{{ $n }}</div>
                        <div style="flex:1"><div style="height:18px;border-radius:5px;background:linear-gradient(90deg,var(--akp-success),#4ea055);width:{{ max($n / $mxSp * 100, 3) }}%"></div></div>
                    </div>
                @empty
                    <div style="padding:16px 22px;color:var(--akp-muted-2)">Tidak ada aset spare.</div>
                @endforelse
            </div>
            <div style="text-align:right;color:#8b97b0;font-size:11px;padding:8px 30px 0">SIMA · IT Asset &amp; Inventory Management</div>
        </div></div></div>
    </div>
    <div x-init="$nextTick(() => { fit(); new ResizeObserver(() => fit()).observe($refs.box) })" x-data="{
            busy: false,
            fit() { const b = this.$refs.box, w = this.$refs.wrap; const k = Math.min(1, b.clientWidth / 1100); w.style.transform = 'scale(' + k + ')'; b.style.height = (w.firstElementChild.offsetHeight * k) + 'px'; },
            async save() {
                this.busy = true;
                try {
                    if (! window.html2canvas) await new Promise((ok, no) => { const s = document.createElement('script'); s.src = '{{ asset('vendor/html2canvas.min.js') }}'; s.onload = ok; s.onerror = no; document.head.appendChild(s); });
                    const c = await html2canvas(this.$refs.nh, { scale: 2, backgroundColor: '#eef2f9', useCORS: true, onclone: (d) => { d.querySelectorAll('[x-ref=snap] *, [x-ref=nh] *').forEach(e => { e.style.boxShadow = 'none'; e.style.textOverflow = 'clip'; }); d.querySelectorAll('[x-ref=wrap]').forEach(e => e.style.transform = 'none'); d.querySelectorAll('.rp-prev').forEach(e => e.style.height = 'auto'); } });
                    const a = document.createElement('a');
                    a.download = 'plan-laptop-new-hire-' + new Date().toISOString().slice(0, 10) + '.jpg';
                    a.href = c.toDataURL('image/jpeg', 0.95);
                    a.click();
                } catch (e) { alert('Gagal membuat gambar: ' + e); }
                this.busy = false;
            }
        }" style="margin-bottom:20px">
        <div class="rp-h">
            <b>Dashboard slide: Plan Laptop New Hire (dari Rencana Kedatangan)</b>
            <button type="button" x-on:click="save()" x-bind:disabled="busy" class="rp-save">
                <span x-show="! busy" style="display:inline-flex;align-items:center;gap:7px;white-space:nowrap">{!! $dl !!} Simpan JPG</span><span x-show="busy" x-cloak>Membuat gambar…</span>
            </button>
        </div>
        @php $nh = $this->newHire(); $mxM = max($nh['byMonth']->max() ?: 0, 1); @endphp
        <div class="rp-prev" x-ref="box"><div x-ref="wrap" style="transform-origin:top left"><div x-ref="nh" style="width:1100px;max-width:none;background:var(--akp-surface);color:#0f1d3a;font-family:'Segoe UI',Arial,Helvetica,sans-serif;line-height:1.35;padding:0 0 18px">
            <div style="background:linear-gradient(120deg,#0b1a3a 0%,#183068 55%,var(--akp-blue) 100%);color:#fff;padding:30px 40px 34px">
                <div style="font-size:13px;letter-spacing:.18em;color:#9fd3f2;font-weight:700">RENCANA KEDATANGAN · PT. ADHI KARTIKO PRATAMA</div>
                <div style="font-size:36px;font-weight:800;margin-top:6px;letter-spacing:-.01em">PLAN LAPTOP NEW HIRE</div>
                <div style="font-size:15px;color:#c9d7ee;margin-top:6px">{{ $nh['people'] }} karyawan baru dalam rencana · per {{ $nh['date'] }} WITA</div>
            </div>
            <div style="display:flex;gap:14px;padding:0 28px;margin-top:-22px">
                @foreach([['New Hire',$nh['people'],'rencana berjalan','var(--akp-info)'],['Laptop Dibutuhkan',$nh['need'],'unit dicadangkan','#6c5ce7'],['Siap',$nh['ready'],'sudah disiapkan','var(--akp-success)'],['Belum Siap',max($nh['need'] - $nh['ready'], 0) + $nh['missing'],$nh['missing'].' belum ada laptop','var(--akp-danger)'],['≤ 14 Hari',$nh['soon'],'segera tiba','var(--akp-warning)']] as [$lbl,$val,$sub,$col])
                    <div style="flex:1;background:#fff;border-radius:16px;padding:16px 10px 14px;border:1px solid #dbe3f0;border-top:5px solid {{ $col }};text-align:center">
                        <div style="font-size:12px;font-weight:800;letter-spacing:.06em;color:{{ $col }};text-transform:uppercase">{{ $lbl }}</div>
                        <div style="font-size:46px;font-weight:800;line-height:1.25;margin:2px 0 8px">{{ number_format($val) }}</div>
                        <div style="font-size:12px;color:var(--akp-muted-2);font-weight:600">{{ $sub }}</div>
                    </div>
                @endforeach
            </div>
            <div style="margin:16px 28px 0;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #dbe3f0">
                <div style="background:#243556;color:#fff;padding:12px 22px;font-size:16px;font-weight:800;letter-spacing:.06em">JADWAL KEDATANGAN & KESIAPAN LAPTOP</div>
                <table style="width:100%;border-collapse:collapse;font-size:13.5px">
                    <thead><tr style="background:#dbe1f1;text-align:left"><th style="padding:9px 14px">Tiba</th><th style="padding:9px 8px">Nama</th><th style="padding:9px 8px">Department / Posisi</th><th style="padding:9px 8px">Laptop</th><th style="padding:9px 14px;text-align:center">Kesiapan</th></tr></thead>
                    <tbody>
                    @forelse($nh['rows'] as $r)
                        @php $ok = $r['need'] > 0 && $r['ready'] >= $r['need']; $none = $r['need'] === 0; $col = $none ? 'var(--akp-danger)' : ($ok ? 'var(--akp-success)' : 'var(--akp-warning)'); @endphp
                        <tr style="border-top:1px solid #edf0f6">
                            <td style="padding:9px 14px;white-space:nowrap;font-weight:700">{{ $r['date']->translatedFormat('d M Y') }}<div style="font-size:11px;font-weight:600;color:{{ $r['days'] <= 7 ? 'var(--akp-danger)' : 'var(--akp-muted-2)' }}">{{ $r['days'] < 0 ? 'lewat ' . abs($r['days']) . ' hari' : ($r['days'] === 0 ? 'hari ini' : $r['days'] . ' hari lagi') }}</div></td>
                            <td style="padding:9px 8px;font-weight:700">{{ $r['name'] }}</td>
                            <td style="padding:9px 8px">{{ $r['dept'] }}<div style="font-size:11px;color:var(--akp-muted-2)">{{ $r['position'] }}</div></td>
                            <td style="padding:9px 8px">@forelse($r['laptops'] as $l)<div>{{ $l }}</div>@empty<span style="color:var(--akp-danger);font-weight:700">Belum ada laptop</span>@endforelse</td>
                            <td style="padding:9px 14px;text-align:center"><span style="display:inline-block;min-width:78px;padding:4px 10px;border-radius:99px;background:{{ $col }};color:#fff;font-weight:800;font-size:12px">{{ $none ? 'Kosong' : ($ok ? 'Siap' : $r['ready'] . ' / ' . $r['need']) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="padding:18px;text-align:center;color:var(--akp-muted-2)">Belum ada rencana kedatangan yang berjalan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @if($nh['more'] > 0)<div style="padding:8px 16px;font-size:12px;color:var(--akp-muted-2);border-top:1px solid #edf0f6">+ {{ $nh['more'] }} rencana lainnya</div>@endif
            </div>
            @if($nh['byMonth']->isNotEmpty())
            <div style="margin:16px 28px 0;background:#fff;border-radius:16px;padding:16px 22px;border:1px solid #dbe3f0">
                <div style="font-size:16px;font-weight:800;margin-bottom:8px">Kedatangan per Bulan</div>
                @foreach($nh['byMonth'] as $m => $n)
                    <div style="display:flex;align-items:center;gap:12px;margin:6px 0"><div style="width:90px;font-weight:700;font-size:13px">{{ $m }}</div>
                        <div style="flex:1"><div style="height:18px;border-radius:5px;background:linear-gradient(90deg,var(--akp-info),var(--akp-sky));width:{{ max($n / $mxM * 100, 4) }}%"></div></div><div style="width:30px;text-align:right;font-weight:800">{{ $n }}</div></div>
                @endforeach
            </div>
            @endif
            <div style="text-align:right;color:#8b97b0;font-size:11px;padding:8px 30px 0">SIMA · IT Asset &amp; Inventory Management</div>
        </div></div></div>
    </div>
    <div class="rp-cards">
        @foreach($this->catalog() as $key => $info)
            <div class="rp-card">
                <h4>{{ $info['title'] }}</h4>
                <p>{{ $info['desc'] }}</p>
                <div class="rp-act">
                    <a class="rp-btn" href="{{ route('reports.download', ['key' => $key, 'format' => 'xlsx'] + $q) }}">{!! $dl !!} Excel</a>
                    <a class="rp-btn pdf" href="{{ route('reports.download', ['key' => $key, 'format' => 'pdf'] + $q) }}">{!! $dl !!} PDF</a>
                </div>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
