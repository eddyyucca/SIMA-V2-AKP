<?php

namespace Database\Seeders;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Department;
use App\Models\Employee;
use App\Models\License;
use App\Models\Location;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ArrivalPlanService;
use App\Services\DisposalService;
use App\Services\LicenseService;
use App\Services\StockDocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Melengkapi data demo sampai ±100 aset beserta turunannya: karyawan, serah terima + BAST bertanda tangan (PDF), perbaikan,
 * disposal + Berita Acara, accessories / consumable / komponen + dokumen stok, lisensi, IP, rencana kedatangan, opname.
 * Jalankan SETELAH DemoDataSeeder:  php artisan db:seed --class=BulkDemoSeeder
 */
class BulkDemoSeeder extends DemoDataSeeder
{
    public function run(): void
    {
        if (Asset::count() >= 100 && ! env('DEMO_FORCE')) { $this->command?->warn('Sudah ≥ 100 aset (DEMO_FORCE=1 untuk memaksa).'); return; }
        mt_srand(4242);
        $staff = User::where('email', 'staff@inventaris.test')->firstOrFail();
        $mgmt = User::where('email', 'admin@inventaris.test')->firstOrFail();
        Auth::setUser($staff);
        $this->assets = app(\App\Services\AssetService::class);
        $this->stock = app(\App\Services\StockService::class);
        foreach (['assets', 'asset-docs'] as $d) Storage::disk('public')->makeDirectory($d);

        $dept = Department::pluck('id', 'name');
        $loc = Location::pluck('id', 'name');
        $ven = Vendor::pluck('id', 'name');
        $cat = Category::pluck('id', 'name');

        $emps = $this->employees($dept);
        $new = $this->assetsBulk($cat, $loc, $ven);
        $this->laptopSpecs();
        $this->decorate();
        $this->handoversBulk($new, $emps, $loc);
        $this->repairsBulk($new, $emps);
        $this->disposalsBulk($staff, $mgmt);
        $this->stockBulk($cat, $loc, $ven, $emps, $dept);
        $this->licensesBulk($ven, $emps);
        $this->ipBulk($loc);
        $this->arrivalBulk($loc, $dept, $staff);
        Auth::setUser($staff);
        $this->command?->info('Selesai: ' . Asset::count() . ' aset, ' . Employee::count() . ' karyawan, ' . Accessory::count() . ' accessories, ' . Consumable::count() . ' consumable, ' . Component::count() . ' komponen.');
    }

    private function employees($dept): array
    {
        $first = ['Ahmad', 'Budi', 'Citra', 'Dian', 'Eka', 'Fitri', 'Gilang', 'Hana', 'Indra', 'Joko', 'Kiki', 'Lutfi', 'Mega', 'Naufal', 'Oki', 'Prita', 'Qori', 'Rafi', 'Sari', 'Taufik', 'Umar', 'Vina', 'Wawan', 'Yoga', 'Zahra'];
        $last = ['Pratama', 'Santoso', 'Wijaya', 'Hidayat', 'Nugraha', 'Saputri', 'Ramadhan', 'Setiawan', 'Firmansyah', 'Utami', 'Kusuma', 'Lestari', 'Permana', 'Anggraini', 'Syahputra'];
        $pos = ['Staff Admin', 'Operator', 'Teknisi', 'Supervisor', 'Analis', 'Staff Gudang', 'Sales', 'Akuntan', 'Surveyor', 'HSE Officer', 'Planner', 'Engineer'];
        $names = $dept->keys()->values();
        for ($i = 0; $i < 40; $i++) {
            $n = $first[$i % count($first)] . ' ' . $last[($i * 7 + 3) % count($last)];
            if (Employee::where('name', $n)->exists()) $n .= ' ' . chr(65 + $i % 26) . '.';
            Employee::create([
                'nik' => (string) (2026100 + $i), 'email' => str($n)->lower()->replace([' ', '.'], ['.', ''])->append('@inventaris.test')->toString(), 'name' => $n,
                'department_id' => $dept[$names[$i % $names->count()]], 'position' => $pos[$i % count($pos)], 'phone' => '08' . mt_rand(1000000000, 9999999999),
            ]);
        }
        return Employee::where('status', '!=', 'resigned')->orWhereNull('status')->get()->all();
    }

