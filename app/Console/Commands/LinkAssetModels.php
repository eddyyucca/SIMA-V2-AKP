<?php

namespace App\Console\Commands;

use App\Models\Asset;
use Illuminate\Console\Command;

/** Tautkan aset lama yang belum punya relasi Model (asset_model_id kosong) berdasarkan teks merek + model, supaya foto Model ikut tampil. */
class LinkAssetModels extends Command
{
    protected $signature = 'assets:link-models {--dry-run : hanya hitung, tidak menyimpan}';
    protected $description = 'Tautkan aset tanpa relasi Model ke master Model (dari teks merek & model) agar foto Model tampil di aset';

    public function handle(): int
    {
        $q = Asset::withTrashed()->whereNull('asset_model_id')->whereNotNull('model')->where('model', '!=', '')
            ->where(fn ($w) => $w->whereNotNull('brand_id')->orWhere(fn ($x) => $x->whereNotNull('brand')->where('brand', '!=', '')));

        $total = (clone $q)->count();
        $this->info("Aset tanpa relasi Model yang bisa ditautkan: {$total}");
        if ($this->option('dry-run') || $total === 0) return self::SUCCESS;

        $linked = 0;
        // simpan memicu logika "teks → master" di Asset::booted (membuat Model bila belum ada)
        // eachById: baris yang sudah ditautkan keluar dari saringan, jadi halaman berbasis offset akan melewatkan sebagian data
        $q->eachById(function (Asset $a) use (&$linked) {
            $a->save();
            if ($a->asset_model_id) $linked++;
        });
        $this->info("Berhasil ditautkan: {$linked}");

        $without = Asset::withTrashed()->whereNull('asset_model_id')->count();
        if ($without) $this->warn("Masih {$without} aset tanpa Model (merek atau nama model kosong) — lengkapi manual.");

        return self::SUCCESS;
    }
}
