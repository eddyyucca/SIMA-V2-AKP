<?php

namespace App\Filament\Pages;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Cek barang yang dipegang seorang karyawan (baca saja). Pengembalian barang dilakukan per aset lewat Checkin;
 * halaman ini hanya menampilkan apa yang masih dipegang, plus peringatan karyawan resign yang belum mengembalikan barang.
 * Slug tetap "offboarding" agar tautan lama tidak rusak.
 */
class Offboarding extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;
    protected static string|UnitEnum|null $navigationGroup = 'Transaksi';
    protected static ?int $navigationSort = 6;
    protected static ?string $title = 'Cek Barang Karyawan';
    protected static ?string $navigationLabel = 'Cek Barang Karyawan';
    protected static ?string $slug = 'offboarding';
    protected string $view = 'filament.pages.offboarding';

    public ?int $employeeId = null;
    public string $search = '';

    public static function canAccess(): bool { return auth()->user()?->can('manage inventory') ?? false; }

    public function mount(): void
    {
        $this->employeeId = request('employee') ? (int) request('employee') : null;
    }

    public function pick(int $id): void
    {
        $this->employeeId = $id;
        $this->search = '';
    }

    public function clear(): void
    {
        $this->employeeId = null;
    }

    protected function getViewData(): array
    {
        $emp = $this->employeeId ? Employee::with('department')->find($this->employeeId) : null;

        $matches = collect();
        if (! $emp && mb_strlen(trim($this->search)) >= 2) {
            $like = '%' . trim($this->search) . '%';
            $matches = Employee::with('department')->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('nik', 'like', $like))
                ->orderBy('name')->limit(15)->get();
        }

        $assets = collect();
        $since = collect();
        $history = collect();
        if ($emp) {
            $assets = Asset::with(['category', 'location'])->where('employee_id', $emp->id)->orderBy('asset_tag')->get();
            $since = AssetAssignment::whereIn('asset_id', $assets->pluck('id'))->where('to_employee_id', $emp->id)
                ->selectRaw('asset_id, max(assigned_at) as since')->groupBy('asset_id')->pluck('since', 'asset_id');
            $history = $this->history($emp, $assets->pluck('id')->all());
        }

        return [
            'emp' => $emp,
            'matches' => $matches,
            'assets' => $assets,
            'since' => $since,
            'history' => $history,
            'accessories' => $emp ? $emp->heldAccessories() : collect(),
            'seats' => $emp ? $emp->licenseSeats()->with('license')->get() : collect(),
            'resignedHolding' => $emp ? collect() : Employee::resignedHolding(),
        ];
    }

    /**
     * Aset yang PERNAH dipakai karyawan tetapi sudah tidak dipegang lagi, dari riwayat serah terima / pengembalian / mutasi.
     * Per aset: tanggal pertama diterima, tanggal terakhir dikembalikan, berapa kali diterima, kondisi saat dikembalikan, dan nomor BAST serah terima terakhir (pengembalian tidak memakai BAST).
     */
    private function history(Employee $emp, array $heldIds)
    {
        return AssetAssignment::with(['asset.category'])
            ->where(fn ($q) => $q->where('to_employee_id', $emp->id)->orWhere('from_employee_id', $emp->id))
            ->whereNotIn('asset_id', $heldIds)
            ->orderBy('assigned_at')->orderBy('id')->get()
            ->groupBy('asset_id')
            ->map(function ($rows) use ($emp) {
                $in = $rows->where('to_employee_id', $emp->id);
                $out = $rows->where('from_employee_id', $emp->id);
                $last = $out->last();
                return [
                    'asset' => $rows->first()->asset,
                    'first_in' => $in->first()?->assigned_at,
                    'last_out' => $last?->assigned_at,
                    'times' => $in->count(),
                    'condition' => $last?->condition,
                    'bast' => $in->filter(fn ($r) => $r->hasDocument())->last()?->bast_number,   // BAST serah terima terakhir; pengembalian tanpa BAST
                ];
            })
            ->filter(fn ($r) => $r['asset'])
            ->sortByDesc(fn ($r) => $r['last_out'] ?? $r['first_in'])
            ->values();
    }
}
