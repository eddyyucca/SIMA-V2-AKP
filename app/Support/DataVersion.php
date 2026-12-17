<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache hasil hitungan berat (Dashboard, opsi filter) yang otomatis tidak berlaku begitu data sumbernya berubah.
 *
 * Kunci cache memuat nomor versi; model yang berpengaruh (aset, kategori, karyawan, …) menaikkan nomor itu lewat
 * BumpsDataVersion saat disimpan/dihapus. Hasil lama tidak pernah dipakai lagi, tanpa perlu menghapus kunci satu per satu.
 * TTL tetap ada sebagai pengaman untuk perubahan lewat query massal (tanpa event model).
 */
class DataVersion
{
    private const KEY = 'data_version';

    public static function current(): int
    {
        return (int) Cache::get(self::KEY, 0);
    }

    public static function bump(): void
    {
        Cache::add(self::KEY, 0);
        Cache::increment(self::KEY);
    }

    /** @template T @param Closure():T $compute @return T */
    public static function remember(string $key, int $ttlSeconds, Closure $compute): mixed
    {
        return Cache::remember('dv' . self::current() . ':' . $key, $ttlSeconds, $compute);
    }
}
