<?php

namespace App\Models\Concerns;

use App\Support\DataVersion;

/** Menaikkan versi data (lihat DataVersion) saat model disimpan/dihapus/dipulihkan, kecuali yang berubah hanya kolom ringan. */
trait BumpsDataVersion
{
    /** Kolom yang berubah terus-menerus tetapi tidak memengaruhi hitungan Dashboard/filter (mis. detak agen). */
    protected static array $dataVersionIgnore = ['updated_at', 'agent_last_seen', 'agent_status'];

    public static function bootBumpsDataVersion(): void
    {
        static::saved(function ($m) {
            if ($m->wasRecentlyCreated || array_diff(array_keys($m->getChanges()), static::$dataVersionIgnore) !== []) DataVersion::bump();
        });
        static::deleted(fn () => DataVersion::bump());
        if (method_exists(static::class, 'restored')) static::restored(fn () => DataVersion::bump());
    }
}
