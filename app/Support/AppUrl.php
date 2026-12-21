<?php

namespace App\Support;

/** Alamat utama aplikasi (mis. https://asset.lameruru.web.id) untuk tautan di QR, dokumen, dan notifikasi antrean. */
class AppUrl
{
    public static function base(): string
    {
        foreach ([config('app.public_url'), config('app.url')] as $u) {
            $u = rtrim(trim((string) $u), '/');
            if ($u !== '' && preg_match('#^https?://[^/\s]+#i', $u)) return $u;
        }
        return 'http://localhost';
    }
}
