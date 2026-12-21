<?php

namespace Tests\Qa;

use App\Models\Asset;
use App\Services\LabelService;
use App\Support\AppUrl;
use Tests\TestCase;

/** Barcode/QR dan tautan keluar memakai alamat utama (PUBLIC_URL), bukan APP_URL domain uji. */
class Qa78_PublicUrlTest extends TestCase
{
    public function test_qr_link_uses_public_url_and_is_still_scannable(): void
    {
        config(['labels.qr_mode' => 'url', 'app.url' => 'https://sima-v2.lameruru.web.id', 'app.public_url' => 'https://asset.lameruru.web.id/']);

        $this->assertSame('https://asset.lameruru.web.id', AppUrl::base());
        $this->assertSame('https://asset.lameruru.web.id/s/AKP-IT-NB-0001', LabelService::qrPayload('AKP-IT-NB-0001'));
        $this->assertSame('AKP-IT-NB-0001', Asset::extractCode(LabelService::qrPayload('AKP-IT-NB-0001')));
        // label lama yang tercetak dengan domain uji tetap terbaca (kode diambil dari tautan, host diabaikan)
        $this->assertSame('AKP-IT-NB-0001', Asset::extractCode('https://sima-v2.lameruru.web.id/s/AKP-IT-NB-0001'));
    }

    public function test_falls_back_to_app_url_when_public_url_is_empty_or_invalid(): void
    {
        config(['app.url' => 'https://asset.lameruru.web.id/', 'app.public_url' => null]);
        $this->assertSame('https://asset.lameruru.web.id', AppUrl::base());

        config(['app.public_url' => 'bukan-url']);
        $this->assertSame('https://asset.lameruru.web.id', AppUrl::base());

        config(['app.url' => '', 'app.public_url' => '']);
        $this->assertSame('http://localhost', AppUrl::base());
    }

    public function test_production_compose_defaults_the_public_url_to_the_main_domain(): void
    {
        $compose = file_get_contents(base_path('deploy/portainer/docker-compose.git.yml'));
        $this->assertStringContainsString('PUBLIC_URL: ${PUBLIC_URL:-https://asset.lameruru.web.id}', $compose);
    }

    public function test_main_domain_is_the_code_default_so_qr_does_not_depend_on_server_env(): void
    {
        $this->assertStringContainsString("'public_url' => env('PUBLIC_URL', 'https://asset.lameruru.web.id')", file_get_contents(config_path('app.php')));
    }
}
