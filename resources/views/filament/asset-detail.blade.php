<x-filament-panels::page>
    @php
        $a = $record->loadMissing(['category', 'employee.department', 'location', 'vendor']);
        $st = \App\Models\Asset::STATUSES; $cd = \App\Models\Asset::CONDITIONS;
        $money = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $card = 'background:var(--c-card,rgba(127,127,127,.08));border-radius:12px;padding:16px';
    @endphp
    @php
        $statusTone = ['available' => ['#15803d', '#dcfce7'], 'deployed' => ['#0b6aa2', '#e0f2fe'], 'repair' => ['#b45309', '#fef3c7'], 'borrowed' => ['#6d28d9', '#ede9fe'], 'lost' => ['#b91c1c', '#fee2e2'], 'disposed' => ['#475569', '#e2e8f0'], 'returned' => ['#475569', '#e2e8f0']];
        $condTone = ['good' => ['#15803d', '#dcfce7'], 'minor_damage' => ['#b45309', '#fef3c7'], 'major_damage' => ['#b91c1c', '#fee2e2']];
        [$stFg, $stBg] = $statusTone[$a->status] ?? ['#475569', '#e2e8f0'];
        [$cdFg, $cdBg] = $condTone[$a->condition] ?? ['#475569', '#e2e8f0'];
        $holder = $a->employee?->name ?? ($a->isPlacedAtLocation() ? 'Ditempatkan di lokasi (tanpa penerima)' : null);
        $docKind = function (string $path) {
            $n = strtolower(basename($path));
            return str_contains($n, 'invoice') ? 'Invoice' : (str_contains($n, 'garansi') || str_contains($n, 'warranty') ? 'Garansi' : 'Dokumen');
        };
        $docs = collect($a->documents ?? [])->filter()->values();
        $warrantyLeft = $a->warranty_until ? now()->startOfDay()->diffInDays($a->warranty_until->startOfDay(), false) : null;
    @endphp
    <style>
        .ad-top { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 16px; align-items: start; }
        .ad-top > * { min-width: 0; }
        .ad-top .ad-card { margin-bottom: 0; }
        .ad-col { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }
        .ad-head { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; margin-bottom: 14px; }
        .ad-head h3 { font-weight: 700; font-size: 1.15rem; line-height: 1.3; margin: 0; }
        .ad-sub { flex-basis: 100%; color: #64748b; font-size: .9rem; margin-top: -.35rem; }
        .ad-pill { display: inline-block; font-size: .72rem; font-weight: 700; padding: .15rem .6rem; border-radius: 999px; letter-spacing: .01em; }
        .ad-groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 18px 28px; }
        .ad-gc { display: grid; gap: 18px; align-content: start; }
        .ad-g h5 { font-size: .68rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #64748b; margin: 0 0 6px; padding-bottom: 5px; border-bottom: 1px solid rgba(127,127,127,.22); }
        .ad-g dl { display: grid; grid-template-columns: minmax(96px, 36%) minmax(0, 1fr); gap: 5px 10px; margin: 0; font-size: 14px; }
        .ad-g dt { color: #64748b; }
        .ad-g dd { margin: 0; overflow-wrap: anywhere; }
        .ad-spec { margin-top: 16px; }
        .ad-spec dl { grid-template-columns: minmax(96px, 22%) minmax(0, 1fr); }
        .ad-docs-h { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; margin-bottom: 8px; }
        .ad-docs-h h4 { font-weight: 700; margin: 0; }
        .ad-doc { display: flex; align-items: center; gap: .75rem; padding: .55rem 0; border-top: 1px solid rgba(127,127,127,.18); }
        .ad-doc:first-of-type { border-top: 0; }
        .ad-doc .ic { width: 1.25rem; height: 1.25rem; flex: none; color: #64748b; }
        .ad-doc-name { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 14px; }
        .ad-doc-kind { flex: none; font-size: .7rem; font-weight: 700; padding: .1rem .5rem; border-radius: 6px; background: rgba(41,170,225,.14); color: #0b6aa2; }
        .ad-doc a.ad-act { flex: none; font-size: 13px; font-weight: 600; color: #1f78b0; text-decoration: none; padding: .2rem .5rem; border-radius: 6px; }
        .ad-doc a.ad-act:hover { background: rgba(41,170,225,.12); }
        .ad-side { text-align: center; }
        .ad-side .ad-qr { display: inline-block; padding: 8px; background: #fff; border-radius: 10px; line-height: 0; }
        .ad-side .ad-tag { font-weight: 700; margin-top: 8px; letter-spacing: .02em; }
        .ad-side .ad-photo { width: 100%; max-height: 190px; object-fit: contain; margin-top: 12px; border-radius: 10px; background: rgba(127,127,127,.08); }
        /* seluruh isi halaman: satu tumpukan dengan jarak antar kartu yang sama */
        .ad-page { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }
        .ad-page > * { min-width: 0; }
        /* kartu riwayat & tabelnya */
        .ad-sec-h { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; margin-bottom: 10px; }
        .ad-sec-h h4 { font-weight: 700; margin: 0; }
        .ad-sec-h .ad-count { font-size: 12px; color: #64748b; white-space: nowrap; }
        .ad-scroll { overflow-x: auto; }
        .ad-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .ad-table th { text-align: left; font-size: 12px; font-weight: 600; color: #64748b; padding: 8px 12px; border-bottom: 1px solid rgba(127,127,127,.25); white-space: nowrap; }
        .ad-table td { padding: 10px 12px; border-bottom: 1px solid rgba(127,127,127,.12); vertical-align: top; line-height: 1.4; }
        .ad-table tbody tr:last-child td { border-bottom: 0; }
        .ad-table th:first-child, .ad-table td:first-child { padding-left: 0; }
        .ad-table th:last-child, .ad-table td:last-child { padding-right: 0; }
        .ad-table .nw { white-space: nowrap; }
        .ad-table .sub { display: block; font-size: 12px; color: #64748b; }
        .ad-table .empty { color: #64748b; padding: 14px 0; }
        .ad-table a { color: #1f78b0; font-weight: 600; text-decoration: none; }
        .ad-table a:hover { text-decoration: underline; }
        .ad-type { display: inline-block; font-size: 12px; font-weight: 600; padding: .1rem .55rem; border-radius: 999px; white-space: nowrap; }
        .ad-type.checkout { color: #0b6aa2; background: #e0f2fe; }
        .ad-type.checkin { color: #0f766e; background: #ccfbf1; }
        .ad-type.transfer { color: #6d28d9; background: #ede9fe; }
        .ad-list { font-size: 14px; list-style: disc; padding-left: 20px; margin: 0; }
        .ad-list .empty { list-style: none; margin-left: -20px; color: #64748b; }
        @media (max-width: 900px) { .ad-top { grid-template-columns: minmax(0, 1fr); } .ad-side { order: -1; } }
        @media (max-width: 480px) { .ad-g dl, .ad-spec dl { grid-template-columns: minmax(0, 1fr); gap: 0; } .ad-g dt { margin-top: 6px; } }
    </style>
    <div class="ad-page">
    <div class="ad-top">
        <div class="ad-col">
            <div class="ad-card" style="{{ $card }}">
                <div class="ad-head">
                    <h3>{{ $a->asset_tag }}</h3>
                    <span class="ad-pill" style="color:{{ $stFg }};background:{{ $stBg }}">{{ $st[$a->status] ?? $a->status }}</span>
                    <span class="ad-pill" style="color:{{ $cdFg }};background:{{ $cdBg }}">Kondisi: {{ $cd[$a->condition] ?? $a->condition }}</span>
                    <div class="ad-sub">{{ trim($a->brand . ' ' . $a->model) ?: '-' }}</div>
                </div>
                <div class="ad-groups">
                  <div class="ad-gc">
                    <div class="ad-g">
                        <h5>Identitas</h5>
                        <dl>
                            <dt>Kategori</dt><dd>{{ $a->category?->name ?? '-' }}</dd>
                            <dt>Name Asset</dt><dd>{{ $a->specName() ?? '-' }}</dd>
                            <dt>Serial</dt><dd>{{ $a->serial_number ?: '-' }}</dd>
                        </dl>
                    </div>
                    <div class="ad-g">
                        <h5>Penempatan</h5>
                        <dl>
                            <dt>Pemegang</dt><dd>@if($holder)<b>{{ $holder }}</b>@if($a->employee?->department?->name) <span style="color:#64748b">({{ $a->employee->department->name }})</span>@endif @else - @endif</dd>
                            <dt>Lokasi</dt><dd>{{ $a->location?->name ?? '-' }}</dd>
                        </dl>
                    </div>
                  </div>
                  <div class="ad-gc">
                    <div class="ad-g">
                        <h5>Pembelian</h5>
                        <dl>
                            <dt>Tgl beli</dt><dd>{{ $a->purchase_date?->format('d/m/Y') ?? '-' }}</dd>
                            <dt>Harga</dt><dd>{{ $money($a->purchase_price) }}</dd>
                            <dt>Vendor</dt><dd>{{ $a->vendor?->name ?? '-' }}</dd>
                            <dt>No. PO/PR</dt><dd>{{ $a->po_pr_no ?: '-' }}</dd>
                            <dt>Garansi s/d</dt><dd>{{ $a->warranty_until?->format('d/m/Y') ?? '-' }}@if($warrantyLeft !== null) <span style="font-size:.75rem;font-weight:700;color:{{ $warrantyLeft < 0 ? '#b91c1c' : ($warrantyLeft <= 60 ? '#b45309' : '#15803d') }}">· {{ $warrantyLeft < 0 ? 'sudah habis' : ($warrantyLeft === 0 ? 'berakhir hari ini' : $warrantyLeft . ' hari lagi') }}</span>@endif</dd>
                        </dl>
                    </div>
                  </div>
                </div>
                @php $specRows = collect(\App\Models\Asset::specFields())->except('name')->filter(fn ($f, $key) => ! empty($a->spec_data[$key] ?? null)); @endphp
                @if($specRows->isNotEmpty() || $a->specs)
                    <div class="ad-g ad-spec">
                        <h5>Spesifikasi</h5>
                        @if($specRows->isNotEmpty())
                            <dl>@foreach($specRows as $key => $f)<dt>{{ $f[0] }}</dt><dd>{{ $a->spec_data[$key] }}</dd>@endforeach</dl>
                        @endif
                        @if($a->specs)<pre style="white-space:pre-wrap;font-size:12px;margin:8px 0 0;color:#64748b;font-family:inherit">{{ $a->specs }}</pre>@endif
                    </div>
                @endif
            </div>

            <div class="ad-card" style="{{ $card }}">
                <div class="ad-docs-h">
                    <h4>Dokumen aset</h4>
                    <span style="font-size:12px;color:#64748b">{{ $docs->isEmpty() ? 'Invoice, garansi' : $docs->count() . ' file' }}</span>
                </div>
                @forelse($docs as $doc)
                    @php $url = \Illuminate\Support\Facades\Storage::disk('public')->url($doc); @endphp
                    <div class="ad-doc">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                        <span class="ad-doc-name" title="{{ basename($doc) }}">{{ basename($doc) }}</span>
                        <span class="ad-doc-kind">{{ $docKind($doc) }}</span>
                        <a class="ad-act" href="{{ $url }}" target="_blank" rel="noopener">Lihat</a>
                        <a class="ad-act" href="{{ $url }}" download>Unduh</a>
                    </div>
                @empty
                    <p style="font-size:13px;color:#64748b;margin:0">Belum ada dokumen. Unggah invoice atau garansi lewat tombol <b>Ubah</b>.</p>
                @endforelse
            </div>
        </div>

        <aside class="ad-card ad-side" style="{{ $card }}">
            <div class="ad-qr">{!! SimpleSoftwareIO\QrCode\Facades\QrCode::size(170)->margin(0)->generate(\App\Services\LabelService::qrPayload($a->asset_tag)) !!}</div>
            <div class="ad-tag">{{ $a->asset_tag }}</div>
            @if($a->displayPhoto())<img class="ad-photo" src="{{ \App\Support\Thumb::url($a->displayPhoto(), 480) }}" loading="lazy" decoding="async" alt="Foto {{ $a->asset_tag }}">@endif
        </aside>
    </div>

    @if($a->ownership === 'rental')
        @php
            $left = $a->rental_days_left;
            $months = ($a->rental_start && $a->rental_end) ? max(1, (int) round($a->rental_start->diffInMonths($a->rental_end))) : 0;
            $leftColor = $a->status === 'returned' ? '#888' : ($left < 0 ? '#dc2626' : ($left <= 30 ? '#1f78b0' : '#16a34a'));
        @endphp
        <div style="{{ $card }};border-left:4px solid #8b5cf6">
            <h4 style="font-weight:700;margin-bottom:8px">Aset Sewa (Rental)</h4>
            <table style="width:100%;font-size:14px">
                <tr><td style="color:#888;width:35%">Penyedia sewa</td><td>{{ $a->vendor?->name ?? '-' }}</td></tr>
                <tr><td style="color:#888">No. kontrak</td><td>{{ $a->rental_contract_no ?: '-' }}</td></tr>
                <tr><td style="color:#888">Masa sewa</td><td>{{ $a->rental_start?->format('d/m/Y') }} – {{ $a->rental_end?->format('d/m/Y') }} ({{ $months }} bulan)</td></tr>
                <tr><td style="color:#888">Sisa waktu</td><td style="color:{{ $leftColor }};font-weight:700">
                    @if($a->status === 'returned') Sudah dikembalikan @elseif($left < 0) Lewat jatuh tempo {{ abs($left) }} hari @else {{ $left }} hari lagi @endif</td></tr>
                <tr><td style="color:#888">Biaya per bulan</td><td>{{ $money($a->rental_monthly_cost) }}</td></tr>
                <tr><td style="color:#888">Total kontrak</td><td>{{ $money($a->rental_monthly_cost * $months) }}</td></tr>
                <tr><td style="color:#888">Deposit</td><td>{{ $money($a->rental_deposit) }}</td></tr>
                <tr><td style="color:#888">Status kontrak</td><td><b style="color:{{ $leftColor }}">{{ $a->rental_contract_status }}</b></td></tr>
                @if($a->status === 'returned')
                    <tr><td style="color:#888">Dikembalikan pada</td><td><b>{{ $a->returned_at?->format('d/m/Y') }}</b> — {{ $a->return_notes ?: '-' }}</td></tr>
                @endif
            </table>
            @php $contracts = $a->rentalContracts()->with('uploader')->get(); @endphp
            @foreach($a->setRelation('rentalContracts', $contracts)->currentContracts() as $rows)
                <h5 style="font-weight:700;margin:14px 0 4px">{{ $rows[0]->label }}
                    @if($rows->isNotEmpty())<span style="font-size:12px;font-weight:700;color:{{ $rows[0]->isActive() ? '#16a34a' : '#dc2626' }}">· {{ $rows[0]->statusLabel() }}</span>@endif
                </h5>
                <table style="width:100%;font-size:13px">
                    @forelse($rows as $c)
                        <tr>
                            <td>{{ \App\Models\RentalContract::KINDS[$c->kind] ?? $c->kind }}@if($c->contract_no) · {{ $c->contract_no }}@endif<br>
                                <span style="color:#888">{{ $c->start_date->format('d/m/Y') }} – {{ $c->end_date->format('d/m/Y') }}{{ $c->note ? ' · ' . $c->note : '' }}</span></td>
                            <td style="color:{{ $c->isActive() ? '#16a34a' : '#dc2626' }};font-weight:600">{{ $c->statusLabel() }}</td>
                            <td style="white-space:nowrap;text-align:right"><a href="{{ route('contract.view', $c) }}" target="_blank" style="color:#1f78b0;font-weight:600">Lihat</a> · <a href="{{ route('contract.download', $c) }}" style="color:#1f78b0;font-weight:600">Unduh</a></td>
                        </tr>
                    @empty
                        <tr><td style="color:#888">-</td></tr>
                    @endforelse
                </table>
            @endforeach
            @if($contracts->isEmpty())<p style="font-size:13px;color:#888;margin-top:12px">Belum ada berkas kontrak. Gunakan tombol Lainnya → Upload Kontrak Sewa.</p>@endif
        </div>
    @endif

    @php $res = $a->loadMissing('reservationItem.plan')->reservationItem; @endphp
    @if($res?->plan)
        <div style="{{ $card }};border-left:4px solid #29aae1">
            <h4 style="font-weight:700;margin-bottom:4px">Dicadangkan untuk rencana kedatangan</h4>
            <p style="font-size:14px">Karyawan <b>{{ $res->plan->name }}</b> — tiba {{ $res->plan->arrival_date->format('d/m/Y') }} di {{ $res->plan->location?->name ?? '-' }}
                (<a href="{{ \App\Filament\Resources\ArrivalPlans\ArrivalPlanResource::getUrl('view', ['record' => $res->plan]) }}" style="color:#1f78b0">{{ $res->plan->plan_no }}</a>).
                Status barang: <b>{{ \App\Models\ArrivalPlan::ITEM_STATUSES[$res->status] }}</b>. Aset ini tidak bisa diserahkan ke orang lain sampai rencana selesai atau dibatalkan.</p>
        </div>
    @endif

    @include('filament.depreciation-card', ['a' => $a, 'card' => $card])

    @if($a->children->isNotEmpty() || $a->parent)
    <div style="{{ $card }}">
        <h4 style="font-weight:700;margin-bottom:6px">@if($a->parent)Terpasang di @else RAM / HDD / SSD terpasang <span style="font-weight:400;font-size:12px;color:#888">(aset sendiri; spesifikasi di atas mengikuti)</span>@endif</h4>
        @if($a->parent)
            <a href="{{ \App\Filament\Resources\Assets\AssetResource::getUrl('view', ['record' => $a->parent]) }}" style="color:#1f78b0;font-weight:600">{{ $a->parent->asset_tag }}</a> — {{ $a->parent->brand }} {{ $a->parent->model }}@if($a->installed_at) <span style="color:#888;font-size:12px">· sejak {{ $a->installed_at->format('d/m/Y') }}</span>@endif
        @else
        <ul style="font-size:14px;list-style:disc;padding-left:20px">
            @foreach($a->children as $ch)
                <li><a href="{{ \App\Filament\Resources\Assets\AssetResource::getUrl('view', ['record' => $ch]) }}" style="color:#1f78b0;font-weight:600">{{ $ch->asset_tag }}</a> — {{ \App\Filament\Support\PartOptions::describe($ch) }}@if($ch->installed_at) <span style="color:#888;font-size:12px">· dipasang {{ $ch->installed_at->format('d/m/Y') }}</span>@endif</li>
            @endforeach
        </ul>
        @endif
    </div>
    @endif

    <div style="{{ $card }}">
        @php
            $bastNow = app(\App\Services\AssetService::class)->currentHolderBast($a);
            $parts = $a->installedComponentsDetailed();
            $accs = $a->attachedAccessories();
        @endphp
        <div class="ad-sec-h"><h4>Kelengkapan aset</h4><span class="ad-count">Komponen terpasang &amp; accessories · tampil di BAST pemegang · {{ $parts->count() + $accs->count() }} item</span></div>
        <ul style="font-size:14px;list-style:disc;padding-left:20px">
            @foreach($parts as $c)
                <li>{{ $c['component']?->name }} × {{ rtrim(rtrim(number_format($c['qty'], 2), '0'), '.') }} <span class="ad-type checkout" style="font-size:11px">Komponen</span>
                    <span style="color:#888;font-size:12px">@if($c['installed_at']) · dipasang {{ $c['installed_at']->format('d/m/Y') }}@endif @if($c['po']) · PO {{ $c['po'] }}@endif @if($c['cost'] > 0) · Rp {{ number_format($c['cost'], 0, ',', '.') }}@endif</span>
                    @if($c['doc'])<a href="{{ route('accessory-bast.view', $c['doc']) }}" target="_blank" style="color:#1f78b0;font-size:12px"> · {{ $c['doc']->bast_number }}</a>@endif</li>
            @endforeach
            @foreach($accs as $r)
                <li>{{ $r['accessory']->name }}@if($r['accessory']->brand_model) <span style="color:#64748b">({{ $r['accessory']->brand_model }})</span>@endif × {{ $r['qty'] }} <span class="ad-type transfer" style="font-size:11px">Accessories</span>
                    <span style="color:#888;font-size:12px">@if($r['added_at']) · ditambahkan {{ $r['added_at']->format('d/m/Y') }}@endif</span></li>
            @endforeach
            @if($parts->isEmpty() && $accs->isEmpty())<li style="list-style:none;color:#888">Belum ada. Gunakan Lainnya → Pasang Komponen / Tambah Accessories.</li>@endif
        </ul>
        @if($bastNow)<p style="font-size:12px;color:#888;margin-top:6px">BAST pemegang: <a href="{{ route('bast.view', $bastNow) }}" target="_blank" style="color:#1f78b0">{{ $bastNow->bast_number }}</a> — kelengkapan per {{ $bastNow->equipmentAsOf()->format('d/m/Y') }}@if(app(\App\Services\AssetService::class)->equipmentOutdated($a)) <b style="color:#d97706">(belum memuat kelengkapan terbaru)</b>@endif</p>@endif
    </div>

    @php
        $installs = $a->handoverDocs()->where('type', 'install')->with(['items.stockable', 'employee', 'pic', 'creator', 'asset', 'files'])->get();
        $canUpload = auth()->user()->can('manage inventory');
        $moves = $a->assignments()->with(['from', 'to', 'fromLocation', 'location', 'bastFiles', 'creator'])->get();
        $repairs = $a->repairs;
        $seats = \App\Models\LicenseSeat::with('license')->where('asset_id', $a->id)->whereNull('revoked_at')->get();
        $usage = \App\Models\StockMovement::with('stockable')->where('asset_id', $a->id)->where('stockable_type', \App\Models\Consumable::class)->where('type', 'out')->latest('moved_at')->get();
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
        $repairSt = ['reported' => 'Dilaporkan', 'in_progress' => 'Diproses', 'done' => 'Selesai'];
    @endphp

    <div style="{{ $card }}">
        <div class="ad-sec-h"><h4>Riwayat pemegang</h4><span class="ad-count">Serah terima, mutasi, pengembalian · {{ $moves->count() }} catatan</span></div>
        <div class="ad-scroll">
        <table class="ad-table" style="min-width:760px">
            <thead><tr><th>Tanggal</th><th>Jenis</th><th>Dari</th><th>Kepada</th><th>Kondisi</th><th>Catatan</th><th>Dokumen BAST</th></tr></thead>
            <tbody>
            @forelse($moves as $as)
                <tr>
                    <td class="nw">{{ $as->assigned_at->format('d/m/Y') }}<span class="sub">{{ $as->assigned_at->format('H:i') }}</span></td>
                    <td><span class="ad-type {{ $as->type }}">{{ \App\Models\AssetAssignment::TYPES[$as->type] }}</span></td>
                    <td>{{ $as->originName() }}</td>
                    <td>{{ $as->destinationName() }}</td>
                    <td class="nw">{{ $cd[$as->condition] ?? $as->condition }}</td>
                    <td>{{ $as->notes ?: '-' }}@if($as->creator)<span class="sub">Dicatat {{ $as->creator->name }}</span>@endif</td>
                    <td>
                        @if($as->hasDocument())
                            <span class="nw">{{ $as->bast_number }}</span>
                            <span class="sub nw"><a href="{{ route('bast.view', $as) }}" target="_blank" rel="noopener">Lihat</a> · <a href="{{ route('bast.download', $as) }}">Unduh</a>@foreach($as->bastFiles as $bf) · <a href="{{ route('bast.file', $bf) }}" target="_blank" rel="noopener">Scan TTD{{ $as->bastFiles->count() > 1 ? ' ' . $loop->iteration : '' }}</a>@endforeach</span>
                        @else
                            <span class="sub">Tanpa BAST</span>
                        @endif
                    </td>
                </tr>
            @empty<tr><td colspan="7" class="empty">Belum ada riwayat pemegang</td></tr>@endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div style="{{ $card }}">
        <div class="ad-sec-h"><h4>Riwayat pemasangan komponen</h4><span class="ad-count">Upgrade / perbaikan · {{ $installs->count() }} catatan</span></div>
        <div class="ad-scroll">
        <table class="ad-table" style="min-width:760px">
            <thead><tr><th>Tanggal</th><th>Dokumen</th><th>Alasan</th><th>Komponen</th><th>Pemegang saat itu</th><th>Dikerjakan</th><th>TTD</th></tr></thead>
            <tbody>
            @forelse($installs as $ih)
                <tr>
                    <td class="nw">{{ $ih->handed_at->format('d/m/Y') }}</td>
                    <td class="nw"><a href="{{ route('accessory-bast.view', $ih) }}" target="_blank" rel="noopener">{{ $ih->bast_number }}</a></td>
                    <td>{{ $ih->reason ?: '-' }}</td>
                    <td>{{ $ih->itemsSummary() }}@if($ih->asset && $ih->asset_id !== $a->id)<span class="sub">Perangkat: {{ $ih->asset->asset_tag }}</span>@endif @foreach(($ih->meta['spec_changes'] ?? []) as $sc)<span class="sub">{{ $sc['label'] }}: {{ $sc['from'] ?: '-' }} → {{ $sc['to'] }}</span>@endforeach</td>
                    <td>{{ $ih->employee?->name ?? 'Belum ada pemegang' }}@if($ih->pic)<span class="sub">Peminta: {{ $ih->pic->name }}</span>@endif</td>
                    <td>{{ $ih->creator?->name ?? '-' }}</td>
                    <td class="nw">@if($ih->files->isNotEmpty())<span style="color:#059669;font-weight:600">TTD ✓</span><span class="sub">@foreach($ih->files as $hf)@if(! $loop->first) · @endif<a href="{{ route('accessory-bast.file', $hf) }}" target="_blank" rel="noopener">Lihat{{ $ih->files->count() > 1 ? ' ' . $loop->iteration : '' }}</a>@endforeach</span>@else<span style="color:#d97706;font-weight:600">Belum TTD</span>@if($canUpload)<span class="sub"><a href="#" wire:click.prevent="mountAction('bast_upload', { doc: 'h{{ $ih->id }}' })">Upload</a></span>@endif @endif</td>
                </tr>
            @empty<tr><td colspan="7" class="empty">Belum ada pemasangan komponen</td></tr>@endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div style="{{ $card }}">
        <div class="ad-sec-h"><h4>Riwayat perbaikan</h4><span class="ad-count">{{ $repairs->count() }} catatan</span></div>
        <div class="ad-scroll">
        <table class="ad-table" style="min-width:640px">
            <thead><tr><th>Tanggal</th><th>Kerusakan</th><th>Tindakan</th><th style="text-align:right">Biaya</th><th>Garansi</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($repairs as $r)
                <tr>
                    <td class="nw">{{ $r->reported_at->format('d/m/Y') }}</td>
                    <td>{{ $r->issue }}</td>
                    <td>{{ $r->action ?: '-' }}</td>
                    <td class="nw" style="text-align:right">{{ $money($r->cost) }}</td>
                    <td class="nw">{{ $r->warranty_claim ? 'Klaim' : '-' }}</td>
                    <td class="nw">{{ $repairSt[$r->status] ?? $r->status }}</td>
                </tr>
            @empty<tr><td colspan="6" class="empty">Belum ada perbaikan</td></tr>@endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
        <div style="{{ $card }}">
            <div class="ad-sec-h"><h4>Lisensi pada aset ini</h4><span class="ad-count">{{ $seats->count() }} aktif</span></div>
            <ul class="ad-list">
                @forelse($seats as $s)
                    <li>{{ $s->license?->name }} <span style="color:#64748b;font-size:12px">· sejak {{ $s->assigned_at->format('d/m/Y') }}</span></li>
                @empty<li class="empty">Belum ada</li>@endforelse
            </ul>
        </div>
        <div style="{{ $card }}">
            <div class="ad-sec-h"><h4>Pemakaian consumable</h4><span class="ad-count">{{ $usage->count() }} catatan</span></div>
            <ul class="ad-list">
                @forelse($usage as $m)
                    <li>{{ $m->stockable?->name }} × {{ $qty($m->qty) }} <span style="color:#64748b;font-size:12px">· {{ $m->moved_at->format('d/m/Y') }}</span></li>
                @empty<li class="empty">Belum ada</li>@endforelse
            </ul>
        </div>
    </div>
    @php
        $hb = $a->agentHeartbeat; $tokenActive = $a->agentTokens()->whereNull('revoked_at')->exists();
    @endphp
    @if ($hb || $tokenActive)
        @php
            $alerts = app(\App\Services\AgentAlertRules::class)->evaluate($a, $hb, app(\App\Services\AgentUpdateManifest::class)->latestVersion());
            $gb = fn ($b) => $b ? number_format($b / 1073741824, 1, ',', '.') . ' GB' : '-';
            $stLabel = ['online' => 'Online', 'offline' => 'Offline', 'never_reported' => 'Belum pernah lapor'][$a->agent_status] ?? $a->agent_status;
        @endphp
        <div style="{{ $card }}">
            @include('filament.agent.token-box', ['asset' => $a])
            <h3 style="font-weight:700;font-size:1.1rem;margin-bottom:8px">Perangkat (Agent) - <span style="color:{{ $a->agent_status === 'online' ? '#16a34a' : '#d64545' }}">{{ $stLabel }}</span></h3>
            <table style="width:100%;font-size:14px">
                <tr><td style="color:#888;width:30%">Laporan terakhir</td><td>{{ $a->agent_last_seen?->format('d/m/Y H:i') ?? '-' }} {{ $a->agent_last_seen ? '(' . $a->agent_last_seen->diffForHumans() . ')' : '' }}</td></tr>
                @if ($hb)
                    <tr><td style="color:#888">Hostname / IP</td><td>{{ $hb->hostname ?: '-' }} / {{ $hb->ip_address ?: '-' }}</td></tr>
                    <tr><td style="color:#888">OS</td><td>{{ $hb->os_version ?: '-' }} {{ $hb->os_build }}</td></tr>
                    <tr><td style="color:#888">CPU / RAM</td><td>{{ $hb->cpu ?: '-' }} / {{ $gb($hb->ram_total_bytes) }}</td></tr>
                    <tr><td style="color:#888">VGA</td><td>{{ collect($hb->gpus ?? [])->map(fn ($g) => $g['name'] . (! empty($g['vram_bytes']) ? ' (' . $gb($g['vram_bytes']) . ')' : ''))->implode(', ') ?: '-' }}</td></tr>
                    <tr><td style="color:#888">Disk bebas / total</td><td>{{ $gb($hb->disk_free_bytes) }} / {{ $gb($hb->disk_total_bytes) }}</td></tr>
                    <tr><td style="color:#888">BitLocker / Defender</td><td>{{ $hb->bitlocker_status ?: '-' }} / {{ $hb->defender_enabled === null ? '-' : ($hb->defender_enabled ? 'aktif' : 'nonaktif') }}</td></tr>
                    <tr><td style="color:#888">Versi agent</td><td>{{ $hb->agent_version ?: '-' }}</td></tr>
                @endif
                <tr><td style="color:#888">Token agent</td><td>{{ $tokenActive ? 'Aktif' : 'Tidak ada' }}</td></tr>
            </table>
            @if ($alerts)
                <div style="margin-top:8px;font-size:13px">
                    @foreach ($alerts as $al)
                        <div style="color:{{ $al['severity'] === 'critical' ? '#d64545' : ($al['severity'] === 'warning' ? '#d9a02b' : '#888') }}">&bull; {{ trans('agent.alert_' . $al['code'], $al['params']) }}</div>
                    @endforeach
                </div>
            @endif
            @php $cmds = $a->agentCommands()->limit(5)->get(); @endphp
            @if ($cmds->isNotEmpty())
                <div style="margin-top:10px;font-size:13px"><b>Perintah terakhir</b>
                    @foreach ($cmds as $c)
                        <div>{{ $c->requested_at?->format('d/m H:i') }} - {{ str($c->type)->replace('_', ' ') }}: <b>{{ $c->status }}</b>{{ $c->result ? ' - ' . \Illuminate\Support\Str::limit($c->result, 80) : '' }}</div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
    </div>
</x-filament-panels::page>
