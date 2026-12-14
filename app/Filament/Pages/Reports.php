<?php

namespace App\Filament\Pages;

use App\Reports\ReportCatalog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;
    protected static string|UnitEnum|null $navigationGroup = 'Laporan';
    protected static ?string $navigationLabel = 'Laporan';
    protected static ?string $title = 'Laporan';
    protected static ?string $slug = 'laporan';
    protected string $view = 'filament.pages.reports';

    public ?int $category_id = null;
    public ?int $location_id = null;
    public ?int $department_id = null;
    public ?string $status = null;
    public ?string $condition = null;
    public ?string $from = null;
    public ?string $to = null;
    public bool $low = false;
    public ?int $year = null;

    public static function canAccess(): bool { return auth()->user()?->can('view reports') ?? false; }

    public function query(): array
    {
        return array_filter([
            'category_id' => $this->category_id, 'location_id' => $this->location_id, 'department_id' => $this->department_id,
            'status' => $this->status, 'condition' => $this->condition, 'from' => $this->from, 'to' => $this->to, 'low' => $this->low ? 1 : null, 'year' => $this->year,
        ]);
    }

    /** Data dashboard ringkas (mengikuti filter kategori / lokasi / department) untuk disimpan sebagai gambar JPG. */
    public function snapshot(): array
    {
        $assets = \App\Models\Asset::query()->where('ownership', 'owned')
            ->when($this->category_id, fn ($q) => $q->where('category_id', $this->category_id))
            ->when($this->location_id, fn ($q) => $q->where('location_id', $this->location_id))
            ->when($this->department_id, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $this->department_id)))
            ->with('category:id,name')->get(['id', 'status', 'category_id', 'brand', 'model', 'purchase_price']);

        $by = fn (array $st) => $assets->whereIn('status', $st)->count();
        $active = $assets->whereNotIn('status', \App\Models\Asset::INACTIVE)->count();
        $used = $by(['deployed', 'borrowed']);

        // rincian: per kategori (semua kategori) atau per model (bila satu kategori dipilih); dikelompokkan jadi Dipakai / Tersedia / Perbaikan / Lainnya
        $bucket = fn ($st) => match ($st) { 'deployed', 'borrowed' => 'used', 'available' => 'spare', 'repair' => 'repair', default => 'other' };
        $key = $this->category_id
            ? fn ($a) => trim(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?: '(Tanpa model)'
            : fn ($a) => $a->category?->name ?? '(Tanpa kategori)';
        $rows = $assets->whereNotIn('status', \App\Models\Asset::INACTIVE)->groupBy($key)->map(function ($g) use ($bucket) {
            $r = ['used' => 0, 'spare' => 0, 'repair' => 0, 'other' => 0];
            foreach ($g as $a) $r[$bucket($a->status)]++;
            return $r + ['total' => $g->count()];
        })->sortByDesc('total')->take(8);

        $spare = $assets->where('status', 'available')
            ->groupBy(fn ($a) => trim(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?: '(Tanpa model)')->map->count()->sortDesc()->take(8);

        $name = $this->category_id ? \App\Models\Category::find($this->category_id)?->name : null;
        return [
            'name' => $name ?: 'Semua Kategori Aset',
            'title' => 'DASHBOARD MONITORING ' . strtoupper($name ?: 'ASET'),
            'total' => $active, 'used' => $used, 'spare' => $by(['available']), 'repair' => $by(['repair']), 'scrap' => $by(['disposed']),
            'util' => $active ? round($used / $active * 100) : 0,
            'value' => (float) $assets->whereNotIn('status', \App\Models\Asset::INACTIVE)->sum('purchase_price'),
            'status' => [
                ['Dipakai', $by(['deployed', 'borrowed']), '#2f80ed'], ['Tersedia', $by(['available']), '#27ae60'],
                ['Perbaikan', $by(['repair']), '#f2994a'], ['Hilang', $by(['lost']), '#9b51e0'], ['Scrap', $by(['disposed']), '#eb5757'],
            ],
            'groupLabel' => $this->category_id ? 'Model' : 'Kategori',
            'rows' => $rows, 'spareRows' => $spare,
            'date' => now()->translatedFormat('d F Y H:i'),
        ];
    }

    /** Plan laptop new hire dari Rencana Kedatangan: rencana yang masih berjalan + barang asetnya (laptop). */
    public function newHire(): array
    {
        $isLaptop = fn ($i) => $i->type === 'asset' && $i->asset && ($this->category_id
            ? (int) $i->asset->category_id === (int) $this->category_id
            : str_contains(strtolower((string) $i->asset->category?->name), 'laptop'));
        $plans = \App\Models\ArrivalPlan::with(['department', 'items.asset.category'])->active()->orderBy('arrival_date')->get();
        $rows = $plans->map(function ($p) use ($isLaptop) {
            $lap = $p->items->filter($isLaptop)->where('status', '!=', 'cancelled');
            $ready = $lap->whereIn('status', ['ready', 'handed_over'])->count();
            return [
                'date' => $p->arrival_date, 'days' => $p->days_left, 'name' => $p->name, 'dept' => $p->department?->name ?? '-', 'position' => $p->position ?: '-',
                'laptops' => $lap->map(fn ($i) => trim(($i->asset->asset_tag ?? '?') . ' · ' . ($i->asset->brand ?? '') . ' ' . ($i->asset->model ?? '')))->values()->all(),
                'need' => $lap->count(), 'ready' => $ready, 'status' => \App\Models\ArrivalPlan::STATUSES[$p->status] ?? $p->status,
            ];
        });
        $done = \App\Models\ArrivalPlan::where('status', 'handed_over')->whereMonth('handed_over_at', now()->month)->whereYear('handed_over_at', now()->year)->count();
        return [
            'rows' => $rows->take(10), 'more' => max($rows->count() - 10, 0),
            'people' => $rows->count(), 'need' => $rows->sum('need'), 'ready' => $rows->sum('ready'),
            'missing' => $rows->where('need', 0)->count(),
            'soon' => $rows->filter(fn ($r) => $r['days'] <= 14)->count(), 'done' => $done,
            'byMonth' => $rows->groupBy(fn ($r) => $r['date']->translatedFormat('M Y'))->map->count(),
            'date' => now()->translatedFormat('d F Y H:i'),
        ];
    }

    public function catalog(): array { return ReportCatalog::titles(); }
}
