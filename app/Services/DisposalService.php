<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Disposal;
use App\Models\LicenseSeat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class DisposalService
{
    /** @param ?string $path file pengajuan scrap yang diunggah (opsional); disimpan di disk lokal privat. */
    public function request(int $assetId, string $reason, ?string $path = null, ?string $originalName = null): Disposal
    {
        $asset = Asset::findOrFail($assetId);
        if (in_array($asset->status, Asset::INACTIVE, true)) throw new InvalidArgumentException('Aset sudah scrap / dikembalikan ke vendor.');
        if ($asset->ownership === 'rental') throw new InvalidArgumentException('Aset sewa tidak di-disposal: gunakan "Kembalikan ke Vendor".');
        if (\App\Models\ArrivalPlanItem::where('asset_id', $asset->id)->whereIn('status', \App\Models\ArrivalPlanItem::RESERVING)->exists()) {
            throw new InvalidArgumentException('Aset sedang dicadangkan untuk rencana kedatangan karyawan; lepaskan dari rencana dulu.');
        }
        if (Disposal::where('asset_id', $assetId)->where('status', 'pending')->exists()) {
            throw new InvalidArgumentException('Sudah ada pengajuan scrap yang menunggu untuk aset ini.');
        }
        $d = Disposal::create(['asset_id' => $assetId, 'requested_by' => auth()->id(), 'reason' => $reason,
            'ba_pdf_path' => $path, 'document_name' => $originalName]);
        app(NotificationService::class)->notify(['Admin'], 'Pengajuan scrap menunggu approval', $asset->asset_tag . ': ' . $reason);
        return $d->fresh();
    }

    public function approve(Disposal $disposal, string $method, ?float $salePrice = null): void
    {
        if ($salePrice !== null && $salePrice < 0) throw new InvalidArgumentException('Harga jual tidak boleh negatif.');
        DB::transaction(function () use ($disposal, $method, $salePrice) {
            $d = Disposal::query()->lockForUpdate()->findOrFail($disposal->id);
            if ($d->status !== 'pending') throw new InvalidArgumentException('Pengajuan sudah diproses.');
            $asset = Asset::query()->lockForUpdate()->findOrFail($d->asset_id);

            // keadaan sebelum scrap dicatat supaya pengajuan yang salah input bisa dihapus dan aset dipulihkan
            $d->update(['status' => 'approved', 'method' => $method, 'approved_by' => auth()->id(), 'approved_at' => now(),
                'sale_price' => in_array($method, ['sell', 'auction'], true) ? $salePrice : null,
                'prev_status' => $asset->status, 'prev_employee_id' => $asset->employee_id, 'prev_retired_at' => $asset->retired_at?->toDateString()]);
            $asset->update(['status' => 'disposed', 'employee_id' => null, 'retired_at' => now()->toDateString()]);   // 'disposed' = status Scrap; penyusutan berhenti
            LicenseSeat::where('asset_id', $asset->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        });
    }

    public function reject(Disposal $disposal): void
    {
        if ($disposal->status !== 'pending') throw new InvalidArgumentException('Pengajuan sudah diproses.');
        $disposal->update(['status' => 'rejected', 'approved_by' => auth()->id(), 'approved_at' => now()]);
    }

    /**
     * Hapus pengajuan scrap yang salah input. Pengajuan yang menunggu/ditolak cukup dihapus; yang sudah disetujui juga memulihkan aset
     * ke keadaan sebelum scrap (status, pemegang, tanggal pensiun). Tanpa catatan keadaan lama (pengajuan lama), aset menjadi Tersedia tanpa pemegang.
     * Seat lisensi yang sudah dicabut dan RAM/HDD/SSD yang sudah dilepas otomatis tidak dipulihkan.
     * @return string ringkasan untuk notifikasi
     */
    public function remove(Disposal $disposal, string $why): string
    {
        $why = trim($why);
        if ($why === '') throw new InvalidArgumentException('Alasan penghapusan wajib diisi.');
        return DB::transaction(function () use ($disposal, $why) {
            $d = Disposal::query()->lockForUpdate()->findOrFail($disposal->id);
            $asset = Asset::withTrashed()->lockForUpdate()->find($d->asset_id);
            $note = 'dihapus';
            if ($d->status === 'approved' && $asset && $asset->status === 'disposed') {
                $status = $d->prev_status && ! in_array($d->prev_status, Asset::INACTIVE, true) ? $d->prev_status : 'available';
                $emp = $d->prev_employee_id && \App\Models\Employee::whereKey($d->prev_employee_id)->exists() ? $d->prev_employee_id : null;
                if ($status === 'deployed' && ! $emp) $status = 'available';   // dipakai tanpa pemegang tidak valid
                $asset->update(['status' => $status, 'employee_id' => $emp, 'retired_at' => $d->prev_retired_at]);
                $note = 'dihapus, aset dipulihkan ke status ' . (Asset::STATUSES[$status] ?? $status);
            }
            activity()->performedOn($asset ?? $d)->causedBy(auth()->user())
                ->withProperties(['disposal_id' => $d->id, 'status' => $d->status, 'reason' => $d->reason, 'why' => $why])->log('Pengajuan scrap ' . $note);
            if ($d->ba_pdf_path && Storage::disk('local')->exists($d->ba_pdf_path)) Storage::disk('local')->delete($d->ba_pdf_path);
            $d->delete();
            return $note;
        });
    }
}