    private function assetsBulk($cat, $loc, $ven): array
    {
        // kategori => [[merek, model, harga, spesifikasi]]
        $catalog = [
            'Laptop' => [['Lenovo', 'ThinkPad X1 Carbon Gen 11', 29500000, 'Core i9'], ['Dell', 'Precision 5680', 42000000, 'Core i9'], ['HP', 'ZBook Fury 16 G10', 39800000, 'Core i9'],
                ['Lenovo', 'ThinkPad T14s Gen 4', 21500000, 'Core i7'], ['HP', 'EliteBook 840 G10', 22900000, 'Core i7'], ['Dell', 'Latitude 7440', 23800000, 'Core i7'],
                ['Lenovo', 'ThinkPad E16 Gen 2', 15800000, 'Core Ultra 5'], ['Asus', 'ExpertBook B5 B5404', 16200000, 'Core Ultra 5'], ['Acer', 'TravelMate P4 TMP416', 13900000, 'Ryzen 5 HS'],
                ['Lenovo', 'IdeaPad Slim 3', 8900000, 'Core i5 U'], ['HP', '14s-dq5', 8200000, 'Core i5 U'], ['Asus', 'Vivobook 14 A1402', 7900000, 'Ryzen 5 U']],
            'PC Desktop' => [['Dell', 'OptiPlex 7010 SFF', 11800000, 'Core i5'], ['HP', 'EliteDesk 800 G9', 13200000, 'Core i7'], ['Lenovo', 'ThinkCentre M90s', 12400000, 'Core i5']],
            'Monitor' => [['Dell', 'P2723D 27"', 4900000, 'QHD IPS'], ['LG', '27UP600 27"', 5200000, '4K IPS'], ['Samsung', 'S27R650 27"', 3300000, 'FHD IPS'], ['Dell', 'U2723QE 27"', 8900000, '4K IPS Hub']],
            'Printer' => [['HP', 'LaserJet Pro MFP M428fdw', 8900000, 'Mono laser MFP'], ['Epson', 'L5290 EcoTank', 3900000, 'Inkjet MFP'], ['Brother', 'DCP-L2540DW', 3700000, 'Mono laser MFP']],
            'Perangkat Jaringan' => [['Cisco', 'Catalyst 1000 24P', 9800000, 'PoE switch'], ['Ubiquiti', 'UniFi U6 Pro', 2900000, 'Access Point'], ['Mikrotik', 'CCR2004-16G-2S+', 11500000, 'Router']],
            'Server' => [['Dell', 'PowerEdge R450', 52000000, 'Xeon Silver 4314, RAM 64GB']],
            'UPS' => [['APC', 'Smart-UPS SMC1500I', 7400000, '1500VA'], ['APC', 'Back-UPS BX1600MI', 2450000, '1600VA']],
            'Smartphone' => [['Samsung', 'Galaxy S24', 12900000, '8/256GB'], ['Apple', 'iPhone 15', 15800000, '128GB']],
            'Tablet' => [['Apple', 'iPad 10th Gen', 7900000, '64GB'], ['Samsung', 'Galaxy Tab S9 FE', 6900000, '6/128GB']],
        ];
        // komposisi 55 aset baru (laptop dominan agar dashboard laptop L1–L4 terisi)
        $mix = ['Laptop' => 22, 'PC Desktop' => 5, 'Monitor' => 8, 'Printer' => 4, 'Perangkat Jaringan' => 5, 'Server' => 1, 'UPS' => 3, 'Smartphone' => 4, 'Tablet' => 3];
        $locs = ['Kantor Pusat', 'ROOM SERVER', 'Ruang Server', 'Cabang Makassar', 'Cabang Palu'];
        $vens = ['PT Sumber Teknologi', 'CV Mitra Komputer', 'PT Global Network Indonesia'];
        $out = []; $n = 0;
        foreach ($mix as $c => $qty) {
            for ($i = 0; $i < $qty; $i++, $n++) {
                [$brand, $model, $price, $spec] = $catalog[$c][$i % count($catalog[$c])];
                $months = mt_rand(1, 40);
                $bought = now()->subMonths($months)->subDays(mt_rand(0, 25));
                $warr = [12, 24, 36][mt_rand(0, 2)];
                $l = $c === 'Server' ? 'Ruang Server' : $locs[mt_rand(0, 3)];
                $out[] = Asset::create([
                    'asset_tag' => Asset::generateTag(Category::find($cat[$c])), 'category_id' => $cat[$c], 'brand' => $brand, 'model' => $model,
                    'serial_number' => 'SN' . strtoupper(substr(md5("bulk$n$brand$model"), 0, 10)), 'specs' => $spec,
                    'purchase_date' => $bought, 'vendor_id' => $ven[$vens[$n % 3]], 'po_pr_no' => 'PO/' . $bought->format('Y/m') . '/' . str_pad((string) (300 + $n), 4, '0', STR_PAD_LEFT),
                    'purchase_price' => $price, 'warranty_until' => $bought->copy()->addMonths($warr), 'location_id' => $loc[$l], 'status' => 'available', 'condition' => 'good',
                    'created_at' => now()->subMonths(min(5, intdiv($months, 6)))->subDays(mt_rand(0, 25)),
                ]);
            }
        }
        // sisa jadi ±100: aset lawas untuk skenario disposal
        foreach ([['Laptop', 'Toshiba', 'Satellite C640', 4200000, 'Core i3 gen-2'], ['Laptop', 'Acer', 'Aspire 4750', 4600000, 'Core i3 gen-2'], ['Laptop', 'HP', 'Compaq 420', 4100000, 'Core i3'],
                  ['PC Desktop', 'Acer', 'Veriton M200', 3900000, 'Pentium'], ['PC Desktop', 'HP', 'Pro 3330 MT', 5100000, 'Core i3 gen-3'], ['Monitor', 'Acer', 'V193', 1050000, 'LCD 19"'],
                  ['Monitor', 'LG', 'W1943', 980000, 'LCD 19"'], ['Printer', 'Canon', 'LBP2900', 1900000, 'Mono laser'], ['Printer', 'Epson', 'L360', 1850000, 'Inkjet'],
                  ['UPS', 'Prolink', 'PRO700', 650000, '700VA'], ['Smartphone', 'Samsung', 'Galaxy J7', 2900000, '2/16GB'], ['Tablet', 'Lenovo', 'Tab 2 A10', 2100000, '1/16GB']] as $k => [$c, $b, $m, $pr, $sp]) {
            $bought = now()->subMonths(72 + $k * 3);
            $out[] = Asset::create([
                'asset_tag' => Asset::generateTag(Category::find($cat[$c])), 'category_id' => $cat[$c], 'brand' => $b, 'model' => $m, 'serial_number' => 'OLD' . strtoupper(substr(md5("old$k$m"), 0, 9)),
                'specs' => $sp . ' — usang', 'purchase_date' => $bought, 'vendor_id' => $ven['CV Mitra Komputer'], 'po_pr_no' => 'PO/' . $bought->format('Y/m') . '/' . str_pad((string) (50 + $k), 4, '0', STR_PAD_LEFT),
                'purchase_price' => $pr, 'warranty_until' => $bought->copy()->addMonths(12), 'location_id' => $loc['ROOM SERVER'], 'status' => 'available', 'condition' => $k % 3 === 0 ? 'major_damage' : 'minor_damage',
                'created_at' => now()->subMonths(5),
            ]);
        }
        return $out;
    }

