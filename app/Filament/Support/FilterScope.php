<?php

namespace App\Filament\Support;

/**
 * Membaca nilai filter tabel yang sedang aktif, supaya opsi sebuah filter bisa mengikuti filter lain.
 *
 * Tanpa ini tiap filter berdiri sendiri: memilih Kategori "Laptop" tidak mempersempit daftar Merek atau Model,
 * sehingga muncul pilihan yang tidak mungkin menghasilkan satu baris pun.
 */
class FilterScope
{
    /** Nilai filter pilihan tunggal yang sedang aktif, atau null kalau belum dipilih. */
    public static function value(mixed $livewire, string $filter): ?string
    {
        $v = data_get($livewire, "tableFilters.{$filter}.value");

        return filled($v) ? (string) $v : null;
    }

    /**
     * Pastikan nilai yang sedang dipilih tetap ada di daftar opsi.
     *
     * Urutan memilih filter bebas: kalau Merek dipilih lebih dulu lalu Kategori dipersempit, nilai Merek itu
     * bisa hilang dari daftar padahal querynya masih berjalan. Tanpa ini, selectnya tampak kosong.
     *
     * @param  array<array-key, string>  $options
     * @return array<array-key, string>
     */
    public static function keepSelected(array $options, ?string $selected, \Closure $label): array
    {
        if ($selected === null || array_key_exists($selected, $options)) {
            return $options;
        }

        return filled($name = $label($selected)) ? $options + [$selected => $name] : $options;
    }
}
