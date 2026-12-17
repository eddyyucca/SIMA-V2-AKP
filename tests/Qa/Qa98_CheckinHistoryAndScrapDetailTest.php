<?php

namespace Tests\Qa;

use App\Filament\Resources\Assets\AssetResource;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Filament\Resources\Disposals\Pages\ManageDisposals;
use App\Mail\BastMail;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Services\AssetService;
use App\Services\DisposalService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\QaTestCase;

/**
 * Pengembalian aset hanya dicatat sebagai riwayat (tanpa BAST, tanda tangan, file, atau email),
 * dan daftar Scrap punya kolom SN serta detail pengajuan saat baris diklik.
 */
class Qa98_CheckinHistoryAndScrapDetailTest extends QaTestCase
{
    private function heldAsset(): Asset
    {
        $this->as($this->staff());
        $a = $this->freeAsset();
        app(AssetService::class)->checkout($a, $this->emp('Andi Saputra'), ['condition' => 'good']);
        return $a->fresh();
    }

    public function test_checkin_is_recorded_as_history_only_without_bast_signatures_or_mail(): void
    {
        $a = $this->heldAsset();
        $reservations = \App\Models\BastNumberReservation::count();
        Mail::fake();
        Livewire::test(ViewAsset::class, ['record' => $a->getKey()])
            ->mountAction('checkin')
            ->assertSchemaComponentDoesNotExist('signature_receiver', 'mountedActionSchema0')->assertSchemaComponentDoesNotExist('signature_it', 'mountedActionSchema0')
            ->setActionData(['condition' => 'minor_damage', 'notes' => 'Kembali karena resign'])
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Pengembalian dicatat di riwayat');

        $row = $a->assignments()->first();
        $this->assertSame('checkin', $row->type);
        $this->assertFalse($row->hasDocument());
        $this->assertNull($row->bast_number);
        $this->assertNull($row->bast_pdf_path);
        $this->assertNull($row->signature_receiver_path);
        $this->assertNull($row->signature_it_path);
        $this->assertSame('Kembali karena resign', $row->notes);
        $this->assertSame(['available', null, 'minor_damage'], [$a->fresh()->status, $a->fresh()->employee_id, $a->fresh()->condition]);
        Mail::assertNothingQueued();
        $this->assertSame($reservations, \App\Models\BastNumberReservation::count(), 'tidak ada nomor BAST yang dipakai / dicadangkan');

        // tanda tangan yang tetap dikirim (mis. dari kode lama) diabaikan
        $b = $this->heldAsset();
        $in = app(AssetService::class)->checkin($b, ['signature_receiver' => 'data:image/png;base64,' . base64_encode('x'), 'signature_it' => 'data:image/png;base64,' . base64_encode('x')]);
        $this->assertNull($in->signature_receiver_path);
        $this->assertNull($in->signature_it_path);

        // dokumen tidak bisa dibuka atau dibuat untuk pengembalian
        $this->get(route('bast.view', $row))->assertNotFound();
        $this->get(route('bast.download', $row))->assertNotFound();
        $this->expectException(\InvalidArgumentException::class);
        app(AssetService::class)->makeBast($row);
    }

    public function test_asset_detail_history_shows_checkin_without_document_and_checkout_with_document(): void
    {
        $a = $this->heldAsset();
        $out = $a->assignments()->first();
        app(AssetService::class)->checkin($a, ['notes' => 'Catatan pengembalian QA98']);
        $in = $a->assignments()->first();

        $html = $this->get(AssetResource::getUrl('view', ['record' => $a]))->assertOk()->getContent();
        $this->assertStringContainsString('Riwayat pemegang', $html);
        $this->assertStringContainsString('class="ad-type checkin"', $html);
        $this->assertStringContainsString('Catatan pengembalian QA98', $html);
        $this->assertStringContainsString('Tanpa BAST', $html);
        $this->assertStringContainsString($out->bast_number, $html);
        $this->assertStringContainsString('href="' . route('bast.view', $out) . '"', $html);
        $this->assertStringNotContainsString(route('bast.view', $in), $html);

        // arsip BAST & cetak formulir: pengembalian tidak muncul / tidak bisa dipilih
        $modal = view('filament.asset-bast-files', ['asset' => $a->fresh()])->render();
        $this->assertStringContainsString($out->bast_number, $modal);
        $this->assertStringNotContainsString('Pengembalian', $modal);
        Livewire::test(ViewAsset::class, ['record' => $a->getKey()])->callAction('bast_print', ['type' => 'checkin'])->assertHasActionErrors(['type']);
    }

    public function test_scrap_list_has_sn_column_and_row_click_opens_detail(): void
    {
        $this->as($this->staff());
        $a = $this->freeAsset();
        $a->update(['serial_number' => 'SN-QA98-SCRAP']);
        Storage::disk('local')->put('disposal/uji-qa98.pdf', '%PDF-1.4 uji');
        $d = app(DisposalService::class)->request($a->id, "Layar pecah\nbiaya perbaikan melebihi nilai", 'disposal/uji-qa98.pdf', 'Pengajuan QA98.pdf');

        $page = Livewire::test(ManageDisposals::class)
            ->assertTableColumnExists('asset.serial_number')->assertTableColumnStateSet('asset.serial_number', 'SN-QA98-SCRAP', $d)
            ->searchTable('SN-QA98-SCRAP')->assertCanSeeTableRecords([$d]);
        $this->assertSame('detail', $page->instance()->getTable()->getRecordAction($d));     // klik baris = buka detail

        $page->mountAction(TestAction::make('detail')->table($d))->assertMountedActionModalSee([
            $a->asset_tag, 'SN-QA98-SCRAP', 'Menunggu', 'Layar pecah', 'Pengajuan QA98.pdf', 'Nilai buku hari ini',
        ]);

        // disetujui: detail memuat metode, harga jual, nilai buku saat scrap, dan laba/rugi
        $this->as($this->mgmt());
        app(DisposalService::class)->approve($d, 'sell', 750000);
        $this->as($this->staff());
        Livewire::test(ManageDisposals::class)->mountAction(TestAction::make('detail')->table($d->fresh()))
            ->assertMountedActionModalSee(['Disetujui', 'Jual', 'Rp 750.000', 'Nilai buku saat scrap', 'Laba / rugi', $this->mgmt()->name]);

        // tombol file & hapus dipindah ke menu Lainnya, tetap berfungsi
        Livewire::test(ManageDisposals::class)->assertActionVisible(TestAction::make('ba_view')->table($d))->assertActionVisible(TestAction::make('ba')->table($d));
    }
}
