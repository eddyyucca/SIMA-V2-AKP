<?php

namespace App\Console\Commands;

use App\Support\Thumb;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MakePhotoThumbs extends Command
{
    protected $signature = 'photos:thumbs {--size=* : Ukuran (bawaan 96 dan 480)}';
    protected $description = 'Buat thumbnail untuk foto aset & model yang sudah ada (aman diulang; yang sudah ada dilewati).';

    public function handle(): int
    {
        $sizes = array_map('intval', $this->option('size') ?: [96, 480]);
        $paths = collect(['assets', 'asset_models', 'accessories'])
            ->flatMap(fn ($t) => DB::table($t)->whereNotNull('photo_path')->where('photo_path', '!=', '')->pluck('photo_path'))->unique()->values();
        $made = 0;
        foreach ($paths as $p) foreach ($sizes as $s) { if (Thumb::make($p, $s)) $made++; }
        $this->info("Selesai: {$paths->count()} foto, {$made} thumbnail siap.");
        return self::SUCCESS;
    }
}
