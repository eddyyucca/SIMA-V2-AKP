<?php

namespace Tests\Qa;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Foto aset harus dimuat dari alamat yang sedang dibuka, bukan dari APP_URL yang bisa berbeda dari domain yang dipakai. */
class Qa74_PublicDiskUrlTest extends TestCase
{
    public function test_public_disk_urls_are_relative_so_photos_load_on_any_host(): void
    {
        config(['app.url' => 'https://domain-lain.example']);

        $this->assertSame('/storage/assets/foto.jpg', Storage::disk('public')->url('assets/foto.jpg'));
    }
}
