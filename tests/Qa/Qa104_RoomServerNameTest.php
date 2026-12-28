<?php

namespace Tests\Qa;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Location;
use Tests\QaTestCase;

/** "Gudang IT" berganti nama menjadi "ROOM SERVER": lokasi yang sama, aset di dalamnya tidak berpindah. */
class Qa104_RoomServerNameTest extends QaTestCase
{
    private function runRename(): void
    {
        (require database_path('migrations/2026_12_28_000001_rename_gudang_it_to_room_server.php'))->up();
    }

    private function clearNames(): void
    {
        Location::whereRaw("lower(trim(name)) in ('gudang it', 'room server')")->get()->each->delete();
    }

    public function test_location_is_renamed_and_its_assets_stay_in_it(): void
    {
        $this->clearNames();
        $location = Location::create(['name' => 'Gudang IT', 'branch' => 'Pusat']);
        $other = Location::create(['name' => 'Gudang IT Palu', 'branch' => 'Palu']);
        $category = Category::where('code_prefix', 'NB')->firstOrFail();
        $asset = Asset::create(['asset_tag' => Asset::generateTag($category), 'category_id' => $category->id, 'brand' => 'Lenovo', 'model' => 'QA104',
            'status' => 'available', 'condition' => 'good', 'location_id' => $location->id]);

        $this->runRename();
        $this->runRename();                                                                     // aman dijalankan ulang

        $this->assertSame('ROOM SERVER', $asset->fresh()->location->name);
        $this->assertSame($location->id, $asset->fresh()->location_id);
        $this->assertSame('Pusat', $location->fresh()->branch);
        $this->assertSame('Gudang IT Palu', $other->fresh()->name);
    }

    public function test_rename_is_skipped_when_room_server_already_exists(): void
    {
        $this->clearNames();
        $old = Location::create(['name' => 'Gudang IT', 'branch' => 'Pusat']);
        Location::create(['name' => 'Room Server', 'branch' => 'Pusat']);

        $this->runRename();

        $this->assertSame('Gudang IT', $old->fresh()->name);
        $this->assertSame(1, Location::whereRaw("lower(name) = 'room server'")->count());
    }

    public function test_no_screen_or_document_text_still_says_gudang_it(): void
    {
        foreach ([app_path(), resource_path('views')] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $this->assertDoesNotMatchRegularExpression('/gudang it\b/i', file_get_contents($file->getPathname()), $file->getPathname());
                }
            }
        }
    }
}
