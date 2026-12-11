<?php

namespace Tests\Qa;

use App\Filament\Resources\AssetAssignments\Pages\ManageAssetAssignments;
use App\Models\Employee;
use App\Services\AssetService;
use Livewire\Livewire;
use Tests\QaTestCase;

/** Daftar BAST bisa dicari berdasarkan penerima ("Kepada") dan pengirim ("Dari"): nama maupun NIK, plus filter karyawan & tanggal. */
class Qa92_BastSearchTest extends QaTestCase
{
    public function test_bast_list_can_be_searched_and_filtered_by_recipient(): void
    {
        $this->as($this->staff());
        $emp = Employee::where('status', 'active')->whereNotNull('nik')->firstOrFail();
        $row = app(AssetService::class)->checkout($this->freeAsset(), $emp, ['condition' => 'good']);

        $t = fn () => Livewire::test(ManageAssetAssignments::class)->set('tableRecordsPerPage', 100);

        $t()->searchTable($emp->name)->assertCanSeeTableRecords([$row]);
        $t()->searchTable((string) $emp->nik)->assertCanSeeTableRecords([$row]);
        $t()->searchTable($row->asset->asset_tag)->assertCanSeeTableRecords([$row]);
        $t()->searchTable('zzz-tidak-ada-' . uniqid())->assertCanNotSeeTableRecords([$row]);

        $t()->filterTable('employee', $emp->id)->assertCanSeeTableRecords([$row]);
        $other = Employee::where('id', '!=', $emp->id)->firstOrFail();
        $t()->filterTable('employee', $other->id)->assertCanNotSeeTableRecords([$row]);

        $today = now()->toDateString();
        $t()->filterTable('assigned_at', ['from' => $today, 'until' => $today])->assertCanSeeTableRecords([$row]);
        $t()->filterTable('assigned_at', ['from' => now()->addDay()->toDateString()])->assertCanNotSeeTableRecords([$row]);
    }
}
