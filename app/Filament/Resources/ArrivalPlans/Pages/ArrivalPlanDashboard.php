<?php

namespace App\Filament\Resources\ArrivalPlans\Pages;

use App\Filament\Resources\ArrivalPlans\ArrivalPlanResource;
use App\Models\ArrivalPlan;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/** Slide 16:9 kesiapan laptop untuk rencana kedatangan yang masih berjalan, siap disimpan jadi JPG. */
class ArrivalPlanDashboard extends Page
{
    protected static string $resource = ArrivalPlanResource::class;

    protected static ?string $title = 'Dashboard Plan Laptop New Hire';

    protected string $view = 'filament.resources.arrival-plans.dashboard';

    /** Kategori aset yang dianggap "laptop"; kosong berarti dicocokkan dari nama kategori. */
    public ?int $category_id = null;

    public function getSubheading(): string|Htmlable|null
    {
        return 'Kesiapan laptop untuk karyawan baru yang akan datang. Simpan sebagai JPG 16:9 untuk dipakai di presentasi.';
    }

    /** Plan laptop new hire dari Rencana Kedatangan: rencana yang masih berjalan + barang asetnya (laptop). */
    public function newHire(): array
    {
        $isLaptop = fn ($i) => $i->type === 'asset' && $i->asset && ($this->category_id
            ? (int) $i->asset->category_id === (int) $this->category_id
            : str_contains(strtolower((string) $i->asset->category?->name), 'laptop'));
        $plans = ArrivalPlan::with(['department', 'items.asset.category'])->active()->orderBy('arrival_date')->get();
        $rows = $plans->map(function ($p) use ($isLaptop) {
            $lap = $p->items->filter($isLaptop)->where('status', '!=', 'cancelled');
            $ready = $lap->whereIn('status', ['ready', 'handed_over'])->count();

            return [
                'date' => $p->arrival_date, 'days' => $p->days_left, 'name' => $p->name, 'dept' => $p->department?->name ?? '-', 'position' => $p->position ?: '-',
                'statusKey' => $p->status,
                'laptops' => $lap->map(fn ($i) => trim(($i->asset->asset_tag ?? '?').' · '.($i->asset->brand ?? '').' '.($i->asset->model ?? '')))->values()->all(),
                'need' => $lap->count(), 'ready' => $ready, 'status' => ArrivalPlan::STATUSES[$p->status] ?? $p->status,
            ];
        });
        $done = ArrivalPlan::where('status', 'handed_over')->whereMonth('handed_over_at', now()->month)->whereYear('handed_over_at', now()->year)->count();
        $need = (int) $rows->sum('need');
        $ready = (int) $rows->sum('ready');

        return [
            'rows' => $rows->take(10), 'more' => max($rows->count() - 10, 0),
            'people' => $rows->count(), 'need' => $need, 'ready' => $ready, 'pending' => max($need - $ready, 0),
            'missing' => $rows->where('need', 0)->count(),
            // satuan dipisah: soon/late menghitung orang, need/ready/pending menghitung unit laptop
            'soon' => $rows->filter(fn ($r) => $r['days'] >= 0 && $r['days'] <= 14)->count(),
            'late' => $rows->filter(fn ($r) => $r['days'] < 0)->count(), 'done' => $done,
            'date' => now()->translatedFormat('d F Y'),
        ];
    }
}
