<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use SoftDeletes, Audited, \App\Models\Concerns\BumpsDataVersion;
    protected $guarded = [];

    /** Lokasi stok Tim IT, tujuan bawaan saat aset ditarik dari sebuah lokasi. */
    public static function stockId(): ?int
    {
        return static::whereRaw('lower(trim(name)) = ?', [mb_strtolower(AssetAssignment::STOCK_NAME)])->value('id');
    }
}
