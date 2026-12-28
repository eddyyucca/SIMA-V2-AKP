<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lokasi asal pada riwayat pemegang. Sebelumnya hanya karyawan asal yang dicatat, sehingga aset yang kembali dari sebuah
 * lokasi tertulis "Dari Gudang IT".
 *
 * Riwayat lama diisi dari bukti yang ada, bukan perkiraan: log audit aset menyimpan lokasi sebelum perpindahan; bila lognya
 * tidak ada, pengembalian tanpa karyawan mengambil lokasi penempatan tepat sebelumnya. Selain itu dibiarkan kosong.
 */
return new class extends Migration
{
    private const LOG_WINDOW_SECONDS = 5;

    public function up(): void
    {
        Schema::table('asset_assignments', function (Blueprint $t) {
            $t->foreignId('from_location_id')->nullable()->after('from_employee_id')->constrained('locations')->nullOnDelete();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('asset_assignments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('from_location_id');
        });
    }

    public function backfill(): void
    {
        $locations = DB::table('locations')->pluck('id')->flip();

        foreach (DB::table('asset_assignments')->distinct()->orderBy('asset_id')->pluck('asset_id') as $assetId) {
            $logs = $this->movementLogs((int) $assetId);
            $prev = null;

            foreach (DB::table('asset_assignments')->where('asset_id', $assetId)->orderBy('id')->get() as $row) {
                $origin = $this->origin($row, $prev, $logs);
                $row->from_location_id = $origin !== null && $locations->has($origin) ? $origin : null;
                if ($row->from_location_id !== null) {
                    DB::table('asset_assignments')->where('id', $row->id)->update(['from_location_id' => $row->from_location_id]);
                }
                $prev = $row;
            }
        }
    }

    private function origin(object $row, ?object $prev, array &$logs): ?int
    {
        $origin = null;
        $log = $this->takeLog($row, $logs);
        if ($log !== null) {
            // lokasi tidak ada di log = tidak berubah, jadi lokasi asal sama dengan lokasi pada baris ini
            $origin = array_key_exists('location_id', $log['old']) ? $log['old']['location_id'] : $row->location_id;
        } elseif ($row->type === 'checkin' && $row->from_employee_id === null && $prev?->type === 'checkout' && $prev->to_employee_id === null) {
            $origin = $prev->location_id;
        }

        // keluar lagi sesudah kembali ke stok: asalnya sama dengan tujuan pengembalian itu (kosong = stok IT)
        if ($origin !== null && $row->type === 'checkout' && $prev?->type === 'checkin' && (int) $origin === (int) $prev->location_id) {
            $origin = $prev->from_location_id !== null && (int) $prev->from_location_id !== (int) $prev->location_id ? $prev->location_id : null;
        }

        return $origin === null ? null : (int) $origin;
    }

    /** @return list<array{at: Carbon, new: array<string, mixed>, old: array<string, mixed>}> */
    private function movementLogs(int $assetId): array
    {
        return DB::table('activity_log')->where('subject_type', 'App\\Models\\Asset')->where('subject_id', $assetId)->where('event', 'updated')
            ->orderBy('id')->get(['properties', 'created_at'])
            ->map(function (object $l) {
                $p = json_decode((string) $l->properties, true) ?: [];

                return ['at' => Carbon::parse($l->created_at), 'new' => $p['attributes'] ?? [], 'old' => $p['old'] ?? []];
            })
            ->filter(fn (array $l) => array_key_exists('status', $l['new']) || array_key_exists('employee_id', $l['new']))
            ->values()->all();
    }

    /** Log audit milik perpindahan ini: tercatat sesaat sesudah barisnya dibuat dan statusnya cocok. Tiap log dipakai sekali. */
    private function takeLog(object $row, array &$logs): ?array
    {
        if ($row->created_at === null) {
            return null;
        }
        $created = Carbon::parse($row->created_at);

        foreach ($logs as $i => $log) {
            $status = $log['new']['status'] ?? null;
            $fits = match ($row->type) {
                'checkout' => in_array($status, ['deployed', 'borrowed'], true) && ($log['new']['employee_id'] ?? null) == $row->to_employee_id,
                'checkin' => $status === 'available' || ($status === null && ($log['new']['employee_id'] ?? null) === null),
                default => ($log['new']['employee_id'] ?? null) == $row->to_employee_id,
            };
            if ($fits && $log['at']->betweenIncluded($created, $created->copy()->addSeconds(self::LOG_WINDOW_SECONDS))) {
                unset($logs[$i]);

                return $log;
            }
        }

        return null;
    }
};
