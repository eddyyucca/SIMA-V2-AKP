<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use SoftDeletes, Audited, Concerns\HasUniqueSerial, \App\Models\Concerns\BumpsDataVersion, \App\Models\Concerns\WarmsPhotoThumbs;
    protected $guarded = [];
    protected $casts = ['agent_last_seen' => 'datetime', 'purchase_date' => 'date', 'warranty_until' => 'date', 'documents' => 'array', 'spec_data' => 'array', 'purchase_price' => 'decimal:2',
        'rental_start' => 'date', 'rental_end' => 'date', 'returned_at' => 'date', 'retired_at' => 'date', 'installed_at' => 'datetime', 'rental_monthly_cost' => 'decimal:2', 'rental_deposit' => 'decimal:2'];

    public const STATUSES = [
        'available' => 'Tersedia', 'deployed' => 'Dipakai', 'repair' => 'Dalam Perbaikan',
        'borrowed' => 'Dipinjam', 'lost' => 'Hilang', 'disposed' => 'Scrap', 'returned' => 'Dikembalikan ke Vendor',
    ];
    /** Format spesifikasi laptop & PC desktop (urutan tampil). Kunci = isian, nilai = label & petunjuk. */
    public const SPEC_FIELDS = [
        'name' => ['Name', 'Nama komputer / hostname'],
        'cpu' => ['CPU', 'mis. Intel Core i5-1235U'],
        'ram' => ['RAM', 'mis. 16 GB DDR4'],
        'hdd' => ['HDD', 'mis. SSD 512 GB NVMe'],
        'vga' => ['VGA', 'mis. Intel Iris Xe / NVIDIA MX550'],
        'motherboard' => ['Motherboard', 'mis. Lenovo 21DM'],
        'os' => ['OS', 'mis. Windows 11 Pro 23H2'],
    ];
    /** Pilihan awal untuk kolom spesifikasi berjenis "Pilihan" (bisa diubah di Pengaturan, dan nilai manual bisa ditambahkan dari form aset). */
    public const SPEC_OPTIONS = [
        'cpu' => [
            'Intel Celeron N4020', 'Intel Core i3-10100', 'Intel Core i3-12100', 'Intel Core i3-1115G4', 'Intel Core i5-10400', 'Intel Core i5-12400', 'Intel Core i5-1135G7',
            'Intel Core i5-1235U', 'Intel Core i5-1335U', 'Intel Core i7-1165G7', 'Intel Core i7-1255U', 'Intel Core i7-1355U', 'Intel Core i7-12700', 'Intel Core i9-12900H',
            'AMD Ryzen 3 5300U', 'AMD Ryzen 5 5500U', 'AMD Ryzen 5 5600H', 'AMD Ryzen 7 5700U', 'AMD Ryzen 7 5800H', 'Apple M1', 'Apple M2',
        ],
        'ram' => ['4 GB DDR4', '8 GB DDR4', '16 GB DDR4', '32 GB DDR4', '8 GB DDR5', '16 GB DDR5', '32 GB DDR5', '64 GB DDR5'],
        'hdd' => [
            'HDD 500 GB', 'HDD 1 TB', 'HDD 2 TB', 'SSD 128 GB', 'SSD 256 GB', 'SSD 512 GB', 'SSD 1 TB', 'SSD NVMe 256 GB', 'SSD NVMe 512 GB', 'SSD NVMe 1 TB', 'SSD NVMe 2 TB',
        ],
        'vga' => [
            'Onboard / Integrated', 'Intel UHD Graphics', 'Intel Iris Xe Graphics', 'AMD Radeon Graphics', 'NVIDIA GeForce MX450', 'NVIDIA GeForce MX550',
            'NVIDIA GeForce GTX 1650', 'NVIDIA GeForce RTX 3050', 'NVIDIA GeForce RTX 3060', 'NVIDIA GeForce RTX 4060',
        ],
    ];
    public const CONDITIONS = ['good' => 'Baik', 'minor_damage' => 'Rusak Ringan', 'major_damage' => 'Rusak Berat'];

    protected static function booted(): void
    {
        // kode aset diganti (mis. diubah di form): kode lama disimpan supaya label lama tetap bisa discan
        static::updated(function (Asset $a) {
            if ($a->wasChanged('asset_tag') && filled($old = $a->getOriginal('asset_tag'))) {
                AssetTagAlias::firstOrCreate(['asset_id' => $a->id, 'tag' => $old]);
            }
        });
        // aset induk (laptop / PC): pemegang & lokasi diikuti RAM/HDD/SSD terpasang; bila dilepas (scrap / dikembalikan) komponen kembali ke stok
        static::updated(function (Asset $a) {
            if ($a->wasChanged(['employee_id', 'location_id']) && $a->children()->exists()) {
                $a->children()->update(['employee_id' => $a->employee_id, 'location_id' => $a->location_id]);
            }
            if ($a->wasChanged('status') && in_array($a->status, self::INACTIVE, true) && $a->children()->exists()) {
                $a->children()->update(['parent_asset_id' => null, 'installed_at' => null, 'status' => 'available', 'employee_id' => null]);
            }
        });
        static::saving(function (Asset $a) {
            if ($a->isDirty('spec_data')) $a->spec_data = static::cleanSpecData($a->spec_data);
            // Name hanya milik Laptop / PC: pada kategori lain dibuang di setiap simpan (form, impor, atau kode lain)
            if (array_key_exists('category_id', $a->getAttributes()) && isset($a->spec_data['name']) && ! static::isComputerCategory($a->category_id)) {
                $a->spec_data = static::withoutSpecName($a->spec_data);
            }
            // penyusutan berhenti saat aset di-scrap atau hilang
            if (in_array($a->status, ['disposed', 'lost'], true) && ! $a->retired_at) {
                $a->retired_at = now()->toDateString();
            }
            // aset hilang yang ditemukan kembali: penyusutan berjalan lagi (bulan selama hilang ikut terhitung)
            if ($a->isDirty('status') && $a->getOriginal('status') === 'lost' && ! in_array($a->status, ['disposed', 'lost'], true)) {
                $a->retired_at = null;
            }
            // 1) pilihan master -> kolom teks (dipakai label, laporan, pencarian)
            if ($a->brand_id && ($a->isDirty('brand_id') || blank($a->brand))) {
                $a->brand = Brand::withTrashed()->find($a->brand_id)?->name;
            }
            if ($a->asset_model_id) {
                $m = AssetModel::withTrashed()->find($a->asset_model_id);
                if ($m && $a->brand_id && (int) $m->brand_id !== (int) $a->brand_id) {   // model milik merek lain -> lepas
                    $a->asset_model_id = null;
                    $a->model = null;
                    $m = null;
                }
                if ($m && ! $a->brand_id) {
                    $a->brand_id = $m->brand_id;
                    $a->brand = $m->brand?->name;
                }
                if ($m && ($a->isDirty('asset_model_id') || blank($a->model))) $a->model = $m->name;
            }
            // 2) teks -> master (impor, seeder, atau kode lain yang hanya mengisi teks)
            if (! $a->brand_id && filled($a->brand)) {
                $b = Brand::resolve($a->brand);
                $a->brand_id = $b->id;
                $a->brand = $b->name;
            }
            if (! $a->asset_model_id && filled($a->model) && $a->brand_id) {
                $m = AssetModel::resolve((int) $a->brand_id, $a->model, $a->category_id);
                $a->asset_model_id = $m->id;
                $a->model = $m->name;
            }
        });
    }

    public function brandRef() { return $this->belongsTo(Brand::class, 'brand_id')->withTrashed(); }
    /** Foto yang ditampilkan (disk public): foto Model menimpa foto aset; foto aset dipakai hanya bila modelnya belum punya foto. */
    public function displayPhoto(): ?string { return $this->modelRef?->photo_path ?: $this->photo_path; }
    public function modelRef() { return $this->belongsTo(AssetModel::class, 'asset_model_id')->withTrashed(); }

    /** Status akhir: tidak lagi dihitung sebagai aset aktif. */
    public const INACTIVE = ['disposed', 'returned'];
    public const OWNERSHIP = ['owned' => 'Milik Sendiri', 'rental' => 'Sewa (Rental)'];

    /** Kategori laptop memakai format spesifikasi terstruktur (nama "Laptop"/"Notebook" atau awalan kode NB / LPT). */
    public static function isLaptopCategory(int|string|null $categoryId): bool
    {
        static $cache = [];
        if (! $categoryId) return false;
        return $cache[$categoryId] ??= (function () use ($categoryId) {
            $c = Category::find($categoryId);
            return $c && (in_array(mb_strtolower(trim($c->name)), ['laptop', 'notebook'], true) || in_array(strtoupper((string) $c->code_prefix), ['NB', 'LPT'], true));
        })();
    }

    /** Laptop ATAU PC desktop: keduanya memakai format spesifikasi terstruktur yang sama. */
    public static function isComputerCategory(int|string|null $categoryId): bool
    {
        static $cache = [];
        if (! $categoryId) return false;
        // termasuk kategori yang sudah dihapus: laptop di kategori terhapus tetap laptop
        return $cache[$categoryId] ??= ($c = Category::withTrashed()->find($categoryId)) !== null && self::isComputer($c);
    }

    private static function isComputer(Category $c): bool
    {
        return in_array(mb_strtolower(trim($c->name)), ['laptop', 'notebook', 'pc', 'pc desktop', 'desktop', 'desktop pc', 'komputer desktop'], true)
            || in_array(strtoupper((string) $c->code_prefix), ['NB', 'LPT', 'PC'], true);
    }

    /** ID semua kategori Laptop / PC (termasuk yang sudah dihapus), untuk membatasi query. @return array<int, int> */
    public static function computerCategoryIds(): array
    {
        return Category::withTrashed()->get(['id', 'name', 'code_prefix'])->filter(fn (Category $c) => self::isComputer($c))->pluck('id')->all();
    }

    /** Aset Laptop / PC: satu-satunya kategori yang memakai Name (spec_data.name). */
    public function scopeComputers($q) { return $q->whereIn('assets.category_id', self::computerCategoryIds()); }

    /** Name aset untuk ditampilkan / diekspor; null bila kosong atau kategorinya bukan Laptop / PC. */
    public function specName(): ?string
    {
        $name = trim((string) ($this->spec_data['name'] ?? ''));
        return $name !== '' && self::isComputerCategory($this->category_id) ? $name : null;
    }

    /** Spesifikasi tanpa Name; kolom lain dibiarkan apa adanya, dan kosong semua -> null. */
    public static function withoutSpecName(?array $data): ?array
    {
        unset($data['name']);
        return $data ?: null;
    }

    /**
     * Kolom spesifikasi yang berlaku (dari Pengaturan; bawaan SPEC_FIELDS).
     * Kunci => [label, petunjuk, jenis ('text' | 'select'), daftar pilihan].
     * Pengaturan lama tanpa jenis/pilihan memakai bawaan kolom yang sama (CPU/RAM/HDD/VGA = Pilihan).
     */
    public static function specFields(): array
    {
        $raw = Setting::get('spec_fields');
        $list = $raw ? json_decode($raw, true) : null;
        $out = [];
        if (is_array($list)) {
            foreach ($list as $f) {
                if (! is_array($f) || ! isset($f['key'], $f['label']) || $f['key'] === '') continue;
                $k = (string) $f['key'];
                $type = in_array($f['type'] ?? null, ['text', 'select'], true) ? $f['type'] : (isset(self::SPEC_OPTIONS[$k]) ? 'select' : 'text');
                $opts = isset($f['options']) && is_array($f['options']) ? $f['options'] : (self::SPEC_OPTIONS[$k] ?? []);
                $out[$k] = [(string) $f['label'], (string) ($f['hint'] ?? ''), $type, self::cleanOptions($opts)];
            }
        }
        if ($out) return $out;
        foreach (self::SPEC_FIELDS as $k => $f) $out[$k] = [$f[0], $f[1], isset(self::SPEC_OPTIONS[$k]) ? 'select' : 'text', self::SPEC_OPTIONS[$k] ?? []];
        return $out;
    }

    /** Daftar pilihan dirapikan: dipangkas, tanpa kosong / ganda (huruf besar-kecil dianggap sama), maks. 200 pilihan @ 100 karakter. */
    public static function cleanOptions(array $options): array
    {
        $seen = []; $out = [];
        foreach ($options as $o) {
            $o = mb_substr(trim((string) $o), 0, 100);
            if ($o === '' || isset($seen[mb_strtolower($o)])) continue;
            $seen[mb_strtolower($o)] = true;
            $out[] = $o;
            if (count($out) >= 200) break;
        }
        return $out;
    }

    /** Tambahkan satu nilai ke daftar pilihan sebuah kolom (mis. nilai manual dari form aset). True bila ditambahkan. */
    public static function addSpecOption(string $key, string $value): bool
    {
        $fields = self::specFields();
        $value = mb_substr(trim($value), 0, 100);
        if ($value === '' || ! isset($fields[$key]) || $fields[$key][2] !== 'select') return false;
        $before = $fields[$key][3];
        $fields[$key][3] = self::cleanOptions([...$before, $value]);
        if ($fields[$key][3] === $before) return false;
        $store = [];
        foreach ($fields as $k => [$label, $hint, $type, $opts]) $store[] = ['key' => $k, 'label' => $label, 'hint' => $hint, 'type' => $type, 'options' => $opts];
        Setting::put('spec_fields', json_encode($store, JSON_UNESCAPED_UNICODE));
        return true;
    }

    /** Hanya kunci yang dikenal, nilai dirapikan; kosong semua -> null. */
    public static function cleanSpecData(?array $data): ?array
    {
        $out = [];
        foreach (array_keys(self::specFields()) as $k) {
            $v = trim((string) ($data[$k] ?? ''));
            if ($v !== '') $out[$k] = mb_substr($v, 0, 255);
        }
        return $out ?: null;
    }

    /** Keterangan singkat keberadaan aset: "Tersedia di ROOM SERVER", "Dipakai: Budi", "Dipakai di GEREJA", "Dalam Perbaikan (pemegang: Budi)". */
    public function statusNote(): string
    {
        if ($this->parent) return 'Terpasang di ' . $this->parent->asset_tag;
        $status = self::STATUSES[$this->status] ?? $this->status;
        if (in_array($this->status, ['deployed', 'borrowed'], true) && $this->employee) return "{$status}: {$this->employee->name}";
        if (in_array($this->status, ['available', 'deployed', 'borrowed'], true)) return $status . ($this->location ? ' di ' . $this->location->name : '');
        return $status . ($this->employee ? " (pemegang: {$this->employee->name})" : '');
    }

    /** Teks aset di semua kotak pilihan: kode, merek & model, serial number, lalu keterangannya. Pencarian kotak pilihan mencocokkan teks ini. */
    public function optionLabel(?string $note = null): string
    {
        $serial = trim((string) $this->serial_number, " \t-");

        return implode(' · ', array_filter([
            implode(' — ', array_filter([$this->asset_tag, trim("{$this->brand} {$this->model}")])),
            $serial === '' ? null : (stripos($serial, 'SN') === 0 ? $serial : "SN {$serial}"),
            $note ?? $this->statusNote(),
        ]));
    }

    /** Pilihan aset [id => label] untuk formulir, urut kode aset. @return array<int, string> */
    public static function pickerOptions(?\Illuminate\Database\Eloquent\Builder $query = null): array
    {
        return ($query ?? static::query())->with(['employee:id,name', 'location:id,name', 'parent:id,asset_tag'])->orderBy('asset_tag')
            ->get(['id', 'asset_tag', 'brand', 'model', 'serial_number', 'status', 'employee_id', 'location_id', 'parent_asset_id'])
            ->mapWithKeys(fn (Asset $a) => [$a->id => $a->optionLabel()])->all();
    }

    public function scopeActive($q) { return $q->whereNotIn('status', self::INACTIVE); }
    public function isRental(): bool { return $this->ownership === 'rental'; }

    /**
     * SQL "dipakai di lokasi": serah terima terakhir aset ini adalah checkout tanpa penerima (ditempatkan di lokasi).
     * Aset berstatus Tersedia berarti sudah kembali ke stok, jadi tidak dianggap ditempatkan walau riwayatnya belum di-Checkin (data lama).
     */
    public const PLACED_SQL = "(assets.status <> 'available' and exists (select 1 from asset_assignments aa where aa.asset_id = assets.id and aa.type = 'checkout' and aa.to_employee_id is null and aa.id = (select max(x.id) from asset_assignments x where x.asset_id = assets.id)))";

    /** Dipakai di lokasi tanpa penerima (status tetap Dipakai, pemegang kosong, lokasi = tujuan). */
    public function scopePlacedAtLocation($q) { return $q->where('assets.status', 'deployed')->whereNull('assets.employee_id')->whereRaw(self::PLACED_SQL); }

    /** Benar-benar tanpa pemegang: tidak dipegang karyawan dan tidak sedang ditempatkan di lokasi. */
    public function scopeUnheld($q) { return $q->whereNull('assets.parent_asset_id')->whereNull('assets.employee_id')->whereRaw('not ' . self::PLACED_SQL); }

    public function isPlacedAtLocation(): bool { return static::placedAtLocation()->whereKey($this->id)->exists(); }

    /** Masih tercatat ditempatkan di lokasi (belum di-Checkin), apa pun statusnya sekarang (Dipakai, Dalam Perbaikan, Hilang). */
    public function hasOpenPlacement(): bool { return static::whereKey($this->id)->whereNull('employee_id')->whereRaw(self::PLACED_SQL)->exists(); }

    /** Tahun aset (tahun beli; aset sewa = tahun mulai sewa), untuk teks label. */
    public function labelYear(): ?string { return $this->purchase_date?->format('Y'); }

    /** Teks serial di label & BAST: "2021 | SND958E76EE8" (tanpa tahun bila tanggal beli kosong). */
    public function labelSerialText(): string
    {
        $sn = filled($this->serial_number) ? (string) $this->serial_number : '-';
        return ($y = $this->labelYear()) ? "{$y} | {$sn}" : $sn;
    }

    /** Sisa hari sampai sewa berakhir (negatif = lewat jatuh tempo). */
    public function getRentalDaysLeftAttribute(): ?int
    {
        return $this->rental_end ? (int) now()->startOfDay()->diffInDays($this->rental_end, false) : null;
    }

    /** Pencadangan aktif untuk rencana kedatangan karyawan (satu aset hanya bisa dicadangkan sekali). */
    public function reservationItem() { return $this->hasOne(ArrivalPlanItem::class)->whereIn('status', ['planned', 'prepared', 'ready']); }

    // ---- SIMA Asset Agent (dipindah dari SIMA): token, laporan terkini, perintah, chat, riwayat spesifikasi ----
    public function agentTokens() { return $this->hasMany(AssetAgentToken::class); }
    /** Laporan TERKINI (satu baris per aset, bukan log). */
    public function agentHeartbeat() { return $this->hasOne(AssetHeartbeat::class); }
    public function chatSessions() { return $this->hasMany(AgentChatSession::class)->orderByDesc('id'); }
    public function agentCommands() { return $this->hasMany(AssetAgentCommand::class)->orderByDesc('id'); }
    public function metricLogs() { return $this->hasMany(AssetMetricLog::class)->orderBy('reported_at'); }
    public function agentEvents() { return $this->hasMany(AssetAgentEvent::class)->orderByDesc('occurred_at')->orderByDesc('id'); }
    public function anomalyLogs() { return $this->hasMany(AssetAnomalyLog::class)->orderByDesc('detected_at')->orderByDesc('id'); }
    public function specChanges() { return $this->hasMany(AssetSpecChange::class)->orderByDesc('changed_at')->orderByDesc('id'); }

    public function category() { return $this->belongsTo(Category::class); }
    public function vendor() { return $this->belongsTo(Vendor::class); }
    public function employee() { return $this->belongsTo(Employee::class); }
    public function location() { return $this->belongsTo(Location::class); }
    public function bastFiles() { return $this->hasMany(AssetBastFile::class); }
    public function rentalContracts() { return $this->hasMany(RentalContract::class)->orderByDesc('start_date')->orderByDesc('id'); }

    /** Kontrak berjalan (periode terbaru) per jenis, urut dari yang paling baru berakhir. Kunci = jenis (huruf kecil). */
    public function currentContracts(): \Illuminate\Support\Collection
    {
        return $this->rentalContracts->groupBy(fn ($c) => $c->groupKey())
            ->map(fn ($rows) => $rows->sortByDesc(fn ($c) => $c->end_date->timestamp . str_pad((string) $c->id, 10, '0', STR_PAD_LEFT))->values())
            ->sortByDesc(fn ($rows) => $rows[0]->end_date->timestamp);
    }

    /** Status kontrak sewa aset: Masa Aktif / Expired (berdasarkan tanggal berakhir sewa), atau Dikembalikan. */
    public function getRentalContractStatusAttribute(): ?string
    {
        if (! $this->isRental() || ! $this->rental_end) return null;
        if ($this->status === 'returned') return 'Dikembalikan';
        return $this->rental_days_left >= 0 ? 'Masa Aktif' : 'Expired';
    }
    public function tagAliases() { return $this->hasMany(AssetTagAlias::class); }

    /**
     * Cari aset dari hasil scan / ketikan: kode aset, serial number, atau kode yang pernah dipakai aset itu.
     * Isi QR berbentuk alamat (…/s/KODE atau …?kode=KODE) juga dikenali.
     */
    public static function findByCode(string $scan): ?self
    {
        $code = static::extractCode($scan);
        if ($code === '') return null;
        // persis dulu; lalu tanpa membedakan huruf (PostgreSQL membedakan huruf pada "=", SIMA/MariaDB tidak: scan 'akp-it-nb-0001' harus tetap ketemu)
        $lc = mb_strtolower($code);
        return static::where('asset_tag', $code)->orWhere('serial_number', $code)->first()
            ?? static::whereIn('id', AssetTagAlias::where('tag', $code)->pluck('asset_id'))->first()
            ?? static::whereRaw('lower(asset_tag) = ?', [$lc])->orWhereRaw('lower(serial_number) = ?', [$lc])->first()
            ?? static::whereIn('id', AssetTagAlias::whereRaw('lower(tag) = ?', [$lc])->pluck('asset_id'))->first();
    }

    /** Ambil kode dari teks scan: alamat (path terakhir atau parameter kode) atau teks biasa. */
    public static function extractCode(string $scan): string
    {
        $scan = trim($scan);
        if (preg_match('#^https?://#i', $scan)) {
            $parts = parse_url($scan);
            parse_str($parts['query'] ?? '', $q);
            $scan = isset($q['kode']) && is_string($q['kode']) ? $q['kode'] : rawurldecode(basename($parts['path'] ?? ''));
        }
        return trim($scan);
    }

    public function assignments() { return $this->hasMany(AssetAssignment::class)->latest('assigned_at')->latest('id'); }
    public function repairs() { return $this->hasMany(Repair::class)->latest('reported_at'); }
    public function disposals() { return $this->hasMany(Disposal::class); }
    public function components()
    {
        return $this->hasMany(StockMovement::class)->where('stockable_type', Component::class);
    }

    /** Dokumen pemasangan / pelepasan komponen pada aset ini (terbaru dulu). */
    /** Semua dokumen barang pendukung / komponen yang menyangkut aset ini: sebagai perangkat tujuan, atau sebagai komponen (RAM / HDD / SSD) di dalamnya. */
    public function handoverDocs()
    {
        return AccessoryHandover::query()->where(fn ($q) => $q->where('asset_id', $this->id)
            ->orWhereHas('items', fn ($i) => $i->where('stockable_type', self::class)->where('stockable_id', $this->id)))
            ->latest('handed_at')->latest('id');
    }
    public function installHandovers() { return $this->hasMany(AccessoryHandover::class, 'asset_id')->where('type', 'install')->latest('handed_at')->latest('id'); }

    // ── RAM / HDD / SSD sebagai aset (induk-anak) ───────────────────────────────────────────────────────────────────────────
    /** Awalan kategori yang dianggap komponen internal komputer => jenis spesifikasi yang diperbarui di aset induk. */
    public const PART_KINDS = ['RAM' => 'ram', 'HDD' => 'hdd', 'SSD' => 'hdd'];

    public function parent() { return $this->belongsTo(self::class, 'parent_asset_id'); }
    public function children() { return $this->hasMany(self::class, 'parent_asset_id'); }

    /** 'RAM' | 'HDD' | 'SSD' bila kategori aset ini adalah komponen internal, selain itu null. */
    public static function partPrefix(int|string|null $categoryId): ?string
    {
        static $cache = [];
        if (! $categoryId) return null;
        return $cache[$categoryId] ??= (function () use ($categoryId) {
            $p = strtoupper((string) Category::find($categoryId)?->code_prefix);
            return isset(self::PART_KINDS[$p]) ? $p : '';
        })() ?: null;
    }
    public function partKind(): ?string { return static::partPrefix($this->category_id); }

    /** Isi kolom RAM / HDD pada spesifikasi aset induk dari RAM/HDD/SSD yang terpasang. Kolom tanpa komponen terpasang tidak diubah. */
    /** @return array<int,array{key:string,label:string,from:?string,to:string}> perubahan spesifikasi (sebelum -> sesudah) */
    public function syncSpecFromParts(): array
    {
        $changes = [];
        $parts = $this->children()->with('category')->get();
        $spec = (array) $this->spec_data;
        $ram = $parts->filter(fn ($p) => $p->partKind() === 'RAM' && $p->capacity_gb);
        if ($ram->isNotEmpty()) {
            $type = $ram->map(fn ($p) => preg_match('/DDR\d/i', $p->specs . ' ' . $p->model, $m) ? strtoupper($m[0]) : null)->filter()->first();
            $spec['ram'] = trim($ram->sum('capacity_gb') . ' GB' . ($type ? ' ' . $type : ''));
            if (($this->spec_data['ram'] ?? null) !== $spec['ram']) $changes[] = ['key' => 'ram', 'label' => 'RAM', 'from' => $this->spec_data['ram'] ?? null, 'to' => $spec['ram']];
        }
        $disk = $parts->filter(fn ($p) => in_array($p->partKind(), ['HDD', 'SSD'], true) && $p->capacity_gb);
        if ($disk->isNotEmpty()) {
            $spec['hdd'] = $disk->map(function ($p) {
                $g = (int) $p->capacity_gb;
                $size = $g >= 1000 && $g % 1000 === 0 ? ($g / 1000) . ' TB' : $g . ' GB';
                $nvme = $p->partKind() === 'SSD' && preg_match('/nvme/i', $p->specs . ' ' . $p->model) ? ' NVMe' : '';
                return $p->partKind() . $nvme . ' ' . $size;
            })->implode(' + ');
            if (($this->spec_data['hdd'] ?? null) !== $spec['hdd']) $changes[] = ['key' => 'hdd', 'label' => 'HDD', 'from' => $this->spec_data['hdd'] ?? null, 'to' => $spec['hdd']];
        }
        if ($spec !== (array) $this->spec_data) {
            $this->spec_data = $spec;
            $this->save();
        }
        return $changes;
    }

    /** Komponen terpasang = install - uninstall, per komponen (pada $asOf bila diberikan, bila tidak: saat ini). */
    public function installedComponents(?\Illuminate\Support\Carbon $asOf = null)
    {
        return StockMovement::where('asset_id', $this->id)
            ->where('stockable_type', Component::class)
            ->whereIn('type', ['install', 'uninstall'])
            ->when($asOf, fn ($q) => $q->where('moved_at', '<=', $asOf))        // keadaan pada tanggal tertentu (mis. saat BAST dibuat)
            ->get()->toBase()->groupBy('stockable_id')
            ->map(fn ($rows, $id) => [
                'component' => Component::withTrashed()->find($id),
                'qty' => (float) $rows->sum(fn ($r) => $r->type === 'install' ? $r->qty : -$r->qty),
            ])->filter(fn ($r) => $r['qty'] > 0 && $r['component'] !== null)->values();   // komponen yang datanya sudah dihapus permanen dilewati (tidak membuat halaman error)
    }

    /**
     * Accessories yang menjadi kelengkapan perangkat ini (stok keluar ke tujuan Perangkat dikurangi pengembalian), pada $asOf bila diberikan.
     * @return \Illuminate\Support\Collection<int,array{accessory:Accessory,qty:int,added_at:?\Illuminate\Support\Carbon}>
     */
    public function attachedAccessories(?\Illuminate\Support\Carbon $asOf = null)
    {
        return StockMovement::where('asset_id', $this->id)
            ->where('stockable_type', Accessory::class)
            ->whereIn('type', ['out', 'return'])
            ->when($asOf, fn ($q) => $q->where('moved_at', '<=', $asOf))
            ->orderBy('moved_at')->get()->toBase()->groupBy('stockable_id')
            ->map(fn ($rows, $id) => [
                'accessory' => Accessory::withTrashed()->find($id),
                'qty' => (int) $rows->sum(fn ($r) => $r->type === 'out' ? $r->qty : -$r->qty),
                'added_at' => $rows->where('type', 'out')->last()?->moved_at,
            ])->filter(fn ($r) => $r['qty'] > 0 && $r['accessory'] !== null)->values();
    }

    /**
     * Komponen terpasang beserta data yang terhubung: tanggal pasang terakhir, dokumen pemasangan (bila ada), serta PO / harga dari pembelian.
     * @return \Illuminate\Support\Collection<int,array{component:Component,qty:float,installed_at:?\Illuminate\Support\Carbon,doc:?AccessoryHandover,po:?string,cost:float}>
     */
    public function installedComponentsDetailed(?\Illuminate\Support\Carbon $asOf = null)
    {
        return $this->installedComponents($asOf)->map(function ($r) use ($asOf) {
            $c = $r['component'];
            $last = StockMovement::where('asset_id', $this->id)->where('stockable_type', Component::class)->where('stockable_id', $c->id)->where('type', 'install')
                ->when($asOf, fn ($q) => $q->where('moved_at', '<=', $asOf))->orderByDesc('moved_at')->orderByDesc('id')->first();
            $doc = $last?->handoverItem?->handover;
            $receipt = $c->latestReceipt();
            return ['component' => $c, 'qty' => $r['qty'], 'installed_at' => $last?->moved_at, 'doc' => ($doc && $doc->type === 'install') ? $doc : null,
                'po' => ($receipt ?? $c)->reference_no ?: null, 'cost' => (float) ($receipt?->unit_price ?? $c->price ?? 0)];
        });
    }

    /** Awalan kode aset (menu Pengaturan; bawaan AKP-IT). */
    public static function tagPrefix(): string
    {
        return strtoupper(trim((string) Setting::get('asset_tag_prefix', config('asset_tag.prefix')))) ?: 'AKP-IT';
    }

    /** Jumlah digit nomor urut pada kode aset (bawaan 4: AKP-IT-NB-0001). Bisa diubah lewat ASSET_TAG_DIGITS atau pengaturan asset_tag_digits (3–8). */
    public static function tagDigits(): int
    {
        return max(3, min(8, (int) (Setting::get('asset_tag_digits') ?: config('asset_tag.digits', 4))));
    }

    /** Kode berikutnya: {awalan}-{kategori}-{urut}; urut berjalan per kategori (termasuk aset yang sudah dihapus), tanpa tahun. */
    public static function nextTag(string $prefix, string $categoryCode): string
    {
        $head = strtoupper($prefix) . '-' . strtoupper($categoryCode ?: 'AST') . '-';
        $max = 0;
        foreach (static::withTrashed()->where('asset_tag', 'like', $head . '%')->pluck('asset_tag') as $t) {
            if (preg_match('/-(\d+)$/', $t, $m)) $max = max($max, (int) $m[1]);
        }
        return $head . str_pad((string) ($max + 1), static::tagDigits(), '0', STR_PAD_LEFT);
    }

    public static function generateTag(Category $category): string
    {
        return static::nextTag(static::tagPrefix(), (string) $category->code_prefix);
    }
}
