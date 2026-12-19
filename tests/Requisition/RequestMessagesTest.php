<?php

namespace Tests\Requisition;

use App\Models\ITRequest;
use Tests\RequisitionTestCase;

/** Pesan dan validasi request: jenis wajib diisi, pesan sesuai yang benar-benar terjadi. */
class RequestMessagesTest extends RequisitionTestCase
{
    private function pending(array $over = []): ITRequest
    {
        return ITRequest::create($over + ['type' => 'ITR', 'title' => 'Butuh Mouse', 'requester_name' => 'Budi Santoso', 'nik' => '123456', 'department' => 'Finance',
            'position' => 'Staff', 'description' => 'x', 'status' => 'Pending', 'qty' => 1]);
    }

    public function test_request_without_a_type_is_a_validation_error(): void
    {
        $this->loginAs($this->makeUser('admin'))
            ->post(route('requests.store'), ['employee_id' => $this->requesterId(), 'title' => 'Tanpa jenis', 'description' => 'x'])
            ->assertSessionHasErrors('type');
        $this->assertFalse(ITRequest::where('title', 'Tanpa jenis')->exists());
    }

    public function test_it_editing_a_pending_request_is_not_told_it_was_resubmitted(): void
    {
        $r = $this->pending();
        $this->loginAs($this->makeUser('admin'))->patch(route('requests.update', $r->id), [
            'employee_name' => 'Budi Santoso', 'employee_nik' => '123456', 'position' => 'Staff', 'title' => 'Butuh Mouse Wireless', 'description' => 'x',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Request "Butuh Mouse Wireless" berhasil diperbarui.');
    }

    public function test_deleting_an_unnumbered_request_names_it_by_title(): void
    {
        $r = $this->pending();
        $this->loginAs($this->makeUser('super_admin'))->delete(route('requests.destroy', $r->id))
            ->assertSessionHas('success', 'Request "Butuh Mouse" berhasil dihapus.');
    }
}
