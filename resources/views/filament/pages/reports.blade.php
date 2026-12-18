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
        .rp-save{flex-direction:row;min-width:150px;justify-content:center}.rp-save>span:not([style*='display: none']){display:inline-flex!important;flex-direction:row;align-items:center;gap:7px;white-space:nowrap}.rp-save:hover{transform:translateY(-1px)}.rp-save:disabled{opacity:.6;cursor:wait}
        .rp-h{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 10px}.rp-h b{font-size:1rem}
        .rp-cats{margin:0 0 14px;padding:14px 16px;border:1px solid #e3e8f1;border-radius:14px;background:#fff}
        .dark .rp-cats{background:rgba(255,255,255,.03);border-color:rgba(255,255,255,.1)}
        .rp-cats-h{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px;min-height:22px}
        .rp-cats-l{font-size:.8rem;font-weight:700;color:#475569;letter-spacing:.01em}
        .rp-cats-l small{font-weight:600;color:#8b97b0;margin-left:6px}
        .rp-cats-g{display:grid;grid-template-columns:repeat(auto-fill,minmax(168px,1fr));gap:8px}
        .rp-cat{display:flex;align-items:center;gap:9px;height:36px;padding:0 12px;border:1px solid #d9e0ec;border-radius:10px;background:#fff;font-size:.82rem;font-weight:600;line-height:1;cursor:pointer;transition:.15s;user-select:none;min-width:0}
        .rp-cat span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .rp-cat:hover{border-color:var(--akp-sky);background:#f7fafe}
        .rp-cat input{flex:none;width:16px;height:16px;accent-color:var(--akp-blue);margin:0}
        .rp-cat:has(input:checked){background:var(--akp-tint,#e8f1fa);border-color:var(--akp-blue);color:var(--akp-blue)}
        .dark .rp-cat{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.14)}
        .rp-cats-x{font-size:.78rem;font-weight:600;color:var(--akp-blue);background:none;border:0;cursor:pointer;padding:2px 4px}
        .rp-cats-x:hover{text-decoration:underline}
        .rp-prev{border-radius:14px;overflow:hidden;background:#eef2f9;box-shadow:0 14px 30px -18px rgba(16,38,74,.5);border:1px solid #dbe3f0}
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
    @php $snap = $this->snapshot(); $nh = $this->newHire(); @endphp
    @php
        $FONT = "font-family:Arial,Helvetica,sans-serif";
        $save = function (string $ref, string $file) use ($dl) { return $ref . $file . $dl; };
        $cardCss = 'background:#fff;border:1px solid #dbe3f0;border-radius:12px';
    @endphp
    {{-- ================= SLIDE 1: dashboard aset (16:9 · 1280×720 · JPG 2560×1440) ================= --}}
    <div class="rp-slide" x-init="$nextTick(() => { fit(); new ResizeObserver(() => fit()).observe($refs.box) })" x-data="{
            busy: false,
            fit() { const b = this.$refs.box, k = Math.min(1, b.clientWidth / 1280); this.$refs.wrap.style.transform = 'scale(' + k + ')'; b.style.height = (720 * k) + 'px'; },
            async save() {
                this.busy = true;
                try {
                    if (! window.html2canvas) await new Promise((ok, no) => { const s = document.createElement('script'); s.src = '{{ asset('vendor/html2canvas.min.js') }}'; s.onload = ok; s.onerror = no; document.head.appendChild(s); });
                    if (document.fonts && document.fonts.ready) await document.fonts.ready;
                    const c = await html2canvas(this.$refs.snap, { scale: 2, width: 1280, height: 720, windowWidth: 1280, backgroundColor: '#eef2f9', useCORS: true, logging: false, onclone: (d) => { d.querySelectorAll('[x-ref=snap] *').forEach(e => { e.style.boxShadow = 'none'; e.style.textOverflow = 'clip'; if (e.children.length === 0 && e.textContent.trim() && /xhtml/.test(e.namespaceURI)) { e.style.lineHeight = 'normal'; e.style.overflow = 'visible'; e.style.position = 'relative'; e.style.top = '-0.4em'; } }); d.querySelectorAll('[x-ref=wrap]').forEach(e => e.style.transform = 'none'); d.querySelectorAll('.rp-prev').forEach(e => { e.style.height = 'auto'; e.style.overflow = 'visible'; }); } });
                    const a = document.createElement('a');
                    a.download = 'dashboard-' + new Date().toISOString().slice(0, 10) + '.jpg';
                    a.href = c.toDataURL('image/jpeg', 0.95);
                    a.click();
                } catch (e) { alert('Gagal membuat gambar: ' + e); }
                this.busy = false;
            }
        }" style="margin-bottom:20px">
        <div class="rp-cats">
            @php $catList = \App\Models\Category::where('type','asset')->orderBy('name')->get(); @endphp
            <div class="rp-cats-h">
                <span class="rp-cats-l">Aset yang ditampilkan<small>{{ count($cats) ? count($cats) . ' dari ' . $catList->count() . ' dipilih' : 'semua kategori' }}</small></span>
                @if($cats)<button type="button" wire:click="$set('cats', [])" class="rp-cats-x">Tampilkan semua</button>@endif
            </div>
            <div class="rp-cats-g">
                @foreach($catList as $c)
                    <label class="rp-cat" title="{{ $c->name }}"><input type="checkbox" wire:model.live="cats" value="{{ $c->id }}"><span>{{ $c->name }}</span></label>
                @endforeach
            </div>
        </div>
        <div class="rp-h">
            <b>Dashboard untuk slide PPT (16:9 · ikuti filter Lokasi / Department di atas)</b>
            <button type="button" x-on:click="save()" x-bind:disabled="busy" class="rp-save">
                <span x-show="! busy">{!! $dl !!} Simpan JPG</span><span x-show="busy" x-cloak>Membuat gambar…</span>
            </button>
        </div>
        <div class="rp-prev" x-ref="box"><div x-ref="wrap" style="transform-origin:top left;width:1280px;height:720px"><div x-ref="snap" style="width:1280px;height:720px;overflow:hidden;background:#eef2f9;color:#0f1d3a;{{ $FONT }};line-height:1.2;display:flex;flex-direction:column;box-sizing:border-box">
            {{-- header --}}
            <div style="height:84px;flex:none;background:linear-gradient(120deg,#0b1a3a 0%,#183068 55%,#1f6fb5 100%);color:#fff;padding:0 32px;display:flex;align-items:center;gap:24px">
                <div style="flex:1;min-width:0">
                    <div style="font-size:27px;line-height:32px;font-weight:800;margin-top:2px;white-space:nowrap;overflow:hidden">{{ $snap['title'] }}</div>
                    <div style="font-size:12px;line-height:16px;color:#c9d7ee;white-space:nowrap;overflow:hidden">{{ count($snap['cats']) === 1 ? $snap['cats'][0] : (count($snap['cats']) ? count($snap['cats']) . ' kategori dipilih' : 'Semua kategori aset') }} · per {{ $snap['date'] }}</div>
                </div>
                @if(count($snap['cats']) > 1)
                    @php $chips = array_slice($snap['cats'], 0, 4); $moreCats = count($snap['cats']) - count($chips); @endphp
                    <div style="flex:none;max-width:560px;display:flex;flex-wrap:wrap;justify-content:flex-end;gap:6px">
                        @foreach($chips as $cn)<span style="display:inline-block;height:24px;line-height:24px;padding:0 12px;border-radius:12px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.28);font-size:12px;font-weight:700;white-space:nowrap">{{ \Illuminate\Support\Str::limit($cn, 22) }}</span>@endforeach
                        @if($moreCats > 0)<span style="display:inline-block;height:24px;line-height:24px;padding:0 12px;border-radius:12px;background:#29aae1;font-size:12px;font-weight:800;white-space:nowrap">+{{ $moreCats }}</span>@endif
                    </div>
                @endif
            </div>
            {{-- KPI --}}
            <div style="flex:none;display:flex;gap:12px;padding:14px 24px 0">
                @foreach([['Total Aset',$snap['total'],'unit aktif','#2f80ed'],['Terpakai',$snap['used'],$snap['util'].'% utilisasi','#27ae60'],['Spare',$snap['spare'],'siap dipakai','#f2b01e'],['Perbaikan',$snap['repair'],'dalam servis','#f2994a'],['Scrap',$snap['scrap'],'disposed','#d64545']] as [$lbl,$val,$sub,$col])
                    <div style="flex:1;height:88px;box-sizing:border-box;{{ $cardCss }};border-top:4px solid {{ $col }};display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center">
                        <div style="font-size:11px;line-height:14px;font-weight:800;letter-spacing:.08em;color:{{ $col }};text-transform:uppercase">{{ $lbl }}</div>
                        <div style="font-size:34px;line-height:40px;font-weight:800">{{ number_format($val) }}</div>
                        <div style="font-size:11px;line-height:14px;color:#6b7893;font-weight:700">{{ $sub }}</div>
                    </div>
                @endforeach
            </div>
            {{-- komposisi status (kiri) + rincian per kelas / model / kategori (kanan), mengisi sisa tinggi slide --}}
            @php
                $stSum = collect($snap['status'])->sum(1); $stTotal = max($stSum, 1); $circ = 2 * M_PI * 64; $off = 0;
                if ($snap['laptop']) { $tblTitle = 'RINCIAN PER KELAS LAPTOP'; $tblHead = 'Kelas'; $tbl = collect($snap['tierDetail'])->map(fn ($r) => $r + ['sub' => false]); }
                else { $tblTitle = 'RINCIAN PER ' . strtoupper($snap['groupLabel']); $tblHead = $snap['groupLabel']; $tbl = collect($snap['table']); }
                $valShort = $snap['value'] >= 1e9 ? 'Rp ' . rtrim(rtrim(number_format($snap['value'] / 1e9, 2, ',', '.'), '0'), ',') . ' M'
                    : ($snap['value'] >= 1e6 ? 'Rp ' . rtrim(rtrim(number_format($snap['value'] / 1e6, 1, ',', '.'), '0'), ',') . ' jt' : 'Rp ' . number_format($snap['value'], 0, ',', '.'));
            @endphp
            <div style="flex:1;min-height:0;display:flex;gap:12px;padding:12px 24px 0">
                <div style="width:300px;flex:none;box-sizing:border-box;{{ $cardCss }};padding:16px 20px;display:flex;flex-direction:column">
                    <div style="flex:none;font-size:14px;line-height:18px;font-weight:800">Komposisi Status</div>
                    <div style="flex:none;display:flex;justify-content:center;margin:10px 0 8px">
                        <svg width="164" height="164" viewBox="0 0 164 164">
                            <circle cx="82" cy="82" r="64" fill="none" stroke="#e6ebf5" stroke-width="20"/>
                            @foreach($snap['status'] as [$lbl,$n,$col])
                                @if($n > 0)
                                    @php $len = $n / $stTotal * $circ; @endphp
                                    <circle cx="82" cy="82" r="64" fill="none" stroke="{{ $col }}" stroke-width="20" stroke-dasharray="{{ max($len - 2, 0.5) }} {{ $circ }}" stroke-dashoffset="{{ -$off }}" transform="rotate(-90 82 82)"/>
                                    @php $off += $len; @endphp
                                @endif
                            @endforeach
                            <text x="82" y="90" text-anchor="middle" font-size="32" font-weight="800" fill="#0f1d3a" font-family="Arial">{{ $stSum }}</text>
                            <text x="82" y="108" text-anchor="middle" font-size="10" fill="#6b7893" font-family="Arial">termasuk scrap</text>
                        </svg>
                    </div>
                    <div style="flex:none">
                        @foreach($snap['status'] as [$lbl,$n,$col])
                            <div style="display:flex;align-items:center;height:26px;font-size:13px;{{ $loop->first ? '' : 'border-top:1px solid #f0f3f8' }};{{ $n > 0 ? '' : 'color:#a3adc2' }}"><span style="width:10px;height:10px;border-radius:5px;background:{{ $n > 0 ? $col : '#d5dbe7' }};flex:none;margin-right:8px"></span><span style="flex:1;line-height:16px">{{ $lbl }}</span><span style="width:44px;text-align:right;font-size:11px;line-height:16px;color:#8b97b0">{{ $n > 0 ? round($n / $stTotal * 100) . '%' : '' }}</span><b style="line-height:16px;min-width:34px;text-align:right;font-size:15px">{{ $n }}</b></div>
                        @endforeach
                    </div>
                    <div style="flex:1"></div>
                    <div style="flex:none;border-top:1px solid #e6eaf2;padding-top:12px">
                        <div style="display:flex;justify-content:space-between;align-items:baseline;font-size:12px;line-height:16px;color:#6b7893;font-weight:700"><span>Utilisasi</span><b style="font-size:16px;color:#0f1d3a">{{ $snap['util'] }}%</b></div>
                        <div style="height:8px;border-radius:4px;background:#eef2f9;overflow:hidden;margin:6px 0 12px"><div style="height:8px;border-radius:4px;background:#2f80ed;width:{{ min($snap['util'], 100) }}%"></div></div>
                        <div style="display:flex;justify-content:space-between;align-items:baseline;font-size:12px;line-height:16px;color:#6b7893;font-weight:700"><span>Nilai perolehan aktif</span><b style="font-size:16px;color:#0f1d3a">{{ $valShort }}</b></div>
                    </div>
                </div>
                <div style="flex:1;min-width:0;display:flex;flex-direction:column;{{ $cardCss }};overflow:hidden">
                    <div style="flex:none;height:30px;background:#243556;color:#fff;padding:0 20px;font-size:13px;font-weight:800;letter-spacing:.06em;display:flex;align-items:center;justify-content:space-between"><span>{{ $tblTitle }}</span><span style="font-size:11px;font-weight:700;letter-spacing:.04em;color:#b9c6e0">{{ $tbl->where('sub', false)->count() }} {{ strtoupper($tblHead) }}</span></div>
                    @php $dg = 'display:grid;grid-template-columns:minmax(0,1fr) 50px 60px 54px 72px 60px 150px;column-gap:10px;align-items:center;padding:0 20px'; $mxD = max($tbl->max('total') ?: 0, 1); @endphp
                    <div style="flex:none;{{ $dg }};height:24px;background:#dbe1f1;font-size:11px;font-weight:800;color:#33415c"><span>{{ $tblHead }}</span><span style="text-align:right">Total</span><span style="text-align:right">Dipakai</span><span style="text-align:right">Spare</span><span style="text-align:right">Perbaikan</span><span style="text-align:right">Lainnya</span><span>Komposisi</span></div>
                    <div style="flex:1;min-height:0;display:flex;flex-direction:column">
                    @forelse($tbl as $r)
                        @php $isSub = ! empty($r['sub']); @endphp
                        <div style="{{ $dg }};height:30px;flex:none;{{ $loop->first ? '' : 'border-top:1px solid ' . ($isSub ? '#f4f6fa' : '#e6eaf2') }};{{ $isSub ? 'background:#fafbfd;color:#4a5878' : '' }}">
                            <span style="font-size:12px;line-height:16px;font-weight:{{ $isSub ? 600 : 700 }};white-space:nowrap;overflow:hidden;text-overflow:ellipsis;{{ $isSub ? 'padding-left:18px' : '' }}" title="{{ $r['label'] }}">@if($isSub)<span style="color:#a3adc2">└ </span>@endif{{ $r['label'] }}</span>
                            <b style="text-align:right;font-size:{{ $isSub ? 12 : 13 }}px;line-height:16px">{{ $r['total'] }}</b>
                            <span style="text-align:right;font-size:12px;line-height:16px">{{ $r['used'] }}</span>
                            <span style="text-align:right;font-size:12px;line-height:16px;color:#1f8a4c;font-weight:700">{{ $r['spare'] }}</span>
                            <span style="text-align:right;font-size:12px;line-height:16px">{{ $r['repair'] }}</span>
                            <span style="text-align:right;font-size:12px;line-height:16px">{{ $r['other'] }}</span>
                            <div style="height:10px;border-radius:5px;background:#eef2f9;overflow:hidden"><div style="display:flex;height:10px;width:{{ $r['total'] / $mxD * 100 }}%">
                                @foreach([['used','#2f80ed'],['spare','#27ae60'],['repair','#f2994a'],['other','#b6c0d4']] as [$k,$c])@if($r[$k] > 0)<div style="height:10px;width:{{ $r[$k] / max($r['total'],1) * 100 }}%;background:{{ $c }}"></div>@endif @endforeach
                            </div></div>
                        </div>
                    @empty
                        <div style="padding:18px 20px;font-size:12px;color:#6b7893">Tidak ada aset.</div>
                    @endforelse
                    </div>
                    <div style="flex:none;height:26px;border-top:1px solid #e6eaf2;display:flex;align-items:center;gap:16px;padding:0 20px;font-size:11px;color:#6b7893;font-weight:700">
                        @foreach([['Dipakai','#2f80ed'],['Spare','#27ae60'],['Perbaikan','#f2994a'],['Lainnya (hilang)','#b6c0d4']] as [$l,$c])<span style="display:inline-flex;align-items:center;gap:6px"><i style="width:10px;height:10px;border-radius:2px;background:{{ $c }};display:inline-block"></i>{{ $l }}</span>@endforeach
                    </div>
                </div>
            </div>

            <div style="flex:none;height:26px;text-align:right;color:#8b97b0;font-size:10px;line-height:26px;padding:0 26px">SIMA · IT Asset &amp; Inventory Management</div>
        </div></div></div>
    </div>

    {{-- ================= SLIDE 2: plan laptop new hire (16:9 · 1280×720) ================= --}}
    <div class="rp-slide" x-init="$nextTick(() => { fit(); new ResizeObserver(() => fit()).observe($refs.box) })" x-data="{
            busy: false,
            fit() { const b = this.$refs.box, k = Math.min(1, b.clientWidth / 1280); this.$refs.wrap.style.transform = 'scale(' + k + ')'; b.style.height = (720 * k) + 'px'; },
            async save() {
                this.busy = true;
                try {
                    if (! window.html2canvas) await new Promise((ok, no) => { const s = document.createElement('script'); s.src = '{{ asset('vendor/html2canvas.min.js') }}'; s.onload = ok; s.onerror = no; document.head.appendChild(s); });
                    if (document.fonts && document.fonts.ready) await document.fonts.ready;
                    const c = await html2canvas(this.$refs.nh, { scale: 2, width: 1280, height: 720, windowWidth: 1280, backgroundColor: '#eef2f9', useCORS: true, logging: false, onclone: (d) => { d.querySelectorAll('[x-ref=nh] *').forEach(e => { e.style.boxShadow = 'none'; e.style.textOverflow = 'clip'; if (e.children.length === 0 && e.textContent.trim() && /xhtml/.test(e.namespaceURI)) { e.style.lineHeight = 'normal'; e.style.overflow = 'visible'; e.style.position = 'relative'; e.style.top = '-0.4em'; } }); d.querySelectorAll('[x-ref=wrap]').forEach(e => e.style.transform = 'none'); d.querySelectorAll('.rp-prev').forEach(e => { e.style.height = 'auto'; e.style.overflow = 'visible'; }); } });
                    const a = document.createElement('a');
                    a.download = 'plan-laptop-new-hire-' + new Date().toISOString().slice(0, 10) + '.jpg';
                    a.href = c.toDataURL('image/jpeg', 0.95);
                    a.click();
                } catch (e) { alert('Gagal membuat gambar: ' + e); }
                this.busy = false;
            }
        }" style="margin-bottom:20px">
        <div class="rp-h">
            <b>Dashboard slide: Plan Laptop New Hire (16:9 · dari Rencana Kedatangan)</b>
            <button type="button" x-on:click="save()" x-bind:disabled="busy" class="rp-save">
                <span x-show="! busy">{!! $dl !!} Simpan JPG</span><span x-show="busy" x-cloak>Membuat gambar…</span>
            </button>
        </div>
        @php $mxM = max($nh['byMonth']->max() ?: 0, 1); @endphp
        <div class="rp-prev" x-ref="box"><div x-ref="wrap" style="transform-origin:top left;width:1280px;height:720px"><div x-ref="nh" style="width:1280px;height:720px;overflow:hidden;background:#eef2f9;color:#0f1d3a;{{ $FONT }};line-height:1.2;display:flex;flex-direction:column;box-sizing:border-box">
            <div style="height:84px;flex:none;background:linear-gradient(120deg,#0b1a3a 0%,#183068 55%,#1f6fb5 100%);color:#fff;padding:0 32px;display:flex;flex-direction:column;justify-content:center">
                <div style="font-size:27px;line-height:32px;font-weight:800;margin-top:2px">PLAN LAPTOP NEW HIRE</div>
                <div style="font-size:12px;line-height:16px;color:#c9d7ee">{{ $nh['people'] }} karyawan baru dalam rencana · per {{ $nh['date'] }}</div>
            </div>
            <div style="flex:none;display:flex;gap:12px;padding:14px 24px 0">
                @foreach([['New Hire',$nh['people'],'rencana berjalan','#2f80ed'],['Laptop Dibutuhkan',$nh['need'],'unit dicadangkan','#6c5ce7'],['Siap',$nh['ready'],'sudah disiapkan','#27ae60'],['Belum Siap',max($nh['need'] - $nh['ready'], 0) + $nh['missing'],$nh['missing'].' belum ada laptop','#d64545'],['≤ 14 Hari',$nh['soon'],'segera tiba','#f2994a']] as [$lbl,$val,$sub,$col])
                    <div style="flex:1;height:88px;box-sizing:border-box;{{ $cardCss }};border-top:4px solid {{ $col }};display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center">
                        <div style="font-size:11px;line-height:14px;font-weight:800;letter-spacing:.06em;color:{{ $col }};text-transform:uppercase">{{ $lbl }}</div>
                        <div style="font-size:34px;line-height:40px;font-weight:800">{{ number_format($val) }}</div>
                        <div style="font-size:11px;line-height:14px;color:#6b7893;font-weight:700">{{ $sub }}</div>
                    </div>
                @endforeach
            </div>
            <div style="flex:1;min-height:0;display:flex;gap:12px;padding:12px 24px 0">
                <div style="flex:1;min-width:0;display:flex;flex-direction:column;{{ $cardCss }};overflow:hidden">
                    <div style="flex:none;height:32px;background:#243556;color:#fff;padding:0 18px;font-size:13px;font-weight:800;letter-spacing:.06em;display:flex;align-items:center">JADWAL KEDATANGAN &amp; KESIAPAN LAPTOP</div>
                    @php $grid = 'display:grid;grid-template-columns:104px 150px 150px minmax(0,1fr) 78px;column-gap:10px;align-items:center;padding:0 16px'; @endphp
                    <div style="flex:none;{{ $grid }};height:26px;background:#dbe1f1;font-size:11px;font-weight:800;color:#33415c"><span>Tiba</span><span>Nama</span><span>Dept / Posisi</span><span>Laptop</span><span style="text-align:center">Kesiapan</span></div>
                    <div style="flex:1;display:flex;flex-direction:column">
                    @forelse($nh['rows'] as $r)
                        @php $ok = $r['need'] > 0 && $r['ready'] >= $r['need']; $none = $r['need'] === 0; $col = $none ? '#d64545' : ($ok ? '#27ae60' : '#f2994a'); @endphp
                        <div style="{{ $grid }};height:38px;border-top:1px solid #edf0f6">
                            <div><div style="font-size:12px;line-height:15px;font-weight:700">{{ $r['date']->translatedFormat('d M Y') }}</div><div style="font-size:10px;line-height:13px;font-weight:700;color:{{ $r['days'] <= 7 ? '#d64545' : '#6b7893' }}">{{ $r['days'] < 0 ? 'lewat ' . abs($r['days']) . ' hari' : ($r['days'] === 0 ? 'hari ini' : $r['days'] . ' hari lagi') }}</div></div>
                            <div style="font-size:12px;line-height:15px;font-weight:700">{{ \Illuminate\Support\Str::limit($r['name'], 20) }}</div>
                            <div><div style="font-size:12px;line-height:15px">{{ \Illuminate\Support\Str::limit($r['dept'], 18) }}</div><div style="font-size:10px;line-height:13px;color:#6b7893">{{ \Illuminate\Support\Str::limit($r['position'], 22) }}</div></div>
                            <div style="font-size:11.5px;line-height:15px">@if($r['laptops'])<span>{{ \Illuminate\Support\Str::limit($r['laptops'][0], 46) }}</span>@if(count($r['laptops']) > 1)<span style="color:#6b7893"> +{{ count($r['laptops']) - 1 }}</span>@endif @else<b style="color:#d64545">Belum ada laptop</b>@endif</div>
                            <div style="text-align:center"><span style="display:inline-flex;align-items:center;justify-content:center;min-width:62px;height:20px;border-radius:10px;background:{{ $col }};color:#fff;font-weight:800;font-size:11px">{{ $none ? 'Kosong' : ($ok ? 'Siap' : $r['ready'] . ' / ' . $r['need']) }}</span></div>
                        </div>
                    @empty
                        <div style="padding:18px;text-align:center;color:#6b7893;font-size:12px">Belum ada rencana kedatangan yang berjalan.</div>
                    @endforelse
                    @if($nh['more'] > 0)<div style="padding:6px 16px;font-size:11px;color:#6b7893;border-top:1px solid #edf0f6">+ {{ $nh['more'] }} rencana lainnya</div>@endif
                    </div>
                </div>
            </div>
            <div style="flex:none;height:26px;text-align:right;color:#8b97b0;font-size:10px;line-height:26px;padding:0 26px;margin-top:6px">SIMA · IT Asset &amp; Inventory Management</div>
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
