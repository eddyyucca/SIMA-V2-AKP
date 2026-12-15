<?php

namespace App\Services;

use App\Models\AccessoryHandover;
use App\Models\Asset;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pasang / lepas RAM, HDD, SSD (sebagai aset) pada laptop / PC (aset induk-anak). Setiap perubahan menghasilkan dokumen
 * "Bukti Pemasangan Komponen Aset" (nomor BPK, sama dengan modul Komponen) dan memperbarui spesifikasi RAM / HDD laptop.
 */
class AssetPartService
{
    /**
     * Satu dokumen untuk beberapa perubahan sekaligus (mis. ganti RAM 8 GB dengan 16 GB).
     * @param int[] $installIds  id aset RAM/HDD/SSD yang dipasang
     * @param array<int,array{id:int,condition?:string,note?:?string}> $remove  yang dilepas ('good' kembali tersedia, 'broken' = Rusak Berat)
     */
    public function change(Asset $parent, array $installIds = [], array $remove = [], string $reason = 'Upgrade', ?string $notes = null, ?int $picId = null, ?int $requestId = null): AccessoryHandover
    {
        if (! isset(AccessoryHandover::INSTALL_REASONS[$reason])) throw new InvalidArgumentException('Alasan harus Upgrade, Perbaikan, atau Penambahan.');
        $installIds = array_values(array_unique(array_map('intval', array_filter($installIds))));
        $remove = collect($remove)->filter(fn ($r) => ! empty($r['id']))->keyBy(fn ($r) => (int) $r['id'])->all();
        if (! $installIds && ! $remove) throw new InvalidArgumentException('Pilih komponen yang dipasang atau dilepas.');
        $pic = $picId ? Employee::find($picId) : null;
        if ($picId && (! $pic || ! $pic->isActive())) throw new InvalidArgumentException('Peminta harus karyawan aktif.');

        return DB::transaction(function () use ($parent, $installIds, $remove, $reason, $notes, $pic, $requestId) {
            $parent = Asset::query()->lockForUpdate()->findOrFail($parent->id);
            if (! Asset::isComputerCategory($parent->category_id)) {
                throw new InvalidArgumentException('RAM / HDD / SSD hanya bisa dipasang pada laptop atau PC desktop.');
            }
            if (in_array($parent->status, [...Asset::INACTIVE, 'lost'], true)) {
                throw new InvalidArgumentException('Aset ' . $parent->asset_tag . ' sudah tidak aktif, tidak bisa dimodifikasi.');
            }

            $doc = $installIds ? 'handover' : 'return';      // ada yang dipasang = serah terima; hanya lepas = pengembalian
            $h = AccessoryHandover::create([
                'bast_number' => app(AccessoryHandoverService::class)->nextNumber($doc === 'return' ? 'return' : 'checkout', 'part'), 'type' => 'install', 'meta' => ['doc' => $doc], 'target_type' => 'asset',
                'asset_id' => $parent->id, 'employee_id' => $parent->employee_id, 'pic_id' => $pic?->id, 'request_id' => $requestId ?: null,
                'reason' => $reason, 'handed_at' => now(), 'notes' => filled($notes) ? mb_substr(trim($notes), 0, 1000) : null, 'created_by' => auth()->id(),
            ]);
            $parts = [];

            foreach ($remove as $id => $r) {
                $part = Asset::query()->lockForUpdate()->findOrFail($id);
                if ((int) $part->parent_asset_id !== (int) $parent->id) {
                    throw new InvalidArgumentException($part->asset_tag . ' tidak terpasang di ' . $parent->asset_tag . '.');
                }
                $broken = ($r['condition'] ?? 'good') === 'broken';
                $part->update(['parent_asset_id' => null, 'installed_at' => null, 'status' => 'available', 'employee_id' => null, 'condition' => $broken ? 'major_damage' : 'good']);
                $h->items()->create(['stockable_type' => Asset::class, 'stockable_id' => $part->id, 'qty' => 1, 'action' => 'remove', 'condition' => $broken ? 'major_damage' : 'good']);
                $parts[] = "lepas {$part->asset_tag}" . ($broken ? ' (rusak)' : '');
            }
            foreach ($installIds as $id) {
                $part = Asset::query()->lockForUpdate()->findOrFail($id);
                if (! $part->partKind()) throw new InvalidArgumentException($part->asset_tag . ' bukan aset RAM / HDD / SSD.');
                if ($part->parent_asset_id) throw new InvalidArgumentException($part->asset_tag . ' masih terpasang di aset lain. Lepas dulu.');
                if ($part->status !== 'available') {
                    throw new InvalidArgumentException($part->asset_tag . ' berstatus ' . (Asset::STATUSES[$part->status] ?? $part->status) . '; hanya yang Tersedia yang bisa dipasang.');
                }
                $part->update(['parent_asset_id' => $parent->id, 'installed_at' => now(), 'status' => 'deployed', 'employee_id' => $parent->employee_id, 'location_id' => $parent->location_id ?: $part->location_id]);
                $h->items()->create(['stockable_type' => Asset::class, 'stockable_id' => $part->id, 'qty' => 1, 'action' => 'install']);
                array_unshift($parts, "pasang {$part->asset_tag}");
            }

            $parent->refresh();
            $changes = $parent->syncSpecFromParts();
            if ($changes) $h->update(['meta' => ['doc' => $doc, 'spec_changes' => $changes]]);
            foreach ($changes as $c) $parts[] = "spesifikasi {$c['label']}: " . ($c['from'] ?: '-') . ' → ' . $c['to'];
            $parent->specs = trim(($parent->specs ? $parent->specs . "\n" : '') . '[' . now()->format('d/m/Y') . "] {$reason}: " . implode(', ', $parts) . " ({$h->bast_number})");
            $parent->save();

            return $h->load(['items.stockable', 'employee', 'asset', 'pic', 'request']);
        });
    }

    public function install(Asset $parent, Asset $part, ?string $note = null, string $reason = 'Penambahan', ?int $picId = null): AccessoryHandover
    {
        return $this->change($parent, [$part->id], [], $reason, $note, $picId);
    }

    /** @param string $condition 'good' = kembali ke stok tersedia; 'broken' = Rusak Berat (siap diajukan disposal) */
    public function uninstall(Asset $part, string $condition = 'good', ?string $note = null, string $reason = 'Perbaikan'): AccessoryHandover
    {
        $parent = $part->parent_asset_id ? Asset::find($part->parent_asset_id) : null;
        if (! $parent) throw new InvalidArgumentException($part->asset_tag . ' tidak sedang terpasang di aset mana pun.');
        return $this->change($parent, [], [['id' => $part->id, 'condition' => $condition]], $reason, $note);
    }
}
