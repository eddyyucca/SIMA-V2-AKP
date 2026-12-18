<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Tanda tangan digital (PNG transparan dari SignaturePad).
 *
 * Gambar selalu dipotong pas ke coretannya (ruang kosong kanvas dibuang) supaya di kolom tanda tangan PDF
 * hasilnya mengisi kotak, bukan garis kecil di tengah kanvas yang lebar. Berlaku juga untuk file lama saat dirender.
 */
class Signature
{
    private const PREFIX = 'data:image/png;base64,';
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const PAD = 6;   // piksel ruang di sekeliling coretan setelah dipotong

    /** Simpan data URL PNG ke disk local; kembalikan path, atau null bila kosong / bukan PNG yang sah. */
    public static function store(?string $dataUrl, string $who): ?string
    {
        if (! $dataUrl || ! str_starts_with($dataUrl, self::PREFIX)) return null;
        $bin = base64_decode(substr($dataUrl, strlen(self::PREFIX)), true);
        if ($bin === false || $bin === '' || strlen($bin) > self::MAX_BYTES || ! str_starts_with($bin, "\x89PNG")) return null;
        $bin = self::trim($bin) ?? $bin;
        $path = 'signatures/' . now()->format('Ym') . '/' . $who . '-' . bin2hex(random_bytes(8)) . '.png';
        Storage::disk('local')->put($path, $bin);
        return $path;
    }

    /** Data URI untuk ditanam di PDF (sudah dipotong pas); null bila file tidak ada. */
    public static function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) return null;
        $bin = Storage::disk('local')->get($path);
        return self::PREFIX . base64_encode(self::trim($bin) ?? $bin);
    }

    /** Buang tepi transparan (dengan sedikit ruang). null bila GD tidak tersedia, gambar rusak, atau kanvas kosong. */
    public static function trim(string $png): ?string
    {
        if (! function_exists('imagecreatefromstring')) return null;
        $im = @imagecreatefromstring($png);
        if (! $im) return null;
        $w = imagesx($im); $h = imagesy($im);
        $x0 = $w; $y0 = $h; $x1 = -1; $y1 = -1;
        // cari kotak coretan: piksel yang tidak (hampir) transparan; dilangkahi 2 px agar cepat pada kanvas besar
        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                if (((imagecolorat($im, $x, $y) >> 24) & 0x7F) < 120) {
                    if ($x < $x0) $x0 = $x; if ($x > $x1) $x1 = $x;
                    if ($y < $y0) $y0 = $y; if ($y > $y1) $y1 = $y;
                }
            }
        }
        if ($x1 < 0) { imagedestroy($im); return null; }
        $x0 = max(0, $x0 - self::PAD); $y0 = max(0, $y0 - self::PAD);
        $x1 = min($w - 1, $x1 + self::PAD); $y1 = min($h - 1, $y1 + self::PAD);
        if ($x0 === 0 && $y0 === 0 && $x1 === $w - 1 && $y1 === $h - 1) { imagedestroy($im); return $png; }

        $out = imagecreatetruecolor($x1 - $x0 + 1, $y1 - $y0 + 1);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopy($out, $im, 0, 0, $x0, $y0, $x1 - $x0 + 1, $y1 - $y0 + 1);
        ob_start();
        imagepng($out);
        $bin = ob_get_clean();
        imagedestroy($im); imagedestroy($out);
        return $bin ?: null;
    }
}
