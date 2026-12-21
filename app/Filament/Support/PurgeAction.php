<?php

namespace App\Filament\Support;

use Filament\Actions\ForceDeleteAction;
use Illuminate\Database\Eloquent\Model;

/**
 * Hapus permanen untuk baris yang sudah berada di tempat sampah, pendamping RestoreAction.
 * Hanya muncul pada data yang sudah dihapus dan hanya untuk yang berizin "delete data" (Admin).
 * Kegagalan karena datanya masih dipakai di tempat lain tampil sebagai notifikasi merah, bukan halaman error.
 */
class PurgeAction
{
    public static function make(): ForceDeleteAction
    {
        return ForceDeleteAction::make()
            ->modalDescription('Data ini dihapus selamanya dan tidak bisa dipulihkan lagi. Data yang masih dipakai di riwayat atau transaksi tidak bisa dihapus.')
            ->action(function (Model $record, ForceDeleteAction $action): void {
                Ui::run(fn () => $record->forceDelete(), 'Data dihapus permanen', $action);
            });
    }
}
