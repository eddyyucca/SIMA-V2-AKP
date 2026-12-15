<?php

namespace Tests\Qa;

use App\Models\Asset;
use App\Models\Category;
use App\Services\AssetPartService;
use InvalidArgumentException;
use Tests\QaTestCase;

/** RAM / HDD / SSD sebagai aset (induk-anak): kode RAM-/HDD-/SSD-, pasang & lepas, spesifikasi laptop ikut berubah. */
class Qa96_AssetPartsTest extends QaTestCase
{
    private function part(string $prefix, int $gb, array $o = []): Asset
    {
        $cat = Category::where('code_prefix', $prefix)->firstOrFail();

        return Asset::create($o + ['asset_tag' => Asset::generateTag($cat), 'category_id' => $cat->id, 'capacity_gb' => $gb, 'status' => 'available', 'condition' => 'good']);
    }

    public function test_part_categories_exist_with_the_requested_prefixes(): void
    {
        foreach (['RAM', 'HDD', 'SSD'] as $p) {
            $cat = Category::where('code_prefix', $p)->where('type', 'asset')->first();
            $this->assertNotNull($cat, "kategori {$p}");
            $this->assertMatchesRegularExpression('/-' . $p . '-\d{4}$/', Asset::generateTag($cat));
        }
    }

    public function test_installing_parts_updates_laptop_spec_and_follows_holder(): void
    {
        $this->as($this->admin());
        $lap = $this->held();
        $ram = $this->part('RAM', 16, ['specs' => 'DDR4 3200']);
        $ssd = $this->part('SSD', 512, ['specs' => 'NVMe']);
        $svc = app(AssetPartService::class);
        $svc->install($lap, $ram);
        $svc->install($lap, $ssd);

        $lap->refresh(); $ram->refresh();
        $this->assertSame('16 GB DDR4', $lap->spec_data['ram']);
        $this->assertSame('SSD NVMe 512 GB', $lap->spec_data['hdd']);
        $this->assertSame($lap->id, $ram->parent_asset_id);
        $this->assertSame('deployed', $ram->status);
        $this->assertSame($lap->employee_id, $ram->employee_id);
        $this->assertSame(2, $lap->children()->count());
    }

    public function test_each_change_creates_an_installation_document_with_spec_changes(): void
    {
        $this->as($this->admin());
        $lap = $this->held();
        $old = $this->part('RAM', 8, ['specs' => 'DDR4']);
        $new = $this->part('RAM', 16, ['specs' => 'DDR4']);
        $svc = app(AssetPartService::class);
        $svc->install($lap, $old);

        $h = $svc->change($lap->refresh(), [$new->id], [['id' => $old->id, 'condition' => 'good']], 'Upgrade', 'Ganti RAM');
        $this->assertMatchesRegularExpression('#/IT/BPA/#', $h->bast_number);
        $this->assertSame('BUKTI PEMASANGAN ASSET', $h->title());
        $this->assertSame('install', $h->type);
        $this->assertSame(2, $h->items()->count());
        $this->assertSame([['key' => 'ram', 'label' => 'RAM', 'from' => '8 GB DDR4', 'to' => '16 GB DDR4']], $h->meta['spec_changes']);
        $this->assertSame('16 GB DDR4', $lap->refresh()->spec_data['ram']);
        $this->assertNotEmpty(\App\Support\AccessoryBastDocument::pdf($h)->output());
        $this->assertSame(2, $lap->installHandovers()->count());   // pemasangan awal + penggantian
    }

    public function test_installed_part_cannot_be_installed_twice_and_can_be_removed(): void
    {
        $this->as($this->admin());
        $lap = $this->held();
        $ram = $this->part('RAM', 8);
        $svc = app(AssetPartService::class);
        $svc->install($lap, $ram);

        try {
            $svc->install($this->freeAsset(), $ram->refresh());
            $this->fail('RAM yang masih terpasang tidak boleh dipasang lagi');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('masih terpasang', $e->getMessage());
        }

        $ret = $svc->uninstall($ram->refresh(), 'broken');
        $this->assertMatchesRegularExpression('#/IT/BLA/#', $ret->bast_number);
        $this->assertSame('BUKTI PELEPASAN ASSET', $ret->title());
        $this->assertNotEmpty(\App\Support\AccessoryBastDocument::pdf($ret)->output());
        $ram->refresh();
        $this->assertNull($ram->parent_asset_id);
        $this->assertSame('available', $ram->status);
        $this->assertSame('major_damage', $ram->condition);
    }

    public function test_parts_cannot_be_installed_on_non_computers(): void
    {
        $this->as($this->admin());
        $notPc = Asset::where('status', 'available')->whereHas('category', fn ($q) => $q->whereNotIn('code_prefix', ['NB', 'LPT', 'PC', 'RAM', 'HDD', 'SSD']))->firstOrFail();
        $this->expectException(InvalidArgumentException::class);
        app(AssetPartService::class)->install($notPc, $this->part('RAM', 8));
    }

    public function test_disposing_the_laptop_returns_its_parts_to_stock(): void
    {
        $this->as($this->admin());
        $lap = $this->held();
        $ram = $this->part('RAM', 8);
        app(AssetPartService::class)->install($lap, $ram);
        $lap->refresh()->update(['status' => 'disposed']);

        $ram->refresh();
        $this->assertNull($ram->parent_asset_id);
        $this->assertSame('available', $ram->status);
    }
}