    /** Spesifikasi lengkap laptop/PC: kolom "Name" memuat kelas L1–L4 yang dipakai dashboard Laporan. */
    private function laptopSpecs(): void
    {
        $tier = fn (string $s) => match (true) {
            str_contains($s, 'i9') => 'L1', str_contains($s, 'i7') => 'L2', str_contains($s, 'Ultra') || str_contains($s, 'HS') => 'L3', default => 'L4',
        };
        $cpuOf = ['L1' => ['Intel Core i9-12900H', 'AMD Ryzen 9 7940HS'], 'L2' => ['Intel Core i7-1355U', 'Intel Core i7-1255U', 'AMD Ryzen 7 5700U'], 'L3' => ['Intel Core Ultra 5 125H', 'AMD Ryzen 5 5600H'], 'L4' => ['Intel Core i5-1335U', 'Intel Core i5-1235U', 'AMD Ryzen 5 5500U']];
        $ram = ['L1' => '32 GB DDR5', 'L2' => '16 GB DDR4', 'L3' => '16 GB DDR5', 'L4' => '8 GB DDR4'];
        $i = 0;
        foreach (Asset::whereHas('category', fn ($q) => $q->where('name', 'Laptop'))->where('ownership', 'owned')->orderBy('id')->get() as $a) {
            $src = $a->specs . ' ' . $a->model;
            if (! preg_match('/i9|i7|Ultra|HS|i5|i3|Ryzen|M2|Celeron/', $src)) $src .= ' Core i5';
            $t = $tier($src);
            if (str_contains($src, 'i3') || str_contains($src, 'M2')) $t = 'L4';
            $cpus = $cpuOf[$t];
            $a->update(['spec_data' => [
                'name' => 'ASSET-' . $t, 'cpu' => $cpus[(++$i) % count($cpus)], 'ram' => $ram[$t],
                'hdd' => $t === 'L4' ? 'SSD 256 GB' : 'SSD NVMe 512 GB', 'vga' => $t === 'L1' ? 'NVIDIA GeForce RTX 3060' : 'Intel Iris Xe Graphics',
                'motherboard' => $a->brand . ' ' . $a->model, 'os' => 'Windows 11 Pro 23H2',
            ]]);
        }
        foreach (Asset::whereHas('category', fn ($q) => $q->where('name', 'PC Desktop'))->get() as $k => $a) {
            $a->update(['spec_data' => ['name' => 'PC-' . str_pad((string) ($k + 1), 3, '0', STR_PAD_LEFT), 'cpu' => 'Intel Core i5-12400', 'ram' => '16 GB DDR4', 'hdd' => 'SSD 512 GB', 'vga' => 'Onboard / Integrated', 'os' => 'Windows 11 Pro 23H2']]);
        }
    }

