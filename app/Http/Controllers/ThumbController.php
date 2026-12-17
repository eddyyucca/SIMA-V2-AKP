<?php

namespace App\Http\Controllers;

use App\Support\Thumb;
use Illuminate\Support\Facades\Storage;

class ThumbController extends Controller
{
    public function show(int $size, string $path)
    {
        abort_unless(in_array($size, Thumb::SIZES, true), 404);
        $thumb = Thumb::make($path, $size);
        abort_unless($thumb, 404);
        return response()->file(Storage::disk('public')->path($thumb), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }
}
