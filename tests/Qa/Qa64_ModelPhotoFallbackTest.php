<?php

namespace Tests\Qa;

use App\Models\Asset;
use App\Models\AssetModel;
use Tests\QaTestCase;

class Qa64_ModelPhotoFallbackTest extends QaTestCase
{
    public function test_model_photo_overrides_the_asset_photo_and_asset_photo_is_the_fallback(): void
    {
        $a = Asset::whereNotNull('asset_model_id')->firstOrFail();
        $a->update(['photo_path' => null]);
        AssetModel::whereKey($a->asset_model_id)->update(['photo_path' => 'models/contoh.png']);

        $this->assertSame('models/contoh.png', $a->fresh()->displayPhoto());          // tanpa foto sendiri -> foto model

        $a->update(['photo_path' => 'assets/photos/sendiri.png']);
        $this->assertSame('models/contoh.png', $a->fresh()->displayPhoto());          // foto Model menimpa foto aset

        AssetModel::whereKey($a->asset_model_id)->update(['photo_path' => null]);
        $this->assertSame('assets/photos/sendiri.png', $a->fresh()->displayPhoto());  // Model tanpa foto -> foto aset dipakai

        $a->update(['photo_path' => null]);
        AssetModel::whereKey($a->asset_model_id)->update(['photo_path' => null]);
        $this->assertNull($a->fresh()->displayPhoto());
    }
}
