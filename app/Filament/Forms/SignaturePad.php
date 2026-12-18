<?php

namespace App\Filament\Forms;

use App\Support\BastDocument;
use Closure;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

class SignaturePad extends Field
{
    protected string $view = 'filament.forms.signature-pad';

    protected int $padHeight = 170;

    /** Tinggi kotak tanda tangan (px). Tiga kotak berdampingan memakai kotak lebih pendek agar modal tidak terlalu tinggi. */
    public function padHeight(int $px): static
    {
        $this->padHeight = max(100, min(260, $px));
        return $this;
    }

    public function getPadHeight(): int
    {
        return $this->padHeight;
    }

    /** Beberapa kotak tanda tangan berdampingan (satu kolom per pihak, bertumpuk di layar sempit). */
    public static function row(array $pads): Grid
    {
        return Grid::make(['default' => 1, 'md' => count($pads)])->schema($pads)->columnSpanFull();
    }

    /**
     * Tiga kolom tanda tangan bukti serah terima barang pendukung (stok keluar / serah terima / pengembalian):
     * Diserahkan, Diterima, Mengetahui. Nama "Mengetahui" diambil dari Pengaturan BAST (bast_acc_known).
     * $isReturn: closure(Get) -> bool untuk form yang jenisnya bisa berganti (Serah Terima / Pengembalian).
     */
    public static function handover(?Closure $isReturn = null): Section
    {
        $ret = fn ($get) => $isReturn ? (bool) $isReturn($get) : false;
        $known = trim((string) BastDocument::setting('bast_acc_known'));
        return Section::make('Tanda tangan')->compact()->columnSpanFull()
            ->description('Opsional. ' . ($known !== '' ? 'Ketiga' : 'Kedua') . ' pihak tanda tangan di sini → dokumen langsung tersimpan sebagai Sudah TTD. Belum lengkap → cetak lalu unggah scan seperti biasa.')
            ->schema([static::row([
            static::make('sign_giver')->padHeight(130)->label(fn (\Filament\Schemas\Components\Utilities\Get $get) => $ret($get) ? 'Dikembalikan' : 'Diserahkan (IT)'),
            static::make('sign_receiver')->padHeight(130)->label(fn (\Filament\Schemas\Components\Utilities\Get $get) => $ret($get) ? 'Diterima (IT)' : 'Diterima'),
            static::make('sign_known')->padHeight(130)->label('Mengetahui')      // nama di bawah kotak supaya label tidak terlipat dan kotaknya sejajar
                ->helperText($known !== '' ? $known : 'Nama "Mengetahui" belum diisi di Pengaturan BAST.'),
        ])]);
    }

    /** Ambil data tanda tangan dari data form untuk AccessoryHandoverService. */
    public static function handoverData(array $data): array
    {
        return array_filter(['giver' => $data['sign_giver'] ?? null, 'receiver' => $data['sign_receiver'] ?? null, 'known' => $data['sign_known'] ?? null]);
    }
}
