<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\Category;
use App\Support\DataVersion;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Mengosongkan Name (assets.spec_data, kunci "name") pada aset yang kategorinya bukan Laptop / PC.
 *
 * Penyimpanan sengaja tanpa event model: hook simpan Asset juga merapikan merek/model, tanggal scrap, dan kunci spesifikasi lain,
 * padahal di sini hanya Name yang boleh berubah. Log perubahan dan versi cache karena itu ditulis sendiri.
 */
class ClearNonComputerAssetNames extends Command
{
    private const BACKUP_DIR = 'asset-name-backup';

    private const BACKUP_HEADER = ['id', 'kode_aset', 'kategori', 'name_lama'];

    private const NAME_FILLED = "trim(coalesce(assets.spec_data->>'name', '')) <> ''";

    protected $signature = 'assets:clear-names
        {--force : jalankan perubahan (tanpa opsi ini hanya simulasi)}
        {--with-trashed : sertakan aset yang sudah dihapus (ada di filter "Dihapus")}
        {--restore= : kembalikan Name dari berkas CSV cadangan (juga simulasi bila tanpa --force)}';

    protected $description = 'Kosongkan Name pada aset selain Laptop / PC, dengan cadangan CSV yang bisa dikembalikan';

    public function handle(): int
    {
        try {
            // "--restore" tanpa nama berkas bernilai null; tanpa pemeriksaan ini "--restore --force" justru menjalankan pengosongan
            return $this->input->hasParameterOption('--restore') ? $this->restore((string) $this->option('restore')) : $this->clear();
        } catch (DomainException $e) {
            $this->error($e->getMessage().' Tidak ada data yang diubah.');

            return self::FAILURE;
        }
    }

    private function clear(): int
    {
        $computerIds = Asset::computerCategoryIds();
        if ($computerIds === []) {
            throw new DomainException('Kategori Laptop / PC tidak ditemukan, jadi semua aset akan dianggap "kategori lain".');
        }

        $targets = $this->targets($computerIds)->get();
        $this->showPlan($targets, $computerIds);

        if ($targets->isEmpty()) {
            $this->info('Tidak ada Name yang perlu dikosongkan.');

            return self::SUCCESS;
        }
        if (! $this->option('force')) {
            $this->warn("DRY-RUN: {$targets->count()} aset akan dikosongkan Name-nya. Tidak ada data yang diubah. Jalankan dengan --force untuk menerapkan.");

            return self::SUCCESS;
        }

        [$count, $file] = DB::transaction(function () use ($computerIds): array {
            $assets = $this->targets($computerIds)->lockForUpdate()->get();
            $keptBefore = $this->keptCount($computerIds);
            $file = $this->backup($assets);
            foreach ($assets as $asset) {
                $this->saveSpec($asset, Asset::withoutSpecName($asset->spec_data));
            }
            if ($this->targets($computerIds)->exists() || $this->keptCount($computerIds) !== $keptBefore) {
                throw new DomainException('Hasil akhir tidak sesuai rencana, perubahan dibatalkan.');
            }

            return [$assets->count(), $file];
        });
        DataVersion::bump();

        $this->info("Selesai: Name pada {$count} aset dikosongkan dan tercatat di log perubahan.");
        $this->line('Cadangan CSV : '.Storage::disk('local')->path($file));
        $this->line("Mengembalikan: php artisan assets:clear-names --restore={$file} --force");

        return self::SUCCESS;
    }