    /** Foto + invoice + kartu garansi untuk semua aset yang belum punya. */
    private function decorate(): void
    {
        $colors = ['Laptop' => [37, 99, 235], 'PC Desktop' => [79, 70, 229], 'Monitor' => [8, 145, 178], 'Printer' => [217, 119, 6], 'Perangkat Jaringan' => [5, 150, 105],
            'Server' => [190, 24, 93], 'UPS' => [101, 163, 13], 'Smartphone' => [124, 58, 237], 'Tablet' => [234, 88, 12]];
        foreach (Asset::with(['category', 'vendor'])->whereNull('photo_path')->get() as $a) {
            $photo = 'assets/' . $a->asset_tag . '.png';
            Storage::disk('public')->put($photo, $this->photo($a->asset_tag, $a->brand . ' ' . $a->model, $colors[$a->category->name] ?? [71, 85, 105]));
            $docs = ['asset-docs/' . $a->asset_tag . '-invoice.pdf'];
            Storage::disk('public')->put($docs[0], $this->doc('INVOICE PEMBELIAN', $a, "No. PO/PR: {$a->po_pr_no}", 'Total: Rp ' . number_format((float) $a->purchase_price, 0, ',', '.')));
            if ($a->warranty_until) {
                $docs[] = 'asset-docs/' . $a->asset_tag . '-garansi.pdf';
                Storage::disk('public')->put($docs[1], $this->doc('KARTU GARANSI', $a, 'Garansi resmi vendor', 'Berlaku sampai: ' . $a->warranty_until->format('d/m/Y')));
            }
            $a->update(['photo_path' => $photo, 'documents' => $docs]);
        }
    }

    private function handoversBulk(array $new, array $emps, $loc): void
    {
        $pool = collect($emps)->filter(fn ($e) => $e->isActive())->values();
        $k = 0; $bastN = 0;
        foreach ($new as $i => $a) {
            if ($a->purchase_date->lt(now()->subMonths(60))) continue;            // aset lawas tetap di gudang (untuk disposal)
            if ($i % 5 === 4) continue;                                            // ±20% tetap tersedia (spare)
            $emp = $pool[$k++ % $pool->count()];
            try {
                $asg = $this->assets->checkout($a, $emp, ['condition' => 'good', 'assigned_at' => now()->subDays(mt_rand(5, 300)), 'signature_receiver' => $this->signature(), 'signature_it' => $this->signature(), 'notes' => 'Serah terima aset baru']);
                if ($bastN++ % 3 === 0) {                                          // sepertiga punya PDF BAST bertanda tangan (hasil scan)
                    $path = 'bast-signed/' . $a->asset_tag . '-' . $asg->id . '.pdf';
                    Storage::disk('local')->put($path, $this->doc('BAST TERTANDATANGAN (SCAN)', $a->fresh(), 'No. BAST: ' . ($asg->bast_number ?? '-'), 'Diterima oleh: ' . $emp->name));
                    $this->assets->attachSignedBast($a->fresh(), $asg, $path, 'Scan BAST bertanda tangan basah');
                }
            } catch (\Throwable $e) { $this->command?->warn($a->asset_tag . ': ' . $e->getMessage()); }
        }
        // mutasi & pengembalian
        $dep = Asset::where('status', 'deployed')->whereNotNull('employee_id')->orderBy('id', 'desc')->take(12)->get();
        foreach ($dep->take(5) as $j => $a) {
            try { $this->assets->transfer($a, $pool[($j * 3 + 1) % $pool->count()], ['condition' => 'good', 'assigned_at' => now()->subDays(mt_rand(1, 20)), 'signature_receiver' => $this->signature(), 'signature_it' => $this->signature(), 'notes' => 'Mutasi antar karyawan']); } catch (\Throwable $e) {}
        }
        foreach ($dep->slice(5, 4) as $a) {
            try { $this->assets->checkin($a->fresh(), ['condition' => 'good', 'assigned_at' => now()->subDays(mt_rand(1, 10)), 'location_id' => $loc['ROOM SERVER'], 'signature_receiver' => $this->signature(), 'signature_it' => $this->signature(), 'notes' => 'Pengembalian ke ROOM SERVER']); } catch (\Throwable $e) {}
        }
        // beberapa dipinjam
        foreach (Asset::where('status', 'available')->whereHas('category', fn ($q) => $q->whereIn('name', ['Tablet', 'Laptop']))->where('purchase_date', '>', now()->subMonths(40))->take(3)->get() as $j => $a) {
            try { $this->assets->checkout($a, $pool[($j * 5 + 2) % $pool->count()], ['borrowed' => true, 'condition' => 'good', 'assigned_at' => now()->subDays(3 + $j), 'signature_receiver' => $this->signature(), 'signature_it' => $this->signature(), 'notes' => 'Dipinjam sementara']); } catch (\Throwable $e) {}
        }
    }

