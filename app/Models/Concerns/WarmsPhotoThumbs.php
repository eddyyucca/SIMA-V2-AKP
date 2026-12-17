<?php

namespace App\Models\Concerns;

use App\Support\Thumb;

/** Thumbnail dibuat segera setelah respons terkirim saat foto berubah, supaya tampilan daftar pertama sudah cepat. */
trait WarmsPhotoThumbs
{
    public static function bootWarmsPhotoThumbs(): void
    {
        static::saved(function ($m) {
            if ($m->photo_path && ($m->wasRecentlyCreated || $m->wasChanged('photo_path'))) {
                $path = $m->photo_path;
                dispatch(function () use ($path) { foreach ([96, 480] as $s) Thumb::make($path, $s); })->afterResponse();
            }
        });
    }
}
