{{-- $key = nama parameter query; $fn = nama fungsi JS pemuat daftar; dipanggil fn(1, nilai) --}}
@php $sel = \App\Support\PerPage::selected(request(), $key ?? 'per_page'); @endphp
<label class="flex items-center gap-1.5">
    <span>Tampilkan</span>
    <select aria-label="Jumlah baris per halaman" onchange="{{ $fn }}(1, this.value)"
            class="rounded-lg bg-slate-800 border border-slate-700 text-slate-200 text-xs px-2 py-1">
        @foreach (\App\Support\PerPage::OPTIONS as $n)
            <option value="{{ $n }}" @selected($sel === (string) $n)>{{ $n }}</option>
        @endforeach
        <option value="all" @selected($sel === 'all')>Semua</option>
    </select>
</label>
