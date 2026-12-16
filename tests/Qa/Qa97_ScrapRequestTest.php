<?php

namespace Tests\Qa;

use App\Filament\Resources\Disposals\Pages\ManageDisposals;
use App\Models\Asset;
use App\Models\Disposal;
use App\Services\DisposalService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Pengajuan Scrap: file pengajuan opsional (unggahan sendiri), status tampil "Scrap", dan pengajuan salah input bisa dihapus. */
class Qa97_ScrapRequestTest extends QaTestCase
{
    private function deployedAsset(): Asset
    {
        return Asset::where('status', 'deployed')->where('ownership', 'owned')->whereNotNull('employee_id')->whereNull('parent_asset_id')
            ->whereDoesntHave('disposals')->firstOrFail();
    }

    public function test_status_is_labelled_scrap_and_request_works_without_a_file(): void
    {
        $this->assertSame('Scrap', Asset::STATUSES['disposed']);
        $this->as($this->staff());
        $a = $this->freeAsset();
        $d = app(DisposalService::class)->request($a->id, 'rusak berat');
        $this->assertNull($d->ba_pdf_path);
        $this->as($this->mgmt());
        app(DisposalService::class)->approve($d, 'ewaste');
        $this->assertSame('disposed', $a->fresh()->status);
        $this->assertNull($d->fresh()->ba_pdf_path, 'tidak ada PDF buatan sistem');
    }

    public function test_uploaded_file_is_kept_and_served_with_its_name(): void
    {
        $this->as($this->staff());
        $a = $this->freeAsset();
        Storage::disk('local')->put('disposal/uji-scrap.pdf', '%PDF-1.4 uji');
        $d = app(DisposalService::class)->request($a->id, 'rusak', 'disposal/uji-scrap.pdf', 'Pengajuan-saya.pdf');
        $this->assertSame('Pengajuan-saya.pdf', $d->documentDownloadName());
        $this->get(route('disposal.ba', $d))->assertOk()->assertDownload('Pengajuan-saya.pdf');
        $this->get(route('disposal.ba.view', $d))->assertOk();
        Storage::disk('local')->delete('disposal/uji-scrap.pdf');
    }

    public function test_deleting_a_pending_request_removes_it_and_its_file(): void
    {
        $this->as($this->staff());
        $a = $this->freeAsset();
        Storage::disk('local')->put('disposal/uji-hapus.pdf', 'x');
        $d = app(DisposalService::class)->request($a->id, 'salah input', 'disposal/uji-hapus.pdf', 'x.pdf');

        Livewire::test(ManageDisposals::class)->callAction(TestAction::make('hapus')->table($d), ['why' => 'salah pilih aset'])->assertHasNoActionErrors();

        $this->assertNull(Disposal::find($d->id));
        $this->assertFalse(Storage::disk('local')->exists('disposal/uji-hapus.pdf'));
        $this->assertSame('available', $a->fresh()->status);
    }

    public function test_deleting_an_approved_request_restores_the_asset(): void
    {
        $this->as($this->staff());
        $a = $this->deployedAsset();
        [$status, $emp] = [$a->status, $a->employee_id];
        $d = app(DisposalService::class)->request($a->id, 'salah input');
        $this->as($this->mgmt());
        app(DisposalService::class)->approve($d, 'ewaste');
        $this->assertSame('disposed', $a->fresh()->status);

        Livewire::test(ManageDisposals::class)->callAction(TestAction::make('hapus')->table($d->fresh()), ['why' => 'laptop salah diajukan'])->assertHasNoActionErrors();

        $a->refresh();
        $this->assertNull(Disposal::find($d->id));
        $this->assertSame($status, $a->status);
        $this->assertSame($emp, $a->employee_id);
        $this->assertNull($a->retired_at);
    }

    public function test_only_approvers_may_delete_an_approved_request_and_a_reason_is_required(): void
    {
        $this->as($this->staff());
        $a = $this->freeAsset();
        $d = app(DisposalService::class)->request($a->id, 'x');
        $this->as($this->mgmt());
        app(DisposalService::class)->approve($d, 'donate');

        $this->as($this->staff());                                                       // staf IT tidak punya izin persetujuan scrap
        Livewire::test(ManageDisposals::class)->assertActionHidden(TestAction::make('hapus')->table($d->fresh()));

        $this->as($this->mgmt());
        Livewire::test(ManageDisposals::class)->callAction(TestAction::make('hapus')->table($d->fresh()), ['why' => ''])->assertHasActionErrors(['why']);
        $this->assertNotNull(Disposal::find($d->id));
    }
}
