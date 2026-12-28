<?php

use App\Support\DataVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lokasi "Gudang IT" berganti nama menjadi "ROOM SERVER". Hanya namanya yang berubah: aset, stok, dan riwayat tetap menunjuk
 * ke lokasi yang sama. Dilewati bila "ROOM SERVER" sudah ada, supaya tidak muncul dua lokasi bernama sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('locations')->whereNull('deleted_at')->whereRaw("lower(trim(name)) = 'room server'")->exists()) {
            return;
        }

        $renamed = DB::table('locations')->whereNull('deleted_at')->whereRaw("lower(trim(name)) = 'gudang it'")
            ->update(['name' => 'ROOM SERVER', 'updated_at' => now()]);

        // query langsung tidak memicu event model, jadi cache opsi filter lokasi disegarkan di sini
        if ($renamed > 0) {
            DataVersion::bump();
        }
    }

    public function down(): void
    {
        // nama lama tidak dikembalikan: lokasi bisa saja memang sudah bernama "ROOM SERVER" sebelum migrasi ini
    }
};