    private function repairsBulk(array $new, array $emps): void
    {
        $issues = [['Layar retak setelah terjatuh', 'Ganti panel LCD', 1850000, 'Lenovo Service Center'], ['Baterai cepat habis / menggembung', 'Ganti baterai original', 950000, 'CV Mitra Komputer'],
            ['Tidak bisa booting, layar hitam', 'Reinstall OS & ganti SSD', 780000, 'Andi Saputra (internal)'], ['Kipas berisik dan panas berlebih', 'Servis kipas + thermal paste', 250000, 'Andi Saputra (internal)'],
            ['Port USB-C longgar', 'Ganti board port', 540000, 'PT Sumber Teknologi'], ['Hasil cetak bergaris', 'Ganti drum unit', 1250000, 'Toko Sinar Jaya Printer'],
            ['Monitor berkedip', 'Ganti kabel & power board', 420000, 'CV Mitra Komputer'], ['Switch port mati', 'Ganti unit (klaim garansi)', 0, 'PT Global Network Indonesia'],
            ['Keyboard tumpah air', 'Ganti keyboard', 680000, 'CV Mitra Komputer'], ['UPS tidak mengisi baterai', 'Ganti baterai UPS', 560000, 'CV Mitra Komputer']];
        $targets = Asset::whereIn('status', ['available', 'deployed'])->where('purchase_date', '>', now()->subMonths(60))->orderByDesc('id')->get()->shuffle(new \Random\Randomizer(new \Random\Engine\Mt19937(7)))->take(10)->values();
        foreach ($targets as $i => $a) {
            try {
                [$issue, $action, $cost, $tech] = $issues[$i];
                $r = $this->assets->reportDamage($a, $a->employee, $issue);
                $r->update(['reported_at' => now()->subDays(8 + $i * 6)]);
                if ($i < 6) {                                    // selesai
                    $this->assets->finishRepair($r, ['action' => $action, 'cost' => $cost, 'technician_vendor' => $tech, 'warranty_claim' => $cost === 0]);
                    $r->update(['finished_at' => now()->subDays(4 + $i * 4)]);
                } elseif ($i < 9) {                              // sedang diproses
                    $r->update(['status' => 'in_progress', 'action' => 'Menunggu sparepart: ' . $action, 'technician_vendor' => $tech]);
                }                                                // terakhir: baru dilaporkan
            } catch (\Throwable $e) { $this->command?->warn('repair: ' . $e->getMessage()); }
        }
    }

    private function disposalsBulk(User $staff, User $mgmt): void
    {
        $svc = app(DisposalService::class);
        $old = Asset::where('status', 'available')->where('purchase_date', '<', now()->subMonths(60))->where('ownership', 'owned')->orderBy('id')->get()->values();
        $plan = [['approve', 'ewaste', null], ['approve', 'sell', 450000], ['approve', 'auction', 650000], ['approve', 'donate', null], ['approve', 'sell', 300000], ['approve', 'ewaste', null],
            ['approve', 'auction', 520000], ['reject', null, null], ['reject', null, null], ['pending', null, null], ['pending', null, null], ['pending', null, null]];
        $reasons = ['Usang, spesifikasi tidak lagi memenuhi kebutuhan', 'Rusak berat, biaya perbaikan melebihi nilai buku', 'Masa pakai habis (> 5 tahun)', 'Penggantian periodik perangkat', 'Sparepart sudah tidak tersedia', 'Tidak lagi digunakan oleh unit kerja'];
        foreach ($old as $i => $a) {
            if (! isset($plan[$i])) break;
            [$act, $method, $price] = $plan[$i];
            try {
                Auth::setUser($staff);
                $d = $svc->request($a->id, $reasons[$i % count($reasons)]);
                if ($act === 'pending') continue;
                Auth::setUser($mgmt);
                $act === 'approve' ? $svc->approve($d, $method, $price) : $svc->reject($d);
            } catch (\Throwable $e) { $this->command?->warn('disposal: ' . $e->getMessage()); }
        }
        Auth::setUser($staff);
    }

