<?php

namespace App\Filament\Support;

use App\Models\Asset;

/** Daftar pilihan RAM / HDD / SSD (aset) untuk form pasang & lepas. */
class PartOptions
{
    public static function label(Asset $a): string { return $a->asset_tag . ' — ' . static::describe($a); }

    /** Deskripsi tanpa kode aset: kapasitas, merek, model, serial. */
    public static function describe(Asset $a, bool $withSerial = true): string
    {
        $cap = $a->capacity_gb ? ($a->capacity_gb >= 1000 && $a->capacity_gb % 1000 === 0 ? ($a->capacity_gb / 1000) . ' TB' : $a->capacity_gb . ' GB') : null;
        return trim(implode(' ', array_filter([$cap, $a->brand, $a->model])) . ($withSerial && $a->serial_number ? ' · SN ' . $a->serial_number : ''));
    }

    /** RAM/HDD/SSD yang Tersedia dan belum terpasang. */
    public static function available(): array
    {
        return Asset::active()->with('category')->where('status', 'available')->whereNull('parent_asset_id')
            ->whereHas('category', fn ($q) => $q->whereIn('code_prefix', array_keys(Asset::PART_KINDS)))
            ->orderBy('asset_tag')->get()->mapWithKeys(fn (Asset $a) => [$a->id => static::label($a)])->all();
    }

    public static function installedIn(Asset $parent): array
    {
        return $parent->children()->orderBy('asset_tag')->get()->mapWithKeys(fn (Asset $a) => [$a->id => static::label($a)])->all();
    }

    /** Form "Pasang / Ganti RAM, HDD, SSD" pada halaman laptop / PC. */
    public static function installFields(Asset $parent): array
    {
        return [
            \Filament\Forms\Components\Select::make('install_ids')->label('Dipasang (aset RAM / HDD / SSD)')->multiple()->searchable()->native(false)->options(fn () => static::available())
                ->helperText('Belum ada? Tambahkan lewat Aset → kategori RAM / Hard Disk (HDD) / SSD (kode RAM-, HDD-, SSD-).'),
            \Filament\Forms\Components\Select::make('remove_ids')->label('Dilepas / diganti (opsional)')->multiple()->native(false)->options(fn () => static::installedIn($parent))
                ->helperText('Mis. RAM 8 GB lama yang diganti dengan RAM 16 GB.'),
            \Filament\Forms\Components\Select::make('condition')->label('Kondisi komponen yang dilepas')->native(false)->default('good')
                ->options(['good' => 'Baik — kembali ke stok tersedia', 'broken' => 'Rusak — tandai Rusak Berat']),
            \Filament\Forms\Components\Select::make('reason')->label('Alasan')->options(\App\Models\AccessoryHandover::INSTALL_REASONS)->required()->native(false)->default('Upgrade'),
            \Filament\Forms\Components\Select::make('pic_id')->label('Peminta (opsional)')->searchable()->native(false)->options(fn () => \App\Models\Employee::optionsWithNik(true)),
            \Filament\Forms\Components\Textarea::make('notes')->label('Catatan (opsional)')->rows(2),
        ];
    }
}
