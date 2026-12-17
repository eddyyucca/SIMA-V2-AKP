<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buang kolom disposals.data_wiped. Sejak alur Scrap tidak lagi menanyakan wipe data, kolom ini tidak pernah diisi lagi:
 * baris lama bernilai true (dibuat saat wipe masih wajib) sedangkan baris baru ikut nilai bawaan false, jadi satu kolom
 * menyimpan dua arti yang berbeda dan menyesatkan. Konfirmasi wipe pada pengembalian aset sewa tidak memakai kolom ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disposals', function (Blueprint $t) {
            $t->dropColumn('data_wiped');
        });
    }

    public function down(): void
    {
        // kolom dibuat ulang, tapi nilai lamanya tidak bisa dipulihkan: semua baris kembali ke nilai bawaan
        Schema::table('disposals', function (Blueprint $t) {
            $t->boolean('data_wiped')->default(false)->after('reason');
        });
    }
};
