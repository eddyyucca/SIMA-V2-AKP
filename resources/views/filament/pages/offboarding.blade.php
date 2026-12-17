<x-filament-panels::page>
    <style>.cb-tbl{width:100%;min-width:680px;border-collapse:collapse;font-size:.875rem}.cb-tbl th{text-align:left;font-size:.72rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#5b6b82;padding:.5rem .75rem}.cb-tbl td{padding:.6rem .75rem;border-top:1px solid var(--akp-line-2,#edf1f7)}</style>
    @php
        $conditions = \App\Models\Asset::CONDITIONS;
        $statuses = \App\Models\Asset::STATUSES;
        $total = $assets->count() + $accessories->count() + $seats->count();
    @endphp

    @if(! $emp)
        <x-filament::section heading="Cari karyawan" description="Ketik nama atau NIK untuk melihat barang yang sedang dipegang.">
            <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" style="max-width:32rem">
                <x-filament::input type="search" wire:model.live.debounce.300ms="search" placeholder="Nama atau NIK karyawan" autofocus />
            </x-filament::input.wrapper>

            @if(mb_strlen(trim($search)) >= 2)
                <div style="margin-top:.75rem;max-width:32rem">
                    @forelse($matches as $m)
                        <button type="button" wire:click="pick({{ $m->id }})" class="fi-link" style="display:flex;width:100%;justify-content:space-between;align-items:center;gap:.75rem;padding:.6rem .25rem;border-bottom:1px solid var(--akp-line-2,#edf1f7);text-align:left">
                            <span><b>{{ $m->name }}</b> <span style="opacity:.7">· NIK {{ $m->nik ?: '-' }} · {{ $m->department?->name ?? 'Tanpa department' }}</span></span>
                            <x-filament::badge :color="$m->status === 'active' ? 'success' : 'danger'">{{ $m->status === 'active' ? 'Aktif' : 'Resign' }}</x-filament::badge>
                        </button>
                    @empty
                        <p style="opacity:.7;padding:.5rem 0">Tidak ada karyawan yang cocok dengan "{{ $search }}".</p>
                    @endforelse
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Karyawan resign yang masih memegang barang" icon="heroicon-o-exclamation-triangle" icon-color="danger">
            @forelse($resignedHolding as $r)
                @if($loop->first)<div style="display:grid;gap:.25rem">@endif
                <button type="button" wire:click="pick({{ $r->id }})" class="fi-link" style="display:flex;justify-content:space-between;gap:.75rem;padding:.5rem .25rem;border-bottom:1px solid var(--akp-line-2,#edf1f7);text-align:left">
                    <span><b>{{ $r->name }}</b> <span style="opacity:.7">· NIK {{ $r->nik ?: '-' }}</span></span>
                    <span style="opacity:.7">Lihat barang →</span>
                </button>
                @if($loop->last)</div>@endif
            @empty
                <p style="opacity:.75">Tidak ada. Semua karyawan resign sudah mengembalikan barangnya.</p>
            @endforelse
        </x-filament::section>
    @else
        <x-filament::section>
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:1rem">
                <div>
                    <div style="font-size:1.15rem;font-weight:700">{{ $emp->name }}
                        <x-filament::badge :color="$emp->status === 'active' ? 'success' : 'danger'" style="margin-left:.5rem">{{ $emp->status === 'active' ? 'Aktif' : 'Resign' }}</x-filament::badge>
                    </div>
                    <div style="opacity:.75;margin-top:.15rem">NIK {{ $emp->nik ?: '-' }} · {{ $emp->position ?: '-' }} · {{ $emp->department?->name ?? 'Tanpa department' }}</div>
                </div>
                <x-filament::button color="gray" icon="heroicon-o-arrow-left" wire:click="clear">Cari karyawan lain</x-filament::button>
            </div>
            <div style="margin-top:.9rem">
                @if($emp->status !== 'active' && $total > 0)
                    <x-filament::badge color="danger">Sudah resign tetapi masih memegang {{ $total }} barang</x-filament::badge>
                @elseif($total === 0)
                    <x-filament::badge color="success">Tidak memegang barang apa pun</x-filament::badge>
                @else
                    <x-filament::badge color="info">Memegang {{ $assets->count() }} aset, {{ $accessories->count() }} accessories, {{ $seats->count() }} lisensi</x-filament::badge>
                @endif
            </div>
        </x-filament::section>

        <x-filament::section heading="Aset ({{ $assets->count() }})">
            @if($assets->isEmpty())
                <p style="opacity:.75">Tidak ada aset yang dipegang.</p>
            @else
                <div style="overflow-x:auto"><table class="cb-tbl">
                    <thead><tr><th>Kode</th><th>Kategori</th><th>Merek / Model</th><th>Serial</th><th>Status</th><th>Kondisi</th><th>Sejak</th></tr></thead>
                    <tbody>
                    @foreach($assets as $a)
                        <tr>
                            <td><a class="fi-link" href="{{ \App\Filament\Resources\Assets\AssetResource::getUrl('view', ['record' => $a]) }}">{{ $a->asset_tag }}</a></td>
                            <td>{{ $a->category?->name ?? '-' }}</td>
                            <td>{{ trim("{$a->brand} {$a->model}") ?: '-' }}</td>
                            <td>{{ $a->serial_number ?: '-' }}</td>
                            <td>{{ $statuses[$a->status] ?? $a->status }}</td>
                            <td>{{ $conditions[$a->condition] ?? $a->condition }}</td>
                            <td>{{ ($since[$a->id] ?? null) ? \Illuminate\Support\Carbon::parse($since[$a->id])->format('d/m/Y') : '-' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Riwayat aset yang pernah dipakai ({{ $history->count() }})" description="Aset yang pernah dipegang karyawan ini dan sudah dikembalikan atau dialihkan." collapsible>
            @if($history->isEmpty())
                <p style="opacity:.75">Belum ada aset yang pernah dipakai dan sudah dikembalikan.</p>
            @else
                <div style="overflow-x:auto"><table class="cb-tbl">
                    <thead><tr><th>Kode</th><th>Kategori</th><th>Merek / Model</th><th>Serial</th><th>Diterima</th><th>Dikembalikan</th><th>Kondisi saat kembali</th><th>BAST serah terima</th></tr></thead>
                    <tbody>
                    @foreach($history as $h)
                        @php $a = $h['asset']; @endphp
                        <tr>
                            <td style="white-space:nowrap"><a class="fi-link" href="{{ \App\Filament\Resources\Assets\AssetResource::getUrl('view', ['record' => $a]) }}">{{ $a->asset_tag }}</a>@if($h['times'] > 1) <span style="opacity:.65;font-size:.75rem">({{ $h['times'] }}×)</span>@endif</td>
                            <td>{{ $a->category?->name ?? '-' }}</td>
                            <td>{{ trim("{$a->brand} {$a->model}") ?: '-' }}</td>
                            <td>{{ $a->serial_number ?: '-' }}</td>
                            <td>{{ $h['first_in']?->format('d/m/Y') ?? '-' }}</td>
                            <td>{{ $h['last_out']?->format('d/m/Y') ?? '-' }}</td>
                            <td>{{ $h['condition'] ? ($conditions[$h['condition']] ?? $h['condition']) : '-' }}</td>
                            <td style="white-space:nowrap">{{ $h['bast'] ?: '-' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Accessories ({{ $accessories->count() }})">
            @forelse($accessories as $h)
                <div style="display:flex;justify-content:space-between;padding:.45rem .25rem;border-top:1px solid var(--akp-line-2,#edf1f7)"><span>{{ $h['accessory']->name }}</span><b>× {{ $h['qty'] }}</b></div>
            @empty
                <p style="opacity:.75">Tidak ada accessories yang dipegang.</p>
            @endforelse
        </x-filament::section>

        <x-filament::section heading="Lisensi ({{ $seats->count() }})">
            @forelse($seats as $s)
                <div style="padding:.45rem .25rem;border-top:1px solid var(--akp-line-2,#edf1f7)">{{ $s->license?->name ?? 'Lisensi' }}</div>
            @empty
                <p style="opacity:.75">Tidak ada seat lisensi aktif.</p>
            @endforelse
        </x-filament::section>

        <p style="opacity:.7;font-size:.85rem">Halaman ini hanya untuk melihat. Untuk mengembalikan barang, buka aset lalu pilih <b>Checkin</b>.</p>
    @endif
</x-filament-panels::page>
