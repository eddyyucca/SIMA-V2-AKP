<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengembalian aset (checkin) tidak lagi membuat dokumen BAST: hanya dicatat sebagai riwayat, jadi nomor BAST boleh kosong.
 * Pengembalian lama tetap menyimpan nomor & file lamanya (tidak dihapus), tetapi tidak ditampilkan lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_assignments', function (Blueprint $t) {
            $t->string('bast_number')->nullable()->change();
        });
        // nomor cadangan formulir pengembalian yang belum terpakai tidak akan pernah dipakai lagi
        DB::table('bast_number_reservations')->where('type', 'checkin')->whereNull('used_at')->delete();
    }

    public function down(): void
    {
        DB::table('asset_assignments')->whereNull('bast_number')->orderBy('id')->each(function ($r) {
            DB::table('asset_assignments')->where('id', $r->id)->update(['bast_number' => 'BAST/CHECKIN-' . $r->id]);
        });
        Schema::table('asset_assignments', function (Blueprint $t) {
            $t->string('bast_number')->nullable(false)->change();
        });
    }
};
