<?php

namespace App\Filament\Pages;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Location;
use App\Models\Vendor;
use App\Support\FriendlyErrors;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

class ImportAssets extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpOnSquare;
    protected static string|UnitEnum|null $navigationGroup = 'Inventaris';
    protected static ?int $navigationSort = 9;
    protected static ?string $navigationLabel = 'Import Aset';
    protected static ?string $title = 'Import Aset dari Excel / CSV';
    protected static ?string $slug = 'import-aset';
    protected string $view = 'filament.pages.import-assets';

    public $file = null;
    public array $errors_list = [];
    public ?int $imported = null;

    public static function canAccess(): bool { return auth()->user()?->can('manage inventory') ?? false; }

    /** Judul kolom → kunci spesifikasi: kunci (cpu, ram, …) atau label kolom diubah ke huruf kecil bergaris bawah ("Kapasitas HDD" → kapasitas_hdd). */
    public static function specColumns(): array
    {
        $out = [];
        foreach (Asset::specFields() as $key => $f) {
            $out[(string) $key] = (string) $key;
            $out[\Illuminate\Support\Str::slug($f[0], '_')] = (string) $key;
        }
        return $out;
    }

    /** Nilai spesifikasi dari satu baris impor. */
    public static function specFromRow(array $row): ?array
    {
        $data = [];
        foreach (static::specColumns() as $col => $key) {
            $v = trim((string) ($row[$col] ?? ''));
            if ($v !== '' && ! isset($data[$key])) $data[$key] = $v;
        }
        return Asset::cleanSpecData($data);
    }

    /** Simpan satu baris impor. Isian yang tidak bisa dibaca dilaporkan sebagai InvalidArgumentException dan barisnya tidak tersimpan. */
    private function importRow(array $r, Category $cat, ?string $sn): void
    {
        $date = function (string $col) use ($r): ?Carbon {
            $v = trim((string) ($r[$col] ?? ''));
            if ($v === '') return null;
            try {
                return is_numeric($v) ? Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($v)) : Carbon::parse($v);
            } catch (\Throwable) {
                throw new \InvalidArgumentException("tanggal '{$v}' pada kolom {$col} tidak dikenali (contoh: 2026-01-31).");
            }
        };
        $amount = function (string $col) use ($r): float {
            $v = trim((string) ($r[$col] ?? ''));
            if ($v !== '' && ! is_numeric($v)) throw new \InvalidArgumentException("kolom {$col} harus angka tanpa Rp atau pemisah ribuan (contoh: 8500000), bukan '{$v}'.");
            return (float) $v;
        };

        $rental = in_array(strtolower(trim((string) ($r['kepemilikan'] ?? ''))), ['sewa', 'rental'], true);
        $start = $rental ? $date('sewa_mulai') : null;
        $end = $rental ? $date('sewa_berakhir') : null;
        if ($rental && (! $start || ! $end)) throw new \InvalidArgumentException('aset sewa wajib mengisi sewa_mulai dan sewa_berakhir.');

        $spec = static::specFromRow($r);
        if (! Asset::isComputerCategory($cat->id)) $spec = Asset::withoutSpecName($spec);      // Name hanya untuk Laptop / PC
        Asset::create([
            'asset_tag' => Asset::generateTag($cat), 'category_id' => $cat->id,
            'brand' => $r['merek'] ?? null, 'model' => $r['model'] ?? null, 'serial_number' => $sn,
            'purchase_date' => $date('tanggal_beli'), 'purchase_price' => $amount('harga'),
            'warranty_until' => $date('garansi_sampai'),
            'location_id' => Location::whereCi('name', trim((string) ($r['lokasi'] ?? '')))->value('id'),
            'vendor_id' => Vendor::whereCi('name', trim((string) ($r['vendor'] ?? '')))->value('id'),
            'status' => 'available', 'condition' => 'good',
            'ownership' => $rental ? 'rental' : 'owned',
            'rental_contract_no' => $rental ? ($r['no_kontrak'] ?? null) : null,
            'rental_start' => $start,
            'rental_end' => $end,
            'rental_monthly_cost' => $rental ? $amount('biaya_sewa_bulanan') : 0,
            'spec_data' => $spec,
        ]);
        // aset sudah tersimpan: pada kolom berjenis Pilihan, nilai baru ikut masuk ke daftar pilihan (baris yang ditolak tidak mengubah pengaturan)
        foreach ($spec ?? [] as $key => $v) Asset::addSpecOption($key, $v);
    }

    public function import(): void
    {
        $this->validate(['file' => ['required', 'file', 'max:5120', \App\Support\SpreadsheetFile::extensionRule()]]);
        $reader = new \App\Reports\RowsImport;
        try {
            Excel::import($reader, $this->file->getRealPath(), null, \App\Support\SpreadsheetFile::readerType($this->file->getRealPath()));
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->danger()->title('File tidak bisa dibaca')->body('Pastikan file Excel/CSV dengan baris pertama berisi judul kolom. ' . mb_substr($e->getMessage(), 0, 140))->send();
            return;
        }
        $rows = $reader->rows;
        $errors = []; $ok = 0; $seen = [];

        DB::transaction(function () use ($rows, &$errors, &$ok, &$seen) {
            foreach ($rows as $i => $r) {
                $n = $i + 2; // baris di file (1 = header)
                $cat = Category::where('type', 'asset')->whereCi('name', trim((string) ($r['kategori'] ?? '')))->first();
                if (! $cat) { $errors[] = "Baris {$n}: kategori '" . ($r['kategori'] ?? '') . "' tidak dikenal."; continue; }
                $sn = \App\Support\SerialNumber::clean($r['serial_number'] ?? null);
                if ($sn && isset($seen[mb_strtolower($sn)])) {
                    $errors[] = "Baris {$n}: serial number '{$sn}' duplikat (sama dengan baris {$seen[mb_strtolower($sn)]} di file ini)."; continue;
                }
                if ($sn && ($h = \App\Support\SerialNumber::holder($sn))) {
                    $errors[] = "Baris {$n}: serial number '{$sn}' duplikat (sudah dipakai oleh {$h})."; continue;
                }
                if ($sn) $seen[mb_strtolower($sn)] = $n;
                try {
                    // transaksi per baris (savepoint): di PostgreSQL satu galat membatalkan seluruh transaksi, sehingga baris baik ikut hilang
                    DB::transaction(fn () => $this->importRow($r, $cat, $sn));
                    $ok++;
                } catch (\InvalidArgumentException $e) {
                    $errors[] = "Baris {$n}: " . $e->getMessage();
                } catch (QueryException $e) {
                    report($e);
                    $errors[] = "Baris {$n}: " . implode('. ', FriendlyErrors::fromQuery($e));
                } catch (\Throwable $e) {
                    report($e);
                    $errors[] = "Baris {$n}: " . $e->getMessage();
                }
            }
        });

        $this->errors_list = $errors;
        $this->imported = $ok;
        $this->file = null;
        Notification::make()->title("{$ok} aset diimpor, " . count($errors) . ' baris ditolak')->color($errors ? 'warning' : 'success')->send();
    }
}
