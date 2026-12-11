<?php

namespace Tests\Requisition;

use App\Models\ITRequest;
use Tests\RequisitionTestCase;

/** Pemohon bisa mencetak PDF request miliknya sendiri dari halaman Request Saya (setelah disetujui Tim IT). */
class MinePrintTest extends RequisitionTestCase
{
    public function test_owner_sees_print_link_only_for_approved_requests_and_can_open_the_pdf(): void
    {
        $user = $this->makeUser('user');
        $approved = ITRequest::factory()->create(['type' => 'ITR', 'status' => 'Approved', 'user_id' => $user->id]);
        $pending = ITRequest::factory()->create(['type' => 'ITR', 'status' => 'Pending', 'user_id' => $user->id]);

        $html = $this->actingAs($user)->get('/requisition/saya')->assertOk()->getContent();

        $this->assertStringContainsString("/requisition/requests/{$approved->id}/pdf?preview=1", $html);
        $this->assertStringNotContainsString("/requisition/requests/{$pending->id}/pdf", $html);

        $pdf = $this->actingAs($user)->get("/requisition/requests/{$approved->id}/pdf?preview=1");
        $pdf->assertOk();
        $this->assertStringContainsString('pdf', strtolower($pdf->headers->get('content-type')));
    }

    public function test_user_cannot_print_someone_elses_request(): void
    {
        $user = $this->makeUser('user');
        $other = ITRequest::factory()->create(['type' => 'ITR', 'status' => 'Approved']);

        $this->actingAs($user)->get("/requisition/requests/{$other->id}/pdf?preview=1")->assertForbidden();
    }
}
