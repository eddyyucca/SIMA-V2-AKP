@forelse ($items as $item)
    <tr class="hover:bg-slate-800/50 transition-colors">
        <td data-label="No. Peminjaman" class="py-3 px-3 ticket-no font-mono font-bold whitespace-nowrap">
            {{ $item->ticket_number ?? 'Menunggu Approval' }}
        </td>
        <td data-label="Peminjam" class="py-3 px-3 font-medium text-white">
            {{ $item->requester_name }}
            <p class="text-slate-500 font-normal">{{ $item->department ?? '-' }}</p>
            <p class="text-slate-600 font-normal text-[11px]">{{ optional($item->user)->username ?? '-' }}</p>
        </td>
        <td data-label="Aset / Keperluan" class="py-3 px-3 text-slate-300">
            {{ $item->title }}
        </td>
        <td data-label="Tgl Pinjam - Kembali / Durasi" class="py-3 px-3 text-slate-400 whitespace-nowrap">
            <div>{{ optional($item->loan_start_date)->format('d M Y') }} - {{ optional($item->loan_end_date)->format('d M Y') }}</div>
            @if ($item->loan_duration_label)
                <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold whitespace-nowrap border {{ $item->loan_duration_days >= 7 ? 'bg-amber-500/20 text-amber-400 border-amber-500/30' : 'bg-slate-500/20 text-slate-400 border-slate-500/30' }}">{{ $item->loan_duration_label }}</span>
            @endif
            @if ($item->returned_at)
                <p class="text-emerald-400 text-[10px] font-bold mt-0.5"><svg class="ic" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg> Kembali {{ $item->returned_at->format('d M Y, H:i') }}</p>
            @elseif ($item->is_overdue)
                <p class="text-rose-400 text-[10px] font-bold mt-0.5">⚠ Terlambat {{ \App\Models\ITRequest::formatMinutesAsDuration((int) $item->loan_end_date->diffInMinutes(now())) }}</p>
            @endif
        </td>
        <td data-label="Status / Disetujui" class="py-3 px-3">
            @php
                $stCls = match ($item->status) {
                    'Completed' => 'bg-emerald-500/20 text-emerald-400 border-emerald-500/30',
                    'In Progress' => 'bg-blue-500/20 text-blue-400 border-blue-500/30',
                    'Approved' => 'bg-teal-500/20 text-teal-400 border-teal-500/30',
                    'Rejected' => 'bg-rose-500/20 text-rose-400 border-rose-500/30',
                    default => 'bg-amber-500/20 text-amber-400 border-amber-500/30',
                };
            @endphp
            @if (! in_array($item->status, ['Completed', 'Rejected'], true))
                {{-- status bisa diubah langsung dari badge (Completed / Rejected sudah final) --}}
                <form action="{{ route('requests.update-status', $item->id) }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <select name="status" onchange="this.form.submit()" title="Ubah status" aria-label="Ubah status" class="px-2.5 py-1 rounded-full text-[10px] font-bold border focus:outline-none cursor-pointer {{ $stCls }}">
                        <option value="Pending" {{ $item->status === 'Pending' ? 'selected' : '' }}>Pending</option>
                        <option value="Approved" {{ $item->status === 'Approved' ? 'selected' : '' }}>Approved</option>
                        <option value="In Progress" {{ $item->status === 'In Progress' ? 'selected' : '' }}>In Progress</option>
                        <option value="Completed">Completed</option>
                    </select>
                </form>
            @else
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold whitespace-nowrap inline-block border {{ $stCls }}">{{ $item->status }}</span>
            @endif
            @if ($item->approvedBy)
                <p class="mt-1 text-[10px] text-slate-500 whitespace-nowrap">oleh {{ $item->approvedBy->name }}</p>
            @endif
        </td>
        <td data-label="Aksi" class="py-3 px-3 text-center md:sticky md:right-0 md:bg-[#111827] md:shadow-[-8px_0_8px_-8px_rgba(0,0,0,0.6)]">
            @php
                $canDelete = auth()->user()->isSuperAdmin() || ($item->status === 'Rejected' && $item->user_id === auth()->id());
                $canShowPdf = $item->status !== 'Pending' && $item->status !== 'Rejected' && (int) $item->loan_duration_days >= 7;
                $canMarkReturned = in_array($item->status, ['Approved', 'In Progress'], true) && $item->returned_at === null;
            @endphp
            {{-- Aksi: baris 1 = proses utama (Proses IT / Sudah Kembali), baris 2 = ikon (detail, PDF, dokumen, edit, hapus). Status diubah dari kolom Status. --}}
            <div class="flex flex-col gap-1.5 w-[244px] mx-auto">
                <div class="flex gap-1.5">
                    <a href="{{ \App\Filament\Pages\ProcessRequest::urlFor($item) }}" title="Pilih aset dari database dan pinjamkan" class="flex-1 inline-flex items-center justify-center gap-1.5 h-8 px-3 rounded-lg bg-teal-600/20 hover:bg-teal-600 text-teal-300 hover:text-white border border-teal-500/30 text-[11px] font-bold whitespace-nowrap transition"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.69a4.5 4.5 0 0 1 1.24 7.24l-4.5 4.5a4.5 4.5 0 0 1-6.36-6.36l1.76-1.76m13.35-.62 1.76-1.76a4.5 4.5 0 0 0-6.36-6.36l-4.5 4.5a4.5 4.5 0 0 0 1.24 7.24"/></svg> Proses IT</a>
                    @if ($canMarkReturned)
                        <form action="{{ route('peminjaman.mark-returned', $item->id) }}" method="POST" onsubmit="return confirm('Tandai aset ini sudah kembali?');" class="flex-1 flex">
                            @csrf
                            @method('PATCH')
                            <button type="submit" title="Tandai Sudah Kembali" class="flex-1 inline-flex items-center justify-center gap-1.5 h-8 px-3 rounded-lg bg-emerald-600/20 text-emerald-300 border border-emerald-500/30 hover:bg-emerald-600 hover:text-white text-[11px] font-bold whitespace-nowrap transition"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg> Sudah Kembali</button>
                        </form>
                    @endif
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick='openDetailModal(@json($item))' title="Detail" aria-label="Detail" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-800 border border-slate-700/70 text-slate-300 hover:text-white transition hover:bg-slate-600"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.04 12.32a1 1 0 0 1 0-.64C3.42 7.51 7.36 4.5 12 4.5c4.64 0 8.57 3.01 9.96 7.18.07.21.07.43 0 .64C20.58 16.49 16.64 19.5 12 19.5c-4.64 0-8.57-3.01-9.96-7.18ZM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg></button>
                    @if ($canShowPdf)
                        <button type="button" onclick="openPdfModal('{{ route('requests.pdf', $item->id) }}')" title="PDF" aria-label="PDF" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-800 border border-slate-700/70 text-slate-300 hover:text-white transition hover:bg-fuchsia-600"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.63a3.38 3.38 0 0 0-3.38-3.37h-1.5A1.13 1.13 0 0 1 13.5 7.13v-1.5a3.38 3.38 0 0 0-3.38-3.38H8.25m2.25 0H5.63c-.62 0-1.13.5-1.13 1.13v17.25c0 .62.5 1.12 1.13 1.12h12.75c.62 0 1.12-.5 1.12-1.12V11.25a9 9 0 0 0-9-9Z"/></svg></button>
                    @endif
                    <button type="button" onclick='openDocumentModal({{ json_encode(route('requests.document.upload', $item->id)) }}, {{ json_encode($item->document_name) }}, {{ json_encode($item->document_path ? route('requests.document.view', $item->id) : null) }})' title="{{ $item->document_path ? 'Lihat / ganti dokumen' : 'Upload dokumen' }}" aria-label="Dokumen" class="relative inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-800 border border-slate-700/70 text-slate-300 hover:text-white transition hover:bg-emerald-600"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m18.38 11.69-7.8 7.8a4.5 4.5 0 0 1-6.36-6.36l9.2-9.2a3 3 0 0 1 4.24 4.24l-9.2 9.2a1.5 1.5 0 0 1-2.12-2.12l7.8-7.8"/></svg>@if ($item->document_path)<span class="absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full bg-emerald-400"></span>@endif</button>
                    <button type="button" onclick='openEditPeminjamanModal(@json($item))' title="Edit Peminjaman" aria-label="Edit" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-800 border border-slate-700/70 text-slate-300 hover:text-white transition hover:bg-fuchsia-600"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m16.86 4.49 1.69-1.69a1.87 1.87 0 1 1 2.65 2.65L6.83 19.82a4.5 4.5 0 0 1-1.9 1.13L2.25 21.75l.8-2.69a4.5 4.5 0 0 1 1.13-1.9L16.86 4.49Zm0 0 2.65 2.65"/></svg></button>
                    @if ($canDelete)
                        <button type="button" onclick="deletePeminjaman({{ $item->id }}, '{{ $item->ticket_number }}')" title="Hapus" aria-label="Hapus" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-rose-600/15 text-rose-400 border border-rose-500/30 hover:bg-rose-600 hover:text-white transition"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.35 9m-4.78 0L9.26 9m9.97-3.21c.34.05.68.11 1.02.17m-1.02-.17-1.07 13.9a2.25 2.25 0 0 1-2.24 2.08H8.08a2.25 2.25 0 0 1-2.24-2.08L4.77 5.79m14.46 0a48.1 48.1 0 0 0-3.48-.4m-12 .57c.34-.06.68-.12 1.02-.17m0 0a48.1 48.1 0 0 1 3.48-.4m7.5 0v-.92c0-1.18-.91-2.16-2.09-2.2a51.96 51.96 0 0 0-3.32 0c-1.18.04-2.09 1.02-2.09 2.2v.92m7.5 0a48.67 48.67 0 0 0-7.5 0"/></svg></button>
                    @endif
                </div>
            </div>
        </td>
    </tr>
@empty
    <tr>
        <td colspan="6" class="py-6 text-center text-slate-500 italic">
            Belum ada data peminjaman aset.
        </td>
    </tr>
@endforelse
