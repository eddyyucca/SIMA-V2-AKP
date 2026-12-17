<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Thumbnail foto (disk public). Tabel/daftar tidak boleh memuat foto asli (bisa beberapa MB) hanya untuk lingkaran kecil.
 *
 * Berkas dibuat sekali di storage/app/public/_thumbs/{ukuran}/{hash}.jpg lalu dilayani statis oleh Apache (cache browser 7 hari).
 * Bila belum ada, url() menunjuk rute yang membuatnya saat pertama dibuka.
 */
class Thumb
{
    public const SIZES = [64, 96, 160, 320, 480];

    public static function relative(string $path, int $size): string
    {
        return '_thumbs/' . $size . '/' . md5($path) . '.jpg';
    }

    /** URL thumbnail (relatif terhadap host saat ini); null bila tidak ada foto. */
    public static function url(?string $path, int $size = 96): ?string
    {
        if (! $path || str_contains($path, '..')) return null;
        $disk = Storage::disk('public');
        $thumb = self::relative($path, $size);
        $v = '';
        if ($disk->exists($thumb)) {
            $v = '?v=' . $disk->lastModified($thumb);
            return url('/storage/' . $thumb) . $v;
        }
        return route('thumb', ['size' => $size, 'path' => $path]);
    }

    /** Buat (bila perlu) lalu kembalikan path relatif thumbnail di disk public; null bila foto asli tidak ada/rusak. */
    public static function make(string $path, int $size = 96): ?string
    {
        if (! in_array($size, self::SIZES, true) || str_contains($path, '..')) return null;
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) return null;
        $thumb = self::relative($path, $size);
        if ($disk->exists($thumb) && $disk->lastModified($thumb) >= $disk->lastModified($path)) return $thumb;

        $src = @imagecreatefromstring($disk->get($path));
        if (! $src) return null;
        $w = imagesx($src); $h = imagesy($src);
        $side = min($w, $h);                                           // potong persegi dari tengah (tampilan lingkaran/persegi)
        $dst = imagecreatetruecolor($size, $size);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   // latar putih untuk PNG transparan
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);
        ob_start(); imagejpeg($dst, null, 82); $jpg = (string) ob_get_clean();
        imagedestroy($src); imagedestroy($dst);
        $disk->put($thumb, $jpg, 'public');
        return $thumb;
    }
}