    private function stockBulk($cat, $loc, $ven, array $emps, $dept): void
    {
        $pool = collect($emps)->filter(fn ($e) => $e->isActive())->values();
        $docs = app(StockDocumentService::class);
        $attach = function (StockMovement $m, string $title) use ($docs) {
            $path = StockDocumentService::DIR . '/' . bin2hex(random_bytes(8)) . '.pdf';
            $html = '<html><body style="font-family:DejaVu Sans,sans-serif;font-size:12px"><h2 style="text-align:center">' . e($title) . '</h2><p>Referensi: ' . e($m->reference_no ?? '-') . '</p><p>Tanggal: ' . e((string) $m->created_at?->format('d/m/Y')) . '</p><p style="color:#888">Dokumen contoh (data demo).</p></body></html>';
            Storage::disk('local')->put($path, Pdf::loadHTML($html)->setPaper('a4')->output());
            $docs->attach($m, $path, basename($path), 'Dokumen pendukung');
        };

        $acc = [['Mouse USB Logitech B100', 'Aksesoris', 60, 10, 75000], ['Keyboard Wireless Combo', 'Aksesoris', 25, 5, 320000], ['Headset Logitech H111', 'Aksesoris', 20, 5, 160000], ['Mousepad Standar', 'Aksesoris', 50, 10, 25000],
            ['Dock USB-C 8-in-1', 'Aksesoris', 12, 3, 780000], ['Laptop Bag 14"', 'Aksesoris', 25, 6, 210000], ['Kabel LAN Patchcord 3m', 'Kabel & Konektor', 80, 20, 28000], ['Kabel VGA 1.5m', 'Kabel & Konektor', 30, 6, 35000],
            ['Kabel DisplayPort 2m', 'Kabel & Konektor', 20, 5, 95000], ['Adaptor USB-C ke HDMI', 'Kabel & Konektor', 15, 4, 140000], ['Speaker USB Mini', 'Aksesoris', 10, 3, 120000], ['Stand Laptop Aluminium', 'Aksesoris', 18, 4, 175000]];
        foreach ($acc as $k => [$name, $c, $qty, $min, $price]) {
            $o = Accessory::create(['name' => $name, 'category_id' => $cat[$c], 'brand_model' => explode(' ', $name)[0], 'qty_total' => 0, 'qty_available' => 0, 'min_qty' => $min, 'location_id' => $loc['ROOM SERVER'], 'unit_price' => $price, 'vendor_id' => $ven['Toko Aksesori Prima']]);
            $in = $this->stock->move($o, 'in', $qty, ['reason' => 'Pembelian', 'reference_no' => 'PO-2026-' . (200 + $k), 'vendor_id' => $ven['Toko Aksesori Prima'], 'unit_price' => $price, 'received_at' => now()->subDays(80 - $k)->toDateString(), 'moved_at' => now()->subDays(80 - $k)]);
            if ($k % 2 === 0) $attach($in, 'FAKTUR PEMBELIAN ' . $name);
            for ($j = 0; $j < 3; $j++) {
                try { $m = $this->stock->move($o, 'out', mt_rand(1, 3), ['employee_id' => $pool[($k * 3 + $j) % $pool->count()]->id, 'reason' => 'Checkout', 'moved_at' => now()->subDays(60 - $k - $j * 4)]); if ($j === 0 && $k % 3 === 0) $attach($m, 'BAST ACCESSORIES ' . $name); } catch (\Throwable $e) {}
            }
        }
        $con = [['Toner Brother TN-2380', 'Tinta & Toner', 'pcs', 8, 2, 980000], ['Tinta Epson 003 Cyan', 'Tinta & Toner', 'pcs', 12, 3, 98000], ['Tinta Epson 003 Magenta', 'Tinta & Toner', 'pcs', 12, 3, 98000], ['Tinta Epson 003 Yellow', 'Tinta & Toner', 'pcs', 12, 3, 98000],
            ['Kertas A3 80gsm', 'Kertas & Label', 'rim', 20, 5, 105000], ['Kertas F4 70gsm', 'Kertas & Label', 'rim', 40, 10, 48000], ['Label Stiker Aset 33x15', 'Kertas & Label', 'roll', 30, 8, 42000], ['Cleaning Kit Laptop', 'Kertas & Label', 'set', 15, 4, 35000],
            ['Toner HP 79A (CF279A)', 'Tinta & Toner', 'pcs', 6, 2, 1250000], ['Ribbon Label Brother TZe-251', 'Kertas & Label', 'roll', 25, 6, 185000], ['Isolasi Kabel (Cable Ties) 200 pcs', 'Kertas & Label', 'pack', 30, 8, 22000], ['Tisu Pembersih Layar', 'Kertas & Label', 'pack', 24, 6, 18000]];
        foreach ($con as $k => [$name, $c, $unit, $qty, $min, $price]) {
            $o = Consumable::create(['name' => $name, 'category_id' => $cat[$c], 'unit' => $unit, 'compatible_with' => 'Umum', 'qty' => 0, 'min_qty' => $min, 'location_id' => $loc['ROOM SERVER'], 'unit_price' => $price, 'vendor_id' => $ven['Toko Sinar Jaya Printer']]);
            $in = $this->stock->move($o, 'in', $qty, ['reason' => 'Pembelian', 'reference_no' => 'PO-2026-' . (240 + $k), 'vendor_id' => $ven['Toko Sinar Jaya Printer'], 'unit_price' => $price, 'received_at' => now()->subDays(70 - $k)->toDateString(), 'moved_at' => now()->subDays(70 - $k)]);
            if ($k % 2 === 1) $attach($in, 'FAKTUR PEMBELIAN ' . $name);
            for ($j = 0; $j < 3; $j++) {
                try { $this->stock->move($o, 'out', max(1, intdiv($qty, 8)), ['department_id' => $dept[['Finance', 'HRD', 'Operasional', 'Marketing', 'IT', 'Produksi'][($k + $j) % 6]], 'reason' => 'Pemakaian', 'notes' => 'Pemakaian rutin', 'moved_at' => now()->subDays(50 - $k - $j * 5)]); } catch (\Throwable $e) {}
            }
        }
        $cmp = [['RAM DDR5 16GB SODIMM', 'Memori', 'DDR5 4800MHz', 8, 2, 1150000], ['RAM DDR4 32GB SODIMM', 'Memori', 'DDR4 3200MHz', 5, 2, 1650000], ['RAM DDR4 8GB DIMM Desktop', 'Memori', 'DDR4 3200MHz', 10, 3, 420000],
            ['SSD NVMe 1TB', 'Storage', 'M.2 2280 Gen4', 6, 2, 1350000], ['SSD SATA 240GB', 'Storage', '2.5" SATA III', 10, 3, 380000], ['HDD 2TB 3.5"', 'Storage', 'SATA 7200rpm', 4, 2, 1050000],
            ['Baterai Laptop Dell Latitude', 'Sparepart', 'Original 54Wh', 4, 1, 1450000], ['Baterai Laptop HP ProBook', 'Sparepart', 'Original 45Wh', 4, 1, 1150000], ['Charger Laptop Lenovo 65W', 'Sparepart', 'USB-C 65W', 8, 2, 420000],
            ['Kipas Laptop Universal', 'Sparepart', 'Cooling fan', 6, 2, 180000], ['Keyboard Laptop ThinkPad', 'Sparepart', 'Layout US', 5, 2, 520000], ['Thermal Paste Arctic MX-4', 'Sparepart', '4g', 10, 3, 85000]];
        foreach ($cmp as $k => [$name, $c, $spec, $qty, $min, $price]) {
            $o = Component::create(['name' => $name, 'category_id' => $cat[$c], 'specs' => $spec, 'qty_total' => 0, 'qty_available' => 0, 'min_qty' => $min, 'location_id' => $loc['ROOM SERVER'], 'price' => $price, 'vendor_id' => $ven['CV Mitra Komputer'], 'warranty_until' => now()->addMonths(12)]);
            $in = $this->stock->move($o, 'in', $qty, ['reason' => 'Pembelian', 'reference_no' => 'PO-2026-' . (280 + $k), 'vendor_id' => $ven['CV Mitra Komputer'], 'unit_price' => $price, 'received_at' => now()->subDays(55 - $k)->toDateString(), 'moved_at' => now()->subDays(55 - $k)]);
            if ($k % 2 === 0) $attach($in, 'FAKTUR PEMBELIAN ' . $name);
        }
        // pasang komponen ke aset
        $svc = app(\App\Services\ComponentService::class);
        $lap = Asset::whereIn('status', ['available', 'deployed'])->whereHas('category', fn ($q) => $q->where('name', 'Laptop'))->orderByDesc('id')->take(6)->get();
        foreach ($lap as $k => $a) {
            try { $svc->install(Component::where('name', [0 => 'RAM DDR5 16GB SODIMM', 1 => 'SSD NVMe 1TB', 2 => 'RAM DDR4 32GB SODIMM'][$k % 3])->first(), $a, 1, 'Upgrade'); } catch (\Throwable $e) { $this->command?->warn('install: ' . $e->getMessage()); }
        }
    }

