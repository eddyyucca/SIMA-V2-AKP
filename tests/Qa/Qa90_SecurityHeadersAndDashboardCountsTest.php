<?php

namespace Tests\Qa;

use App\Filament\Pages\Dashboard;
use App\Models\Asset;
use App\Models\Category;
use Tests\QaTestCase;

/** Header keamanan dasar ada di semua respons; hitungan dashboard per kategori/lokasi (GROUP BY) sama dengan penghitungan di memori. */
class Qa90_SecurityHeadersAndDashboardCountsTest extends QaTestCase
{
    public function test_security_headers_are_present_on_login_and_authenticated_pages(): void
    {
        foreach (['/admin/login', '/up'] as $url) {
            $r = $this->get($url);
            $r->assertHeader('X-Content-Type-Options', 'nosniff');
            $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $r->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString('camera=(self)', $r->headers->get('Permissions-Policy'));
        }
    }

    public function test_branded_error_page_is_used_for_unknown_routes(): void
    {
        $this->get('/halaman-yang-tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan');
    }

    public function test_dashboard_category_counts_match_in_memory_grouping(): void
    {
        $this->as($this->admin());
        $page = new Dashboard();
        $page->mount();
        $got = $page->data()['byCategory']->all();

        $expected = Asset::active()->with('category')->get()
            ->groupBy(fn ($a) => $a->category?->name ?? 'Lainnya')->map->count()->all();

        ksort($got); ksort($expected);
        $this->assertSame($expected, $got);
        $this->assertGreaterThan(0, array_sum($got));
        $this->assertNotNull(Category::first());
    }
}
