<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggal beli & No. PO pembelian terakhir pada barang stok, mendampingi harga dan vendor terakhir yang sudah ada.
 * Barang hasil impor tidak punya riwayat pembelian, jadi keduanya harus bisa disimpan di barangnya sendiri.
 * Lisensi sudah punya tanggal beli; yang belum ada hanya No. PO.
 */
return new class extends Migration
{
    private const TABLES = ['accessories' => 'App\\Models\\Accessory', 'consumables' => 'App\\Models\\Consumable', 'components' => 'App\\Models\\Component'];

    public function up(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->date('purchase_date')->nullable();
                $t->string('reference_no')->nullable();
            });
        }
        Schema::table('licenses', fn (Blueprint $t) => $t->string('po_pr_no')->nullable());

        $this->backfill();
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['purchase_date', 'reference_no']));
        }
        Schema::table('licenses', fn (Blueprint $t) => $t->dropColumn('po_pr_no'));
    }

    /** Isi awal dari pembelian terbaru tiap barang (urutannya sama dengan HasPurchases::latestReceipt). */
    private function backfill(): void
    {
        foreach (self::TABLES as $table => $model) {
            $latest = DB::table('stock_receipts')->where('stockable_type', $model)->orderBy('received_at')->orderBy('id')
                ->get(['stockable_id', 'received_at', 'reference_no'])->keyBy('stockable_id');
            foreach ($latest as $id => $r) {
                DB::table($table)->where('id', $id)->update(['purchase_date' => $r->received_at, 'reference_no' => $r->reference_no]);
            }
        }
    }
};
