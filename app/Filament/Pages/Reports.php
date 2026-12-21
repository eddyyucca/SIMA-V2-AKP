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
            ->with('category:id,name')->get(['id', 'status', 'category_id', 'brand', 'model', 'spec_data']);

        $by = fn (array $st) => $assets->whereIn('status', $st)->count();
        $active = $assets->whereNotIn('status', \App\Models\Asset::INACTIVE)->count();
        $used = $by(['deployed', 'borrowed']);

        // rincian: satu kategori -> per model; beberapa kategori -> per kategori (+ model terbanyak tiap kategori bila masih muat).
        // Baris dibatasi TABLE_ROWS supaya slide 16:9 selalu presisi; sisanya diringkas jadi "Lainnya".
        // tabel rincian ikut menghitung scrap supaya jumlahnya cocok dengan donat "termasuk scrap";
        // sewa yang sudah dikembalikan tetap di luar karena asetnya bukan milik sendiri lagi
        $live = $assets->where('status', '!=', 'returned');
        $modelOf = fn ($a) => trim(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?: '(Tanpa model)';
        $catOf = fn ($a) => $a->category?->name ?? '(Tanpa kategori)';
        $single = count($catIds) === 1;
        $table = static::breakdown($live, $single ? $modelOf : $catOf, $single ? 'model' : 'kategori', $single ? null : $modelOf);
        $untiered = 0;
        if ($laptop) {      // hanya kelas L1–L4, selalu berurutan; yang kelasnya belum bisa ditentukan dihitung terpisah sebagai keterangan
            $tiered = $live->filter(fn ($a) => static::laptopTier($a) !== null);
            $untiered = $live->count() - $tiered->count();
            $table = static::breakdown($tiered, fn ($a) => self::LAPTOP_TIERS[static::laptopTier($a)], 'kelas', null, array_values(self::LAPTOP_TIERS));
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
            'laptop' => $laptop,
            // jumlah laptop aktif yang kelasnya belum bisa ditentukan: tidak masuk tabel, ditulis sebagai keterangan di bawahnya
            'untiered' => $untiered,
            'total' => $active, 'used' => $used, 'spare' => $by(['available']), 'repair' => $by(['repair']), 'lost' => $by(['lost']), 'scrap' => $by(['disposed']),
            'status' => [
                ['Dipakai', $by(['deployed', 'borrowed']), '#2f80ed'], ['Tersedia', $by(['available']), '#27ae60'],
                ['Perbaikan', $by(['repair']), '#f2994a'], ['Hilang', $by(['lost']), '#9b51e0'], ['Scrap', $by(['disposed']), '#eb5757'],
            ],
            'groupLabel' => $laptop ? 'Kelas Laptop' : ($single ? 'Model' : 'Kategori'),
            'table' => $table,
            'date' => now()->translatedFormat('d F Y'),
        ];
    }

    /** Jumlah baris maksimum tabel rincian pada slide, dan ruang tingginya (px) yang dibagi rata untuk semua baris. */
    public const TABLE_ROWS = 13;
    public const TABLE_HEIGHT = 384;

    /** Tinggi baris: sedikit baris = lebih lega, banyak baris = lebih rapat; tabel selalu mengisi slide. */
    public static function rowHeight(int $rows): int
    {
        return min(128, intdiv(self::TABLE_HEIGHT, max($rows, 1)));
    }

    /**
     * Rincian per kelompok untuk slide: baris ['label', 'sub' (baris model di bawah kelompok), 'used', 'spare', 'repair', 'other', 'scrap', 'total'].
     * Bila kelompok lebih dari TABLE_ROWS: (TABLE_ROWS - 1) terbesar + "Lainnya". Bila $subKey diberikan, sisa baris dibagi bergiliran
     * ke model terbanyak tiap kelompok; model yang tidak muat diringkas jadi "n model lainnya", jadi jumlah baris model selalu sama dengan kelompoknya.
     * @param string[] $order kelompok yang selalu tampil, sesuai urutan ini
     */
    public static function breakdown(\Illuminate\Support\Collection $assets, \Closure $key, string $unit, ?\Closure $subKey = null, array $order = []): array
    {
        $bucket = fn ($st) => match ($st) { 'deployed', 'borrowed' => 'used', 'available' => 'spare', 'repair' => 'repair', 'disposed' => 'scrap', default => 'other' };
        $row = function (string $label, bool $sub, $g) use ($bucket) {
            $r = ['label' => $label, 'sub' => $sub, 'used' => 0, 'spare' => 0, 'repair' => 0, 'other' => 0, 'scrap' => 0];
            foreach ($g as $a) $r[$bucket($a->status)]++;
            return $r + ['total' => $g->count()];
        };
        $groups = $assets->groupBy($key)->sortByDesc(fn ($g) => $g->count());
        if ($order) $groups = collect($order)->mapWithKeys(fn ($k) => [$k => $groups->get($k, collect())])->union($groups);
        $max = self::TABLE_ROWS;
        if ($groups->count() > $max) {
            $rest = $groups->slice($max - 1)->flatten(1);
            $rows = $groups->take($max - 1)->map(fn ($g, $k) => $row((string) $k, false, $g))->values()->all();
            $rows[] = $row('Lainnya (' . ($groups->count() - $max + 1) . ' ' . $unit . ')', false, $rest);
            return $rows;
        }

        // jatah baris model: minimal 2 (terbanyak + sisanya) untuk setiap kelompok, atau tidak sama sekali supaya semua kelompok seragam
        $models = $subKey ? $groups->map(fn ($g) => $g->groupBy($subKey)->sortByDesc(fn ($m) => $m->count())) : collect();
        $quota = $models->map(fn ($m) => min(2, $m->count()))->all();
        $left = $max - $groups->count() - array_sum($quota);
        if ($left < 0) $quota = [];
        while ($quota && $left > 0) {
            $before = $left;
            foreach ($models as $k => $m) if ($left > 0 && $quota[$k] < $m->count()) { $quota[$k]++; $left--; }
            if ($left === $before) break;
        }

        $rows = [];
        foreach ($groups as $k => $g) {
            $rows[] = $row((string) $k, false, $g);
            if (! $n = $quota[$k] ?? 0) continue;
            $m = $models[$k];
            $show = $m->count() > $n ? $n - 1 : $n;
            foreach ($m->take($show) as $name => $mg) $rows[] = $row((string) $name, true, $mg);
            if ($m->count() > $show) $rows[] = $row(($m->count() - $show) . ' model lainnya', true, $m->slice($show)->flatten(1));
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