    private function restore(string $path): int
    {
        $rows = $this->readBackup($path);
        $force = (bool) $this->option('force');

        [$restored, $skipped] = DB::transaction(function () use ($rows, $force): array {
            $assets = Asset::withTrashed()->whereIn('id', array_column($rows, 'id'))->lockForUpdate()->get()->keyBy('id');
            $restored = $skipped = [];
            foreach ($rows as $row) {
                $asset = $assets->get((int) $row['id']);
                $current = trim((string) ($asset?->spec_data['name'] ?? ''));
                $reason = match (true) {
                    $asset === null => 'aset tidak ditemukan',
                    $asset->asset_tag !== $row['kode_aset'] => "kode aset sekarang {$asset->asset_tag}",
                    $current === trim($row['name_lama']) => 'Name sudah sama',
                    $current !== '' => "sudah terisi Name lain: {$current}",
                    default => null,
                };
                if ($reason !== null) {
                    $skipped[] = [$row['id'], $row['kode_aset'], $row['name_lama'], $reason];

                    continue;
                }
                if ($force) {
                    $this->saveSpec($asset, ['name' => $row['name_lama']] + (array) $asset->spec_data);
                }
                $restored[] = [$row['id'], $row['kode_aset'], $row['name_lama']];
            }

            return [$restored, $skipped];
        });

        if ($restored !== []) {
            $this->table(['ID', 'Kode aset', 'Name dikembalikan'], $restored);
        }
        if ($skipped !== []) {
            $this->warn(count($skipped).' baris dilewati:');
            $this->table(['ID', 'Kode aset', 'Name di cadangan', 'Alasan'], $skipped);
        }
        if (! $force) {
            $this->warn('DRY-RUN: '.count($restored).' Name akan dikembalikan. Tidak ada data yang diubah. Tambahkan --force untuk menerapkan.');

            return self::SUCCESS;
        }
        DataVersion::bump();
        $this->info('Selesai: '.count($restored).' Name dikembalikan dan tercatat di log perubahan.');

        return self::SUCCESS;
    }

    /**
     * Aset selain Laptop / PC yang masih menyimpan Name.
     *
     * @param  array<int, int>  $computerIds
     * @return Builder<Asset>
     */
    private function targets(array $computerIds, ?bool $withTrashed = null): Builder
    {
        return Asset::query()->when($withTrashed ?? $this->option('with-trashed'), fn (Builder $query) => $query->withTrashed())
            ->whereNotIn('category_id', $computerIds)->whereRaw(self::NAME_FILLED)->orderBy('asset_tag');
    }

    /** @param  array<int, int>  $computerIds */
    private function keptCount(array $computerIds): int
    {
        return Asset::withTrashed()->whereIn('category_id', $computerIds)->whereRaw(self::NAME_FILLED)->count();
    }

    /**
     * @param  Collection<int, Asset>  $targets
     * @param  array<int, int>  $computerIds
     */
    private function showPlan(Collection $targets, array $computerIds): void
    {
        $categories = $this->categoryNames();

        $this->line('Name yang akan DIKOSONGKAN, per kategori:');
        $perCategory = $targets->countBy('category_id')->sortDesc();
        $this->table(['Kategori', 'Jumlah'], [
            ...$perCategory->map(fn (int $count, int $id) => [$categories[$id] ?? "#{$id}", $count])->values()->all(),
            ['TOTAL', $targets->count()],
        ]);
        if (($rental = $targets->where('ownership', 'rental')->count()) > 0) {
            $this->line("Termasuk {$rental} aset sewa (tidak tampil di menu Aset, adanya di menu Aset Sewa).");
        }
        $trashed = $this->targets($computerIds, true)->onlyTrashed()->count();
        if ($trashed > 0) {
            $this->line($this->option('with-trashed')
                ? "Termasuk {$trashed} aset yang sudah dihapus."
                : "Di luar hitungan: {$trashed} aset yang sudah dihapus juga masih punya Name (sertakan dengan --with-trashed).");
        }

        $this->newLine();
        $this->line('Name yang TETAP disimpan (tidak disentuh):');
        $kept = Asset::query()->whereIn('category_id', $computerIds)->whereRaw(self::NAME_FILLED)
            ->selectRaw('category_id, count(*) as total')->groupBy('category_id')->toBase()->pluck('total', 'category_id');
        $this->table(['Kategori', 'Jumlah'], $kept->map(fn ($count, $id) => [$categories[$id] ?? "#{$id}", $count])->values()->all());

        if ($targets->isNotEmpty()) {
            $this->line('Daftar aset yang akan dikosongkan Name-nya:');
            $this->table(['ID', 'Kode aset', 'Kategori', 'Name sekarang'], $targets
                ->map(fn (Asset $asset) => [$asset->id, $asset->asset_tag, $categories[$asset->category_id] ?? '-', $asset->spec_data['name']])->all());
        }
    }

