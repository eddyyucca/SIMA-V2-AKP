<x-filament-panels::page>
    @php
        $dl = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" width="16" height="16" style="flex:none"><path d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>';
        $FONT = "font-family:Arial,Helvetica,sans-serif";
        $cardCss = 'background:#fff;border:1px solid #dbe3f0;border-radius:12px';
        $nh = $this->newHire();
    @endphp
    <style>
        .ap-f{display:flex;flex-wrap:wrap;gap:12px 14px;margin-bottom:18px;padding:14px 16px;border:1px solid var(--akp-line,#e2e8f1);border-radius:14px;background:#fff}
        .dark .ap-f{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.1)}
        .ap-f label{display:flex;flex-direction:column;gap:5px;font-size:.78rem;font-weight:600;color:#64748b;min-width:220px}
        .ap-f select{width:100%;height:38px;padding:0 10px;font-size:.875rem;font-weight:500;color:inherit;background:transparent;border:1px solid #d5dce8;border-radius:10px;transition:border-color .15s,box-shadow .15s}
        .ap-f select:focus{outline:0;border-color:var(--akp-sky);box-shadow:0 0 0 3px rgba(41,170,225,.22)}
        .ap-f .ap-hint{align-self:end;height:38px;display:flex;align-items:center;font-size:.78rem;color:#8b97b0;font-weight:500}
        .rp-save{white-space:nowrap;flex:none;display:inline-flex;align-items:center;gap:7px;background:linear-gradient(135deg,var(--akp-sky),var(--akp-blue));color:#fff;border-radius:10px;padding:8px 16px;font-weight:600;font-size:.85rem;box-shadow:0 8px 18px -8px rgba(31,111,181,.7);transition:.15s}
        .rp-save{flex-direction:row;min-width:150px;justify-content:center}.rp-save>span:not([style*='display: none']){display:inline-flex!important;flex-direction:row;align-items:center;gap:7px;white-space:nowrap}.rp-save:hover{transform:translateY(-1px)}.rp-save:disabled{opacity:.6;cursor:wait}
        .rp-h{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 10px}.rp-h b{font-size:1rem}
        .rp-prev{border-radius:14px;overflow:hidden;background:#eef2f9;box-shadow:0 14px 30px -18px rgba(16,38,74,.5);border:1px solid #dbe3f0}
    </style>
    <div class="ap-f">
        <label>Kategori laptop<select wire:model.live="category_id"><option value="">Otomatis (nama kategori mengandung "laptop")</option>@foreach(\App\Models\Category::where('type', 'asset')->orderBy('name')->get() as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
        <span class="ap-hint">Menentukan barang mana pada rencana yang dihitung sebagai laptop.</span>
    </div>
    <div class="rp-slide" x-init="$nextTick(() => { fit(); new ResizeObserver(() => fit()).observe($refs.box) })" x-data="{
            busy: false,
            fit() { const b = this.$refs.box, k = Math.min(1, b.clientWidth / 1280); this.$refs.wrap.style.transform = 'scale(' + k + ')'; b.style.height = (720 * k) + 'px'; },
            async save() {
                this.busy = true;
                try {
                    if (! window.html2canvas) await new Promise((ok, no) => { const s = document.createElement('script'); s.src = '{{ asset('vendor/html2canvas.min.js') }}'; s.onload = ok; s.onerror = no; document.head.appendChild(s); });
                    if (document.fonts && document.fonts.ready) await document.fonts.ready;
                    const c = await html2canvas(this.$refs.nh, { scale: 2, width: 1280, height: 720, windowWidth: 1280, backgroundColor: '#eef2f9', useCORS: true, logging: false, onclone: (d) => { d.querySelectorAll('[x-ref=nh] *').forEach(e => { e.style.boxShadow = 'none'; e.style.textOverflow = 'clip'; if (e.hasAttribute('data-pill')) { e.style.lineHeight = 'normal'; return; } if (e.children.length === 0 && e.textContent.trim() && /xhtml/.test(e.namespaceURI)) { e.style.lineHeight = 'normal'; e.style.overflow = 'visible'; e.style.position = 'relative'; e.style.top = '-0.4em'; } }); d.querySelectorAll('[x-ref=wrap]').forEach(e => e.style.transform = 'none'); d.querySelectorAll('.rp-prev').forEach(e => { e.style.height = 'auto'; e.style.overflow = 'visible'; }); } });
                    const a = document.createElement('a');
                    a.download = 'plan-laptop-new-hire-' + new Date().toISOString().slice(0, 10) + '.jpg';
                    a.href = c.toDataURL('image/jpeg', 0.95);
                    a.click();
                } catch (e) { alert('Gagal membuat gambar: ' + e); }
                this.busy = false;
            }
        }" style="margin-bottom:20px">
        <div class="rp-h">
            <b>Slide 16:9 · {{ $nh['people'] }} rencana berjalan</b>
            <button type="button" x-on:click="save()" x-bind:disabled="busy" class="rp-save">
                <span x-show="! busy">{!! $dl !!} Simpan JPG</span><span x-show="busy" x-cloak>Membuat gambar…</span>
            </button>
        </div>
        @php
            $pct = $nh['need'] > 0 ? (int) round($nh['ready'] / $nh['need'] * 100) : null;
            $circ = 2 * M_PI * 70;
            $off = 0;
            // badan slide 494px: judul tabel 32 + baris kepala 26 + baris data + keterangan warna 28
            $nR = $nh['rows']->count();
            $rowArea = 494 - 58 - 28 - ($nh['more'] > 0 ? 20 : 0);
            $rowH = $nR ? max(34, min(96, intdiv($rowArea, $nR))) : 38;
            $fs = $rowH >= 56 ? 14 : ($rowH >= 44 ? 13 : 12);
            $fsSub = $rowH >= 56 ? 12 : ($rowH >= 44 ? 11 : 10);
            $pillH = $rowH >= 56 ? 24 : 20;
            $warna = [['Siap', '#27ae60'], ['Disiapkan', '#f2994a'], ['Direncanakan', '#6b7893'], ['Tanpa laptop', '#d64545']];
        @endphp
        <div class="rp-prev" x-ref="box"><div x-ref="wrap" style="transform-origin:top left;width:1280px;height:720px"><div x-ref="nh" style="width:1280px;height:720px;overflow:hidden;background:#eef2f9;color:#0f1d3a;{{ $FONT }};line-height:1.2;display:flex;flex-direction:column;box-sizing:border-box">
            <div style="height:84px;flex:none;background:linear-gradient(120deg,#0b1a3a 0%,#183068 55%,#1f6fb5 100%);color:#fff;padding:0 32px;display:flex;flex-direction:column;justify-content:center">
                <div style="font-size:27px;line-height:32px;font-weight:800;margin-top:2px">PLAN LAPTOP NEW HIRE</div>
                <div style="font-size:12px;line-height:16px;color:#c9d7ee">{{ $nh['people'] }} karyawan baru dalam rencana · {{ $nh['ready'] }} dari {{ $nh['need'] }} unit laptop siap · per {{ $nh['date'] }}</div>
            </div>
            {{-- kartu KPI: satuan tidak pernah dicampur — tiga kartu pertama menghitung orang, tiga berikutnya menghitung unit laptop --}}
            <div style="flex:none;display:flex;gap:10px;padding:14px 24px 0">
                @foreach([
                    ['New Hire', $nh['people'], 'rencana berjalan', '#2f80ed'],
                    ['≤ 14 Hari', $nh['soon'], $nh['late'] > 0 ? $nh['late'] . ' lewat tanggal' : 'segera tiba', '#2d9cdb'],
                    ['Tanpa Laptop', $nh['missing'], 'karyawan belum dapat', '#d64545'],
                    ['Unit Dibutuhkan', $nh['need'], 'laptop dicadangkan', '#6c5ce7'],
                    ['Unit Siap', $nh['ready'], $pct === null ? 'belum ada unit' : $pct . '% dari kebutuhan', '#27ae60'],
                    ['Unit Belum Siap', $nh['pending'], 'masih diproses', '#f2994a'],
                ] as [$lbl,$val,$sub,$col])
                    <div style="flex:1;min-width:0;height:84px;box-sizing:border-box;{{ $cardCss }};border-top:4px solid {{ $col }};padding:8px 6px 0;text-align:center;overflow:hidden">
                        <div style="height:14px;font-size:10px;line-height:14px;font-weight:800;letter-spacing:.05em;color:{{ $col }};text-transform:uppercase;white-space:nowrap">{{ $lbl }}</div>
                        <div style="height:36px;font-size:30px;line-height:36px;font-weight:800">{{ number_format($val) }}</div>
                        <div style="height:14px;font-size:10px;line-height:14px;color:#6b7893;font-weight:700;white-space:nowrap">{{ $sub }}</div>
                    </div>
                @endforeach
            </div>
            <div style="flex:1;min-height:0;display:flex;gap:12px;padding:12px 24px 0">
                <div style="width:300px;flex:none;box-sizing:border-box;{{ $cardCss }};padding:16px 20px;display:flex;flex-direction:column">
                    <div style="flex:none;height:18px;font-size:14px;line-height:18px;font-weight:800">Kesiapan Unit Laptop</div>
                    {{-- isi dipusatkan tegak supaya sisa ruang terbagi rata, bukan menumpuk di bawah --}}
                    <div style="flex:1;min-height:0;display:flex;flex-direction:column;justify-content:center">
                    <div style="flex:none;display:flex;justify-content:center;margin-bottom:10px">
                        <svg width="190" height="190" viewBox="0 0 190 190">
                            <circle cx="95" cy="95" r="70" fill="none" stroke="#e6ebf5" stroke-width="22"/>
                            @foreach([[$nh['ready'], '#27ae60'], [$nh['pending'], '#f2994a']] as [$n,$c])
                                @if($n > 0)
                                    @php $len = $n / max($nh['need'], 1) * $circ; @endphp
                                    <circle cx="95" cy="95" r="70" fill="none" stroke="{{ $c }}" stroke-width="22" stroke-dasharray="{{ max($len - 2, 0.5) }} {{ $circ }}" stroke-dashoffset="{{ -$off }}" transform="rotate(-90 95 95)"/>
                                    @php $off += $len; @endphp
                                @endif
                            @endforeach
                            <text x="95" y="102" text-anchor="middle" font-size="40" font-weight="800" fill="#0f1d3a" font-family="Arial">{{ $pct === null ? '—' : $pct . '%' }}</text>
                            <text x="95" y="124" text-anchor="middle" font-size="11" fill="#6b7893" font-family="Arial">{{ $nh['ready'] }} dari {{ $nh['need'] }} unit</text>
                        </svg>
                    </div>
                    <div style="flex:none">
                        @foreach([['Siap', $nh['ready'], '#27ae60', 'unit'], ['Belum siap', $nh['pending'], '#f2994a', 'unit'], ['Tanpa laptop', $nh['missing'], '#d64545', 'karyawan']] as [$l,$n,$c,$u])
                            <div style="height:54px;box-sizing:border-box;{{ $loop->first ? '' : 'border-top:1px solid #f0f3f8' }};display:flex;align-items:center"><span style="width:11px;height:11px;border-radius:6px;background:{{ $c }};flex:none;margin-right:10px"></span><span style="flex:1;font-size:14px;line-height:18px">{{ $l }}</span><b style="font-size:16px;line-height:18px">{{ $n }}</b><span style="font-size:11px;line-height:18px;color:#6b7893;margin-left:6px;width:52px;text-align:left">{{ $u }}</span></div>
                        @endforeach
                    </div>
                    </div>
                </div>
                <div style="flex:1;min-width:0;box-sizing:border-box;display:flex;flex-direction:column;{{ $cardCss }};overflow:hidden">
                    <div style="flex:none;height:32px;background:#243556;color:#fff;padding:0 16px;font-size:13px;line-height:32px;font-weight:800;letter-spacing:.06em">JADWAL KEDATANGAN &amp; KESIAPAN LAPTOP</div>
                    @php $grid = 'display:grid;grid-template-columns:100px 160px 170px minmax(0,1fr) 112px;column-gap:12px;align-items:center;padding:0 16px'; @endphp
                    <div style="flex:none;{{ $grid }};height:26px;background:#dbe1f1;font-size:11px;font-weight:800;color:#33415c"><span>Tiba</span><span>Nama</span><span>Dept / Posisi</span><span>Laptop</span><span style="text-align:center">Status</span></div>
                    <div style="flex:1;display:flex;flex-direction:column">
                    @forelse($nh['rows'] as $r)
                        @php
                            $none = $r['need'] === 0;
                            $ok = ! $none && $r['ready'] >= $r['need'];
                            // kolom Status memakai status rencana apa adanya ("Siapkan" → Disiapkan); jumlah unit berdiri sendiri di kolom Unit
                            $st = $none ? 'Tanpa laptop' : ($ok ? 'Siap' : (\App\Models\ArrivalPlan::STATUSES[$r['statusKey']] ?? $r['statusKey']));
                            $col = $none ? '#d64545' : ($ok ? '#27ae60' : ($r['statusKey'] === 'prepared' ? '#f2994a' : '#6b7893'));
                        @endphp
                        <div style="{{ $grid }};height:{{ $rowH }}px;border-top:1px solid #edf0f6{{ $loop->index % 2 ? ';background:#fafbfe' : '' }}">
                            <div><div style="font-size:{{ $fs }}px;line-height:16px;font-weight:700">{{ $r['date']->translatedFormat('d M Y') }}</div><div style="font-size:{{ $fsSub }}px;line-height:14px;font-weight:700;color:{{ $r['days'] <= 7 ? '#d64545' : '#6b7893' }}">{{ $r['days'] < 0 ? 'lewat ' . abs($r['days']) . ' hari' : ($r['days'] === 0 ? 'hari ini' : $r['days'] . ' hari lagi') }}</div></div>
                            <div style="font-size:{{ $fs }}px;line-height:16px;font-weight:700;white-space:nowrap;overflow:hidden">{{ \Illuminate\Support\Str::limit($r['name'], 20) }}</div>
                            <div style="min-width:0"><div style="font-size:{{ $fs }}px;line-height:16px;white-space:nowrap;overflow:hidden">{{ \Illuminate\Support\Str::limit($r['dept'], 18) }}</div><div style="font-size:{{ $fsSub }}px;line-height:14px;color:#6b7893;white-space:nowrap;overflow:hidden">{{ \Illuminate\Support\Str::limit($r['position'], 20) }}</div></div>
                            <div style="font-size:{{ $fs - 0.5 }}px;line-height:16px;white-space:nowrap;overflow:hidden">@if($r['laptops'])<span>{{ \Illuminate\Support\Str::limit($r['laptops'][0], 44) }}</span>@if(count($r['laptops']) > 1)<span style="color:#6b7893"> +{{ count($r['laptops']) - 1 }}</span>@endif @else<b style="color:#d64545">Belum ada laptop</b>@endif</div>
                            {{-- data-pill: teks dipusatkan dengan line-height, bukan flex, dan dikecualikan dari penggeser teks di onclone (html2canvas menggambar teks lebih rendah) --}}
                            <div style="text-align:center"><span data-pill style="display:inline-block;box-sizing:border-box;min-width:84px;max-width:112px;height:{{ $pillH }}px;line-height:{{ $pillH }}px;padding:0 10px;border-radius:{{ $pillH / 2 }}px;background:{{ $col }};color:#fff;font-weight:800;font-size:{{ $fs - 2 }}px;letter-spacing:.02em;text-align:center;white-space:nowrap;overflow:hidden">{{ $st }}</span></div>
                        </div>
                    @empty
                        <div style="padding:18px;text-align:center;color:#6b7893;font-size:12px">Belum ada rencana kedatangan yang berjalan.</div>
                    @endforelse
                    @if($nh['more'] > 0)<div style="height:20px;padding:0 16px;font-size:11px;line-height:20px;color:#6b7893;border-top:1px solid #edf0f6">+ {{ $nh['more'] }} rencana lainnya</div>@endif
                    </div>
                    <div style="flex:none;height:28px;border-top:1px solid #e6eaf2;display:flex;align-items:center;gap:16px;padding:0 16px;font-size:11px;color:#6b7893;font-weight:700">
                        @foreach($warna as [$l,$c])<span style="display:inline-flex;align-items:center;gap:6px"><i style="width:10px;height:10px;border-radius:5px;background:{{ $c }};display:inline-block"></i><span>{{ $l }}</span></span>@endforeach
                    </div>
                </div>
            </div>
            <div style="flex:none;height:26px;text-align:right;color:#8b97b0;font-size:10px;line-height:26px;padding:0 26px;margin-top:6px">SIMA · IT Asset &amp; Inventory Management</div>
        </div></div></div>
    </div></x-filament-panels::page>
