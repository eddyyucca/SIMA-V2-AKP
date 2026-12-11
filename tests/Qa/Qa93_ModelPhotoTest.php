<?php

namespace Tests\Qa;

use App\Models\Asset;
use App\Models\AssetModel;
use Illuminate\Support\Facades\DB;
use Tests\QaTestCase;

/** Foto Model otomatis tampil di semua aset yang memakai Model itu dan menimpa foto aset; aset lama ditautkan lewat assets:link-models. */
class Qa93_ModelPhotoTest extends QaTestCase
{
    private function modeled(): Asset
    {
        return Asset::whereNotNull('asset_model_id')->firstOrFail();
    }

    public function test_model_photo_is_shown_on_every_asset_of_that_model_and_overrides_asset_photo(): void
    {
        $a = $this->modeled();
        $m = AssetModel::findOrFail($a->asset_model_id);
        $m->update(['photo_path' => 'models/foto-model.png']);

        $siblings = Asset::where('asset_model_id', $m->id)->get();
        $this->assertNotEmpty($siblings);
        foreach ($siblings as $s) {
            $this->assertSame('models/foto-model.png', $s->displayPhoto(), "aset {$s->asset_tag}");
        }

        // foto milik aset sendiri tidak mengalahkan foto Model
        $a->update(['photo_path' => 'assets/foto-aset.png']);
        $this->assertSame('models/foto-model.png', $a->fresh()->displayPhoto());
    }

    public function test_asset_photo_is_used_only_when_model_has_no_photo(): void
    {
        $a = $this->modeled();
        AssetModel::whereKey($a->asset_model_id)->update(['photo_path' => null]);
        $a->update(['photo_path' => 'assets/foto-aset.png']);
        $this->assertSame('assets/foto-aset.png', $a->fresh()->displayPhoto());

        $a->update(['photo_path' => null]);
        $this->assertNull($a->fresh()->displayPhoto());
    }

    public function test_link_models_command_attaches_legacy_assets(): void
    {
        $a = $this->modeled();
        $brandId = $a->brand_id;
        $name = $a->model;
        DB::table('assets')->where('id', $a->id)->update(['asset_model_id' => null]);

        $this->artisan('assets:link-models', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($a->fresh()->asset_model_id, 'dry-run tidak boleh menyimpan');

        $this->artisan('assets:link-models')->assertSuccessful();
        $fresh = $a->fresh();
        $this->assertNotNull($fresh->asset_model_id);
        $this->assertSame($brandId, $fresh->brand_id);
        $this->assertSame($name, $fresh->model);
    }
}