    private function licensesBulk($ven, array $emps): void
    {
        $svc = app(LicenseService::class);
        $rows = [['Microsoft Office 2021 LTSC', 'perpetual', 40, 52000000, null], ['AutoCAD LT', 'subscription', 6, 28800000, 9], ['Adobe Creative Cloud', 'subscription', 5, 42500000, 6], ['Zoom Workplace', 'subscription', 15, 9800000, 3],
            ['ESET Endpoint Security', 'subscription', 50, 21000000, 2], ['Veeam Backup Essentials', 'subscription', 4, 18500000, 11], ['Slack Business+', 'subscription', 25, 36000000, 8], ['Domain akp-asset.co.id', 'domain', 1, 380000, 1]];
        foreach ($rows as $k => [$name, $type, $seats, $price, $exp]) {
            $l = License::create(['name' => $name, 'type' => $type, 'license_key' => strtoupper(substr(md5("lic$k"), 0, 20)), 'seats' => $seats, 'purchase_date' => now()->subMonths(mt_rand(2, 10)), 'expires_at' => $exp ? now()->addMonths($exp)->addDays($k) : null, 'price' => $price, 'vendor_id' => $ven['PT Cloud Nusantara']]);
            foreach (collect($emps)->filter(fn ($e) => $e->isActive())->shuffle(new \Random\Randomizer(new \Random\Engine\Mt19937($k + 1)))->take(min($seats, 5)) as $e) { try { $svc->assign($l, $e); } catch (\Throwable $x) {} }
        }
    }

