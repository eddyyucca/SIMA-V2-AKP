@php
    // serah terima & mutasi yang ada penerimanya saja: pengembalian dan penempatan ke lokasi hanya dicatat di riwayat, tanpa dokumen.
    // PDF dibuat saat dibuka bila belum ada (data impor SIMA)
    $generated = $asset->assignments()->withDocument()->get();
    $files = $asset->bastFiles()->with(['assignment', 'uploader'])->latest('id')->get();
    // dokumen komponen / barang pendukung aset ini: arsipnya di modul Serah Terima, ditampilkan juga di sini
    $docs = $asset->handoverDocs()->with('files.uploader')->get();
@endphp
<style>
    .bf-h { font-weight: 700; margin: 0 0 8px; }
    .bf-table { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 20px; }
    .bf-table th { text-align: left; font-size: 12px; font-weight: 600; color: #64748b; padding: 8px 12px; border-bottom: 1px solid rgba(127,127,127,.25); white-space: nowrap; }
    .bf-table td { padding: 9px 12px; border-bottom: 1px solid rgba(127,127,127,.12); vertical-align: top; }
    .bf-table tbody tr:last-child td { border-bottom: 0; }
    .bf-table th:first-child, .bf-table td:first-child { padding-left: 0; }
    .bf-table th:last-child, .bf-table td:last-child { padding-right: 0; text-align: right; white-space: nowrap; }
    .bf-table .sub { display: block; font-size: 12px; color: #64748b; }
    .bf-table .empty { color: #64748b; text-align: left; }
    .bf-table a { color: #1f78b0; font-weight: 600; text-decoration: none; }
</style>
<div>
    <h4 class="bf-h">BAST dari sistem ({{ $generated->count() }})</h4>
    <table class="bf-table">
        <thead><tr><th>No. BAST</th><th>Jenis</th><th>Tanggal</th><th></th></tr></thead>
        <tbody>
        @forelse($generated as $g)
            <tr>
                <td style="white-space:nowrap">{{ $g->bast_number }}</td>
                <td>{{ \App\Models\AssetAssignment::TYPES[$g->type] }}</td>
                <td style="white-space:nowrap">{{ $g->assigned_at->format('d/m/Y') }}</td>
                <td><a href="{{ route('bast.view', $g) }}" target="_blank" rel="noopener">Lihat</a> · <a href="{{ route('bast.download', $g) }}">Unduh</a></td>
            </tr>
        @empty<tr><td colspan="4" class="empty">Belum ada</td></tr>@endforelse
        </tbody>
    </table>

    <h4 class="bf-h">PDF bertanda tangan yang diunggah ({{ $files->count() }})</h4>
    <table class="bf-table">
        <thead><tr><th>Diunggah</th><th>Untuk BAST</th><th>Keterangan</th><th></th></tr></thead>
        <tbody>
        @forelse($files as $f)
            <tr>
                <td style="white-space:nowrap">{{ $f->created_at->format('d/m/Y H:i') }}<span class="sub">{{ $f->uploader?->name }}</span></td>
                <td>{{ $f->assignment?->bast_number ?? '-' }}</td>
                <td>{{ $f->note ?: '-' }}</td>
                <td><a href="{{ route('bast.file', $f) }}" target="_blank" rel="noopener">Lihat</a> · <a href="{{ route('bast.file.download', $f) }}">Unduh</a></td>
            </tr>
        @empty<tr><td colspan="4" class="empty">Belum ada unggahan. Gunakan tombol Upload.</td></tr>@endforelse
        </tbody>
    </table>

    @if($docs->isNotEmpty())
    <h4 class="bf-h">Dokumen komponen &amp; barang pendukung ({{ $docs->count() }})</h4>
    <table class="bf-table">
        <thead><tr><th>No. dokumen</th><th>Jenis</th><th>Tanggal</th><th>File bertanda tangan</th></tr></thead>
        <tbody>
        @foreach($docs as $d)
            <tr>
                <td style="white-space:nowrap"><a href="{{ route('accessory-bast.view', $d) }}" target="_blank" rel="noopener">{{ $d->bast_number }}</a></td>
                <td>{{ \App\Models\AccessoryHandover::TYPES[$d->type] ?? $d->type }}</td>
                <td style="white-space:nowrap">{{ $d->handed_at->format('d/m/Y') }}</td>
                <td>@forelse($d->files as $f)<div><a href="{{ route('accessory-bast.file', $f) }}" target="_blank" rel="noopener">Lihat</a> · <a href="{{ route('accessory-bast.file.download', $f) }}">Unduh</a><span class="sub">{{ $f->created_at->format('d/m/Y H:i') }}{{ $f->uploader ? ' · ' . $f->uploader->name : '' }}</span></div>@empty<span style="color:#d97706;font-weight:600">Belum TTD</span>@endforelse</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>
