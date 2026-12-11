<?php

namespace App\Support;

use Illuminate\Http\Request;

// Pilihan "tampilkan N baris" yang seragam untuk tabel Filament dan daftar ITERA.
class PerPage
{
    public const OPTIONS = [50, 100, 300, 500];
    public const DEFAULT = 50;
    // Plafon untuk "Semua" di ITERA agar render AJAX tidak tanpa batas.
    public const ALL_CAP = 1000;

    // "Semua" di Filament hanya ditawarkan bila tabel cukup kecil: hasil ukur (3.004 aset) menunjukkan
    // render semua baris menghabiskan memory_limit 256M, sedangkan 500 baris masih aman (±136 MB).
    public const FILAMENT_ALL_LIMIT = 800;

    // Opsi per tabel Filament: 'all' hanya bila jumlah baris <= FILAMENT_ALL_LIMIT.
    public static function filamentOptionsFor(\Filament\Tables\Table $table): array
    {
        try {
            $q = $table->getQuery();
            $key = $q instanceof \Illuminate\Database\Eloquent\Builder ? $q->getModel()->getTable() . '|' . $q->toSql() : spl_object_id($q);
            // memo per request (bukan static) agar tidak basi di proses yang berumur panjang
            $attrs = request()->attributes;
            $memo = $attrs->get('per_page_all_ok', []);
            $memo[$key] ??= (clone $q)->toBase()->getCountForPagination() <= self::FILAMENT_ALL_LIMIT;
            $attrs->set('per_page_all_ok', $memo);
            return $memo[$key] ? self::filamentOptions() : self::OPTIONS;
        } catch (\Throwable) {
            return self::OPTIONS;
        }
    }

    // Nilai untuk Filament paginationPageOptions().
    public static function filamentOptions(): array
    {
        return [...self::OPTIONS, 'all'];
    }

    // Membaca ?per_page= dengan daftar putih; nilai tidak valid jatuh ke default.
    public static function from(Request $request, string $key = 'per_page'): int
    {
        $v = $request->query($key, $request->input($key));
        if (is_string($v) && strtolower($v) === 'all') return self::ALL_CAP;
        if (is_scalar($v) && in_array((int) $v, self::OPTIONS, true) && (string) (int) $v === (string) $v) return (int) $v;
        return self::DEFAULT;
    }

    // Nilai yang ditandai terpilih pada <select>.
    public static function selected(Request $request, string $key = 'per_page'): string
    {
        $n = self::from($request, $key);
        return $n === self::ALL_CAP ? 'all' : (string) $n;
    }
}