    /** @return array<int, string> */
    private function categoryNames(): array
    {
        return Category::withTrashed()->pluck('name', 'id')->all();
    }

    /**
     * Tulis cadangan lalu baca ulang; tanpa cadangan yang terbukti lengkap, tidak ada yang diubah.
     *
     * @param  Collection<int, Asset>  $assets
     */
    private function backup(Collection $assets): string
    {
        $categories = $this->categoryNames();
        $rows = $assets->map(fn (Asset $asset) => [
            (string) $asset->id, $asset->asset_tag, $categories[$asset->category_id] ?? '', (string) $asset->spec_data['name'],
        ])->all();

        $stream = fopen('php://temp', 'r+');
        foreach ([self::BACKUP_HEADER, ...$rows] as $row) {
            fputcsv($stream, $row, escape: '');
        }
        rewind($stream);
        $file = self::BACKUP_DIR.'/asset-names-'.now()->format('Ymd-His-u').'.csv';
        $written = Storage::disk('local')->put($file, (string) stream_get_contents($stream));
        fclose($stream);

        if (! $written || array_map('array_values', $this->readBackup($file)) !== $rows) {
            throw new DomainException('Cadangan CSV gagal ditulis dengan lengkap.');
        }

        return $file;
    }

    /**
     * Baca cadangan: jalur di storage/app/private, nama berkasnya saja, atau jalur lengkap.
     *
     * @return array<int, array{id: string, kode_aset: string, kategori: string, name_lama: string}>
     */
    private function readBackup(string $path): array
    {
        if (trim($path) === '') {
            throw new DomainException('Isi nama berkas cadangan: --restore=nama-berkas.csv.');
        }
        $disk = Storage::disk('local');
        $full = collect([$disk->path($path), $disk->path(self::BACKUP_DIR.'/'.$path), $path])->first(fn (string $candidate) => is_file($candidate));
        if ($full === null || ($stream = fopen($full, 'r')) === false) {
            throw new DomainException("Berkas cadangan tidak ditemukan: {$path}.");
        }

        $rows = [];
        $header = fgetcsv($stream, escape: '') ?: [];
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($header[0] ?? ''));
        while ($header === self::BACKUP_HEADER && ($row = fgetcsv($stream, escape: '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            if (count($row) !== count($header) || ! ctype_digit((string) $row[0]) || trim((string) $row[3]) === '') {
                fclose($stream);
                throw new DomainException('Baris '.(count($rows) + 2).' pada berkas cadangan tidak valid.');
            }
            $rows[] = array_combine($header, $row);
        }
        fclose($stream);
        if ($header !== self::BACKUP_HEADER) {
            throw new DomainException('Judul kolom berkas cadangan harus: '.implode(',', self::BACKUP_HEADER).'.');
        }

        return $rows;
    }

    /**
     * Simpan spec_data saja, lalu catat ke log dengan bentuk yang sama seperti log otomatis (trait Audited).
     *
     * @param  array<string, mixed>|null  $spec
     */
    private function saveSpec(Asset $asset, ?array $spec): void
    {
        $old = $asset->spec_data;
        $asset->spec_data = $spec;
        $asset->saveQuietly();

        activity()->performedOn($asset)->event('updated')
            ->withProperties(['attributes' => ['spec_data' => $spec], 'old' => ['spec_data' => $old], 'source' => 'assets:clear-names'])
            ->log('updated');
    }
}
