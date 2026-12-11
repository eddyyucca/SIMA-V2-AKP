<?php

namespace Tests\Requisition;

use App\Models\ITRequest;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Tests\RequisitionTestCase;

/** Pilihan jumlah baris per halaman: 50/100/300/500/Semua, divalidasi daftar putih. */
class PerPageTest extends RequisitionTestCase
{
    public function test_resolver_whitelists_values(): void
    {
        $r = fn (array $q) => PerPage::from(Request::create('/', 'GET', $q));
        $this->assertSame(50, $r([]));
        foreach ([50, 100, 300, 500] as $n) $this->assertSame($n, $r(['per_page' => (string) $n]));
        $this->assertSame(PerPage::ALL_CAP, $r(['per_page' => 'all']));
        foreach (['abc', '7', '0', '-1', '100abc', '1e3', ['x']] as $bad) $this->assertSame(50, $r(['per_page' => $bad]), json_encode($bad));
        $this->assertSame([50, 100, 300, 500, 'all'], PerPage::filamentOptions());
    }

    public function test_list_all_form_honours_per_page_and_survives_invalid_value(): void
    {
        $admin = $this->makeUser('admin');
        ITRequest::factory()->count(120)->create(['type' => 'WO', 'status' => 'Approved']);
        ITRequest::query()->whereNull('sequence_number')->get()->each(fn ($i, $k) => $i->update(['sequence_number' => $k + 1]));

        $count = fn (string $q) => substr_count($this->actingAs($admin)->getJson('/requisition/requests/list-all-form' . $q)->assertOk()->json('rows_html'), '<tr');
        $this->assertSame(50, $count(''));
        $this->assertSame(100, $count('?per_page=100'));
        $this->assertSame(120, $count('?per_page=all'));
        $this->assertSame(50, $count('?per_page=abc'));

        $html = $this->actingAs($admin)->getJson('/requisition/requests/list-all-form?per_page=100')->json('pagination_html');
        $this->assertStringContainsString('<option value="100" selected', preg_replace('/\s+/', ' ', $html) ?: $html);
    }

    public function test_pending_and_peminjaman_endpoints_accept_per_page(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->getJson('/requisition/requests/pending-approvals?pending_per_page=300')->assertOk();
        $this->actingAs($admin)->getJson('/requisition/requests/pending-approvals?pending_per_page=zzz')->assertOk();
        $this->actingAs($admin)->get('/requisition?per_page=500&pending_per_page=all')->assertOk();
    }
}
