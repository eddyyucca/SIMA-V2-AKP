<?php

namespace Tests\Qa;

use App\Filament\Resources\Accessories\Pages\ManageAccessories;
use App\Models\Accessory;
use App\Models\AccessoryHandover;
use App\Models\Employee;
use App\Support\AccessoryBastDocument;
use App\Support\Signature;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Tanda tangan digital: dipotong pas ke coretan, dan 3 kolom (Diserahkan / Diterima / Mengetahui) pada bukti serah terima barang pendukung. */
class Qa100_HandoverSignaturesTest extends QaTestCase
{
    /** PNG transparan lebar (seperti kanvas lama 1600×160) dengan satu coretan kecil di tengah. */
    private function wideSignature(): string
    {
        $im = imagecreatetruecolor(1600, 160);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);
        imagesetthickness($im, 3);
        imageline($im, 760, 90, 840, 70, imagecolorallocate($im, 17, 17, 17));
        ob_start(); imagepng($im); $bin = ob_get_clean(); imagedestroy($im);
        return 'data:image/png;base64,' . base64_encode($bin);
    }

    public function test_signature_is_trimmed_to_its_strokes(): void
    {
        Storage::fake('local');
        $path = Signature::store($this->wideSignature(), 'test');
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertLessThan(120, $w, 'ruang kosong kiri-kanan dibuang');
        $this->assertLessThan(50, $h);

        $this->assertNull(Signature::store('data:image/png;base64,bm90LWEtcG5n', 'x'), 'bukan PNG ditolak');
        $this->assertNull(Signature::store(null, 'x'));
    }

    public function test_stock_out_saves_three_signatures_and_prints_them(): void
    {
        Storage::fake('local');
        $this->as($this->staff());
        $acc = Accessory::create(['name' => 'Mouse Q100', 'brand_model' => 'Logitech', 'qty_total' => 5, 'min_qty' => 0]);
        $emp = Employee::where('status', 'active')->firstOrFail();
        $sig = $this->wideSignature();

        Livewire::test(ManageAccessories::class)->callAction('stock_out_header', [
            'lines' => [['item_id' => $acc->id, 'qty' => 1]], 'target' => 'employee', 'employee_id' => $emp->id,
            'sign_giver' => $sig, 'sign_receiver' => $sig, 'sign_known' => $sig,
        ])->assertHasNoActionErrors();

        $h = AccessoryHandover::latest('id')->first();
        $this->assertSame(['giver', 'receiver', 'known'], array_keys($h->meta['signatures']));
        foreach ($h->meta['signatures'] as $p) Storage::disk('local')->assertExists($p);
        $this->assertCount(3, array_filter(AccessoryBastDocument::signatures($h)), 'ketiga kolom tercetak');
        $html = view('pdf.accessory-bast', ['d' => AccessoryBastDocument::build($h) + ['sigs' => AccessoryBastDocument::signatures($h)]])->render();
        $this->assertSame(3, substr_count($html, 'alt="Tanda tangan"'));
        foreach (['Diserahkan (IT)', 'Diterima', 'Mengetahui'] as $col) $this->assertStringContainsString($col, $html);

        // semua pihak sudah tanda tangan -> langsung jadi dokumen TTD (tanpa unggah)
        $this->assertSame(1, $h->files()->count());
        $f = $h->files()->first();
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($f->path));
        $this->assertSame('Ditandatangani digital di aplikasi', $f->note);
    }

    public function test_partial_signatures_keep_the_print_and_upload_flow(): void
    {
        Storage::fake('local');
        $this->as($this->staff());
        $acc = Accessory::create(['name' => 'Headset Q100', 'brand_model' => 'Jabra', 'qty_total' => 3, 'min_qty' => 0]);
        $emp = Employee::where('status', 'active')->firstOrFail();
        Livewire::test(ManageAccessories::class)->callAction('stock_out_header', [
            'lines' => [['item_id' => $acc->id, 'qty' => 1]], 'target' => 'employee', 'employee_id' => $emp->id,
            'sign_giver' => $this->wideSignature(), 'sign_receiver' => $this->wideSignature(),
        ])->assertHasNoActionErrors()->assertNotified();
        $h = AccessoryHandover::latest('id')->first();
        $this->assertCount(2, $h->meta['signatures']);
        $this->assertSame(0, $h->files()->count(), 'Mengetahui belum tanda tangan: tetap cetak & unggah');
    }

    public function test_stock_out_without_signatures_still_works(): void
    {
        $this->as($this->staff());
        $acc = Accessory::create(['name' => 'Keyboard Q100', 'brand_model' => 'HP', 'qty_total' => 3, 'min_qty' => 0]);
        $emp = Employee::where('status', 'active')->firstOrFail();
        Livewire::test(ManageAccessories::class)->callAction('stock_out_header', [
            'lines' => [['item_id' => $acc->id, 'qty' => 1]], 'target' => 'employee', 'employee_id' => $emp->id,
        ])->assertHasNoActionErrors();
        $h = AccessoryHandover::latest('id')->first();
        $this->assertNull($h->meta);
        $this->assertSame(0, $h->files()->count());
        $this->assertSame([null, null, null], AccessoryBastDocument::signatures($h), 'kolom kosong = tanda tangan manual');
    }
}
