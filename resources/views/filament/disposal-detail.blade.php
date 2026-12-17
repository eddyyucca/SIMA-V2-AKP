@php
    /** @var \App\Models\Disposal $d */
    $a = $d->asset;
    $dep = app(\App\Services\DepreciationService::class);
    $money = fn ($v) => $v === null ? '-' : 'Rp ' . number_format((float) $v, 0, ',', '.');
    $status = \App\Filament\Resources\Disposals\DisposalResource::STATUS;
    $tone = ['pending' => ['#b45309', '#fef3c7'], 'approved' => ['#15803d', '#dcfce7'], 'rejected' => ['#b91c1c', '#fee2e2']][$d->status] ?? ['#475569', '#e2e8f0'];
    $book = $d->status === 'approved' && $a ? $dep->bookValueAtRetirement($a) : ($a ? $dep->bookValue($a, now()) : null);
    $gain = \App\Filament\Resources\Disposals\DisposalResource::gainLoss($d);
    $prevEmp = $d->prev_employee_id ? \App\Models\Employee::find($d->prev_employee_id) : null;
@endphp
<style>
    .dd-head { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; margin-bottom: 16px; }
    .dd-head .tag { font-weight: 700; font-size: 1.05rem; }
    .dd-head .sub { flex-basis: 100%; color: #64748b; font-size: 13px; margin-top: -.3rem; }
    .dd-pill { display: inline-block; font-size: .72rem; font-weight: 700; padding: .15rem .6rem; border-radius: 999px; }
    .dd-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 18px 28px; }
    .dd-g h5 { font-size: .68rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #64748b; margin: 0 0 6px; padding-bottom: 5px; border-bottom: 1px solid rgba(127,127,127,.22); }
    .dd-g dl { display: grid; grid-template-columns: minmax(110px, 40%) minmax(0, 1fr); gap: 6px 10px; margin: 0; font-size: 14px; }
    .dd-g dt { color: #64748b; }
    .dd-g dd { margin: 0; overflow-wrap: anywhere; }
    .dd-reason { margin-top: 18px; }
    .dd-reason p { margin: 0; font-size: 14px; white-space: pre-wrap; line-height: 1.5; }
    .dd-g a { color: #1f78b0; font-weight: 600; text-decoration: none; }
    .dd-g a:hover { text-decoration: underline; }
    @media (max-width: 480px) { .dd-g dl { grid-template-columns: minmax(0, 1fr); gap: 0; } .dd-g dt { margin-top: 6px; } }
</style>
<div>
    <div class="dd-head">
        @if($a)
            <a class="tag" href="{{ \App\Filament\Resources\Assets\AssetResource::getUrl('view', ['record' => $a]) }}" style="color:#1f78b0;text-decoration:none">{{ $a->asset_tag }}</a>
        @else
            <span class="tag">Aset tidak ditemukan</span>
        @endif
        <span class="dd-pill" style="color:{{ $tone[0] }};background:{{ $tone[1] }}">{{ $status[$d->status] ?? $d->status }}</span>
        @if($d->method)<span class="dd-pill" style="color:#475569;background:#e2e8f0">{{ \App\Models\Disposal::METHODS[$d->method] ?? $d->method }}</span>@endif
        @if($a)<div class="sub">{{ trim($a->brand . ' ' . $a->model) ?: '-' }} · {{ $a->category?->name ?? 'Tanpa kategori' }}</div>@endif
    </div>

    <div class="dd-grid">
        <div class="dd-g">
            <h5>Aset</h5>
            <dl>
                <dt>SN</dt><dd>{{ $a?->serial_number ?: '-' }}</dd>
                <dt>Kategori</dt><dd>{{ $a?->category?->name ?? '-' }}</dd>
                <dt>Lokasi</dt><dd>{{ $a?->location?->name ?? '-' }}</dd>
                <dt>Kondisi</dt><dd>{{ $a ? (\App\Models\Asset::CONDITIONS[$a->condition] ?? $a->condition) : '-' }}</dd>
                <dt>Status aset</dt><dd>{{ $a ? (\App\Models\Asset::STATUSES[$a->status] ?? $a->status) : '-' }}</dd>
            </dl>
        </div>
        <div class="dd-g">
            <h5>Nilai</h5>
            <dl>
                <dt>Tgl beli</dt><dd>{{ $a?->purchase_date?->format('d/m/Y') ?? '-' }}</dd>
                <dt>Harga perolehan</dt><dd>{{ $money($a?->purchase_price) }}</dd>
                <dt>{{ $d->status === 'approved' ? 'Nilai buku saat scrap' : 'Nilai buku hari ini' }}</dt><dd>{{ $money($book) }}</dd>
                <dt>Harga jual</dt><dd>{{ $money($d->sale_price) }}</dd>
                <dt>Laba / rugi</dt><dd>@if($gain === null) - @else<b style="color:{{ $gain >= 0 ? '#15803d' : '#b91c1c' }}">{{ $gain < 0 ? '−' : '' }}{{ $money(abs($gain)) }}</b>@endif</dd>
            </dl>
        </div>
        <div class="dd-g">
            <h5>Pengajuan</h5>
            <dl>
                <dt>Diajukan</dt><dd>{{ $d->created_at?->format('d/m/Y H:i') ?? '-' }}</dd>
                <dt>Pengaju</dt><dd>{{ $d->requester?->name ?? '-' }}</dd>
                <dt>File</dt><dd>@if($d->ba_pdf_path)<a href="{{ route('disposal.ba.view', $d) }}" target="_blank" rel="noopener">Lihat</a> · <a href="{{ route('disposal.ba', $d) }}">Unduh</a><span style="display:block;font-size:12px;color:#64748b">{{ $d->documentDownloadName() }}</span>@else Tidak ada file @endif</dd>
            </dl>
        </div>
        <div class="dd-g">
            <h5>Keputusan</h5>
            <dl>
                <dt>Status</dt><dd>{{ $status[$d->status] ?? $d->status }}</dd>
                <dt>Metode</dt><dd>{{ $d->method ? (\App\Models\Disposal::METHODS[$d->method] ?? $d->method) : '-' }}</dd>
                <dt>Diproses oleh</dt><dd>{{ $d->approver?->name ?? '-' }}</dd>
                <dt>Tanggal proses</dt><dd>{{ $d->approved_at?->format('d/m/Y H:i') ?? '-' }}</dd>
                @if($d->status === 'approved')
                    <dt>Sebelum scrap</dt><dd>{{ $d->prev_status ? (\App\Models\Asset::STATUSES[$d->prev_status] ?? $d->prev_status) : '-' }}@if($prevEmp) · {{ $prevEmp->name }}@endif</dd>
                @endif
            </dl>
        </div>
    </div>

    <div class="dd-g dd-reason">
        <h5>Alasan</h5>
        <p>{{ $d->reason ?: '-' }}</p>
    </div>
</div>
