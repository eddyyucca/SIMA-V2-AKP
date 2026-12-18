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
    /** Kategori yang dicentang untuk dashboard slide (kosong = ikuti filter Kategori / semua). */
    public array $cats = [];

    public static function canAccess(): bool { return auth()->user()?->can('view reports') ?? false; }

    public function query(): array
    {
        return array_filter([
            'category_id' => $this->category_id, 'location_id' => $this->location_id, 'department_id' => $this->department_id,
            'status' => $this->status, 'condition' => $this->condition, 'from' => $this->from, 'to' => $this->to, 'low' => $this->low ? 1 : null, 'year' => $this->year,
        ]);
    }

    public const LAPTOP_TIERS = [
        'L1' => 'L1 - Laptop Core I9 / Ryzen 9',
        'L2' => 'L2 - Laptop Core I7 / Ryzen 7',
        'L3' => 'L3 - Laptop Core I5 Ultra / Ryzen 5 (HS)',
        'L4' => 'L4 - Laptop Core I5 / Ryzen 5 (U)',
    ];

    /** Kategori aset yang tampil di dashboard slide: centang kategori, atau filter Kategori, atau semua. */
    public function slideCategoryIds(): array
    {
        $ids = array_values(array_filter(array_map('intval', $this->cats)));
        return $ids ?: ($this->category_id ? [(int) $this->category_id] : []);
    }

    /** Kelas laptop (L1–L4): dari "Name" spesifikasi (mis. L3); bila tidak ada, dari tipe CPU. */
    public static function laptopTier(\App\Models\Asset $a): ?string
    {
        $sd = (array) $a->spec_data;
        if (preg_match('/(?<![A-Za-z0-9])L\s*-?\s*([1-4])(?![0-9])/i', (string) ($sd['name'] ?? ''), $m)) return 'L' . $m[1];
        $cpu = strtolower(trim(($sd['cpu'] ?? '') . ' ' . ($a->model ?? '')));
        return match (true) {
            (bool) preg_match('/i9|ryzen\s*9/', $cpu) => 'L1',
            (bool) preg_match('/i7|ryzen\s*7/', $cpu) => 'L2',
            (bool) preg_match('/ultra\s*5|i5.*ultra|ryzen\s*5.*\d{4}\s*(hs|h|hx)\b/', $cpu) => 'L3',
            (bool) preg_match('/i5|ryzen\s*5/', $cpu) => 'L4',
            default => null,
        };
    }

    /** Data dashboard ringkas (mengikuti filter kategori / lokasi / department) untuk disimpan sebagai gambar JPG. */
    public function snapshot(): array
    {
        $catIds = $this->slideCategoryIds();
        $catNames = $catIds ? \App\Models\Category::whereIn('id', $catIds)->pluck('name')->all() : [];
        $laptop = count($catNames) === 1 && str_contains(strtolower($catNames[0]), 'laptop');

        $assets = \App\Models\Asset::query()->where('ownership', 'owned')
            ->when($catIds, fn ($q) => $q->whereIn('category_id', $catIds))
            ->when($this->location_id, fn ($q) => $q->where('location_id', $this->location_id))
            ->when($this->department_id, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $this->department_id)))
            ->with('category:id,name')->get(['id', 'status', 'category_id', 'brand', 'model', 'purchase_price', 'spec_data']);

        $by = fn (array $st) => $assets->whereIn('status', $st)->count();
        $active = $assets->whereNotIn('status', \App\Models\Asset::INACTIVE)->count();
        $used = $by(['deployed', 'borrowed']);

        // rincian: satu kategori -> per model; beberapa kategori -> per kategori (+ model terbanyak tiap kategori bila masih muat).
        // Baris dibatasi TABLE_ROWS supaya slide 16:9 selalu presisi; sisanya diringkas jadi "Lainnya".
        $bucket = fn ($st) => match ($st) { 'deployed', 'borrowed' => 'used', 'available' => 'spare', 'repair' => 'repair', default => 'other' };
        $live = $assets->whereNotIn('status', \App\Models\Asset::INACTIVE);
        $modelOf = fn ($a) => trim(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?: '(Tanpa model)';
        $catOf = fn ($a) => $a->category?->name ?? '(Tanpa kategori)';
        $single = count($catIds) === 1;
        $table = static::breakdown($live, $single ? $modelOf : $catOf, $single ? 'model' : 'kategori', $single ? null : $modelOf);

        $detail = [];
        if ($laptop) {
            foreach (self::LAPTOP_TIERS as $k => $label) $detail[$k] = ['label' => $label, 'used' => 0, 'spare' => 0, 'repair' => 0, 'other' => 0];
            $detail['-'] = ['label' => 'Lainnya (spesifikasi belum diisi)', 'used' => 0, 'spare' => 0, 'repair' => 0, 'other' => 0];
            foreach ($assets->whereNotIn('status', \App\Models\Asset::INACTIVE) as $a) $detail[static::laptopTier($a) ?? '-'][$bucket($a->status)]++;
            $detail = collect($detail)->map(fn ($r) => $r + ['total' => $r['used'] + $r['spare'] + $r['repair'] + $r['other']])->filter(fn ($r, $k) => $k !== '-' || $r['total'] > 0)->values()->all();
        }
        sort($catNames);
        $name = match (true) {
            ! $catNames => 'Semua Kategori Aset',
            count($catNames) <= 3 => implode(' · ', $catNames),
            default => count($catNames) . ' kategori: ' . implode(', ', array_slice($catNames, 0, 3)) . ' +' . (count($catNames) - 3),
        };
        return [
            'name' => $name,
            'cats' => $catNames,
            // judul tetap satu baris: nama kategori hanya di judul bila satu kategori; selebihnya tampil sebagai chip di header
            'title' => 'DASHBOARD MONITORING ' . ($single ? mb_strtoupper(\Illuminate\Support\Str::limit($catNames[0], 34, '…')) : 'ASET'),
            'laptop' => $laptop, 'tierDetail' => $detail,
            'total' => $active, 'used' => $used, 'spare' => $by(['available']), 'repair' => $by(['repair']), 'scrap' => $by(['disposed']),
            'util' => $active ? round($used / $active * 100) : 0,
            'value' => (float) $assets->whereNotIn('status', \App\Models\Asset::INACTIVE)->sum('purchase_price'),
            'status' => [
                ['Dipakai', $by(['deployed', 'borrowed']), '#2f80ed'], ['Tersedia', $by(['available']), '#27ae60'],
                ['Perbaikan', $by(['repair']), '#f2994a'], ['Hilang', $by(['lost']), '#9b51e0'], ['Scrap', $by(['disposed']), '#eb5757'],
            ],
            'groupLabel' => $single ? 'Model' : 'Kategori',
            'table' => $table,
            'date' => now()->translatedFormat('d F Y'),
        ];
    }

    /** Jumlah baris tabel rincian pada slide (tinggi baris tetap 30px). */
    public const TABLE_ROWS = 13;

    /**
     * Rincian per kelompok untuk slide: baris ['label', 'sub' (baris model di bawah kategori), 'used', 'spare', 'repair', 'other', 'total'].
     * Bila kelompok lebih dari TABLE_ROWS: (TABLE_ROWS - 1) terbesar + "Lainnya". Bila $subKey diberikan dan baris masih tersisa,
     * tiap kelompok diberi model terbanyaknya (maks. 5) agar slide 2–3 kategori tetap informatif dan penuh.
     */
    public static function breakdown(\Illuminate\Support\Collection $assets, \Closure $key, string $unit, ?\Closure $subKey = null): array
    {
        $bucket = fn ($st) => match ($st) { 'deployed', 'borrowed' => 'used', 'available' => 'spare', 'repair' => 'repair', default => 'other' };
        $count = function ($g) use ($bucket) {
            $r = ['used' => 0, 'spare' => 0, 'repair' => 0, 'other' => 0];
            foreach ($g as $a) $r[$bucket($a->status)]++;
            return $r + ['total' => $g->count()];
        };
        $groups = $assets->groupBy($key)->sortByDesc(fn ($g) => $g->count());
        $max = self::TABLE_ROWS;
        if ($groups->count() > $max) {
            $rest = $groups->slice($max - 1)->flatten(1);
            $rows = $groups->take($max - 1)->map(fn ($g, $k) => ['label' => (string) $k, 'sub' => false] + $count($g))->values()->all();
            $rows[] = ['label' => 'Lainnya (' . ($groups->count() - $max + 1) . ' ' . $unit . ')', 'sub' => false] + $count($rest);
            return $rows;
        }
        $per = $subKey && $groups->isNotEmpty() ? min(5, intdiv($max - $groups->count(), $groups->count())) : 0;
        $rows = [];
        foreach ($groups as $k => $g) {
            $rows[] = ['label' => (string) $k, 'sub' => false] + $count($g);
            if ($per < 1) continue;
            foreach ($g->groupBy($subKey)->sortByDesc(fn ($g) => $g->count())->take($per) as $m => $mg) {
                $rows[] = ['label' => (string) $m, 'sub' => true] + $count($mg);
            }
        }
        return $rows;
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
            'date' => now()->translatedFormat('d F Y'),
        ];
    }

    public function catalog(): array { return ReportCatalog::titles(); }
}
