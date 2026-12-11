<?php

namespace Tests\Requisition;

use Tests\RequisitionTestCase;

/** Tombol Kembali di setiap halaman ITERA (kecuali beranda) dan loading di semua halaman, tanpa menggantung pada unduhan. */
class BackAndLoadingTest extends RequisitionTestCase
{
    public function test_inner_pages_have_back_button_and_loading_while_home_has_only_loading(): void
    {
        $user = $this->makeUser('user');

        foreach (['/requisition/saya', '/requisition/requests/create'] as $url) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('data-back', $html, $url);
            $this->assertStringContainsString('id="akp-pageload"', $html, $url);
        }

        $home = $this->actingAs($this->makeUser('admin'))->get('/requisition')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-back', $home);
        $this->assertStringContainsString('id="akp-pageload"', $home);
    }

    public function test_loading_script_skips_downloads_and_has_a_timeout(): void
    {
        $js = view('filament.loading-bar')->render();

        $this->assertStringContainsString('hasAttribute(\'download\')', $js);
        $this->assertStringContainsString('isDownloadUrl', $js);
        $this->assertStringContainsString('navigating(15000)', $js);
        $this->assertStringContainsString('failsafe(5000)', $js);
        foreach (['/agent/ekspor/', '/reports/', '/labels/', '/requisition/requests/', '/bast'] as $path) {
            $this->assertStringContainsString(str_replace('/', '\\/', $path), $js);
        }
    }
}
