<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indeks performa (hanya menambah, aman diulang).
 *  1. Postgres TIDAK membuat indeks otomatis untuk kolom *_id (kunci asing). Tanpa indeks, setiap filter/join/hitungan
 *     (mis. aset per model, aset per pemegang, riwayat serah terima) memindai seluruh tabel.
 *  2. Indeks trigram untuk pencarian "mengandung teks" (ILIKE '%…%') pada kolom yang dicari di daftar Aset/Model/Karyawan.
 */
return new class extends Migration {
    public $withinTransaction = false;   // CREATE INDEX di tabel besar tidak boleh membatalkan seluruh migrasi bila satu gagal

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') return;

        // 1. kolom *_id yang belum ada di indeks mana pun
        $cols = DB::select("
            select c.table_name t, c.column_name col
            from information_schema.columns c
            join information_schema.tables tb on tb.table_schema = c.table_schema and tb.table_name = c.table_name and tb.table_type = 'BASE TABLE'
            where c.table_schema = current_schema() and c.column_name like '%\\_id' and c.data_type in ('bigint', 'integer')
              and c.table_name not in ('migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs')
              and not exists (
                select 1 from pg_index i join pg_class cl on cl.oid = i.indrelid join pg_namespace n on n.oid = cl.relnamespace
                join pg_attribute a on a.attrelid = cl.oid and a.attnum = any(i.indkey)
                where n.nspname = c.table_schema and cl.relname = c.table_name and a.attname = c.column_name)
        ");
        foreach ($cols as $c) {
            $name = substr("idx_{$c->t}_{$c->col}", 0, 63);
            try { DB::statement(sprintf('create index if not exists "%s" on "%s" ("%s")', $name, $c->t, $c->col)); }
            catch (\Throwable $e) { report($e); }
        }

        // 2. trigram: butuh ekstensi pg_trgm (dilewati bila akun database tidak boleh membuatnya)
        try { DB::statement('create extension if not exists pg_trgm'); } catch (\Throwable $e) { report($e); return; }
        foreach ([
            'assets' => ['asset_tag', 'serial_number', 'brand', 'model'],
            'asset_models' => ['name'],
            'employees' => ['name', 'nik'],
            'components' => ['name'],
            'accessories' => ['name'],
            'consumables' => ['name'],
        ] as $table => $columns) {
            foreach ($columns as $col) {
                // ekspresi sama persis dengan yang dibuat pencarian tabel Filament: lower("kolom"::text) like …
                try { DB::statement(sprintf('create index if not exists "%s" on "%s" using gin ((lower("%s"::text)) gin_trgm_ops)', substr("trgm_{$table}_{$col}", 0, 63), $table, $col)); }
                catch (\Throwable $e) { report($e); }
            }
        }
    }

    public function down(): void
    {
        // indeks aman dibiarkan; tidak ada data yang diubah
    }
};