    private function ipBulk($loc): void
    {
        $names = ['Switch Gudang', 'AP Ruang Rapat', 'AP Lantai 2', 'Router Backup', 'Printer Network HP', 'NAS Backup', 'Server Aplikasi', 'Server Database', 'CCTV NVR Pusat', 'Firewall Utama', 'Switch Server', 'UPS Monitor'];
        $locs = ['Kantor Pusat', 'ROOM SERVER', 'Ruang Server', 'Cabang Makassar', 'Cabang Palu'];
        foreach ($names as $k => $n) {
            \App\Models\IpAddress::updateOrCreate(['ip_address' => '192.168.' . (20 + $k % 5) . '.' . (10 + $k)], ['device_name' => $n, 'username' => 'admin', 'password' => 'Demo-' . substr(md5("ipb$k"), 0, 10), 'location_id' => $loc[$locs[$k % 5]] ?? null, 'notes' => $k % 4 === 0 ? 'Perangkat penting — jangan di-restart jam kerja' : null]);
        }
    }

    private function arrivalBulk($loc, $dept, User $staff): void
    {
        Auth::setUser($staff);
        $svc = app(ArrivalPlanService::class);
        $free = Asset::where('status', 'available')->whereNull('employee_id')->where('ownership', 'owned')->whereDoesntHave('reservationItem')->whereHas('category', fn ($q) => $q->where('name', 'Laptop'))->where('purchase_date', '>', now()->subMonths(40))->orderByDesc('id')->get()->values();
        $names = [['Reza Mahendra', 'Engineer', 'IT'], ['Salsabila Putri', 'Staff Finance', 'Finance'], ['Tegar Wibowo', 'Operator', 'Produksi'], ['Ulfa Maharani', 'HR Officer', 'HRD'], ['Vino Bastian', 'Sales Executive', 'Marketing'],
            ['Winda Safitri', 'Legal Staff', 'Legal'], ['Xavier Pranata', 'Supervisor', 'Operasional'], ['Yunita Dewi', 'Analis Data', 'IT']];
        foreach ($names as $k => [$n, $pos, $d]) {
            try {
                $p = $svc->create(['name' => $n, 'nik' => (string) (2026300 + $k), 'email' => str($n)->lower()->replace(' ', '.')->append('@inventaris.test')->toString(), 'phone' => '0812345' . (60000 + $k), 'department_id' => $dept[$d], 'position' => $pos,
                    'arrival_date' => now()->addDays(2 + $k * 4)->toDateString(), 'location_id' => $loc['Kantor Pusat'], 'pic_id' => $staff->id, 'notes' => 'Persiapan laptop & perangkat kerja untuk karyawan baru.']);
                if ($a = $free->shift()) $svc->addAsset($p, $a);
                if ($k % 3 === 0 && ($a = $free->shift())) $svc->addAsset($p, $a);
                if ($k % 2 === 0) foreach ($p->items()->get() as $it) { $svc->setItemStatus($it, 'prepared'); $svc->setItemStatus($it->fresh(), 'ready'); }
            } catch (\Throwable $e) { $this->command?->warn('plan: ' . $e->getMessage()); }
        }
    }
}
