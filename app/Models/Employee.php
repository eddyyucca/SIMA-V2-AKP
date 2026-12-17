<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes, Audited, \App\Models\Concerns\BumpsDataVersion;
    protected $guarded = [];
    protected $casts = ['hris_missing_at' => 'datetime', 'hris_synced_at' => 'datetime'];

    protected static function booted(): void
    {
        // karyawan resign -> akun loginnya otomatis dinonaktifkan (tidak dihapus, supaya riwayat tetap utuh)
        static::saved(function (Employee $e) {
            if ($e->status === 'resigned' && $e->user_id) {
                User::whereKey($e->user_id)->where('is_active', true)->update(['is_active' => false]);
            }
        });
    }

    public function department() { return $this->belongsTo(Department::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function assets() { return $this->hasMany(Asset::class); }
    public function licenseSeats() { return $this->hasMany(LicenseSeat::class)->whereNull('revoked_at'); }

    /** Riwayat BAST barang pendukung (accessories, consumable, komponen) yang pernah diserahkan / dikembalikan, terbaru dulu. */
    public function accessoryHandovers() { return $this->hasMany(AccessoryHandover::class)->orderByDesc('handed_at')->orderByDesc('id'); }

    /** Pilihan karyawan aktif untuk form: "NAMA - 32601234"; NIK ikut bisa dicari. Tanpa NIK hanya nama. */
    public static function activeOptionsWithNik(): array
    {
        return static::where('status', 'active')->orderBy('name')->get(['id', 'name', 'nik'])
            ->mapWithKeys(fn ($e) => [$e->id => $e->optionLabel()])->all();
    }

    /** Label pilihan karyawan: "NAMA - NIK" (dicari lewat nama maupun NIK). */
    public function optionLabel(): string { return $this->name . ($this->nik ? ' - ' . $this->nik : ''); }

    /** Semua karyawan (atau yang aktif saja) sebagai [id => "NAMA - NIK"]. */
    public static function optionsWithNik(bool $activeOnly = false): array
    {
        return static::when($activeOnly, fn ($q) => $q->where('status', 'active'))->orderBy('name')->get(['id', 'name', 'nik'])
            ->mapWithKeys(fn ($e) => [$e->id => $e->optionLabel()])->all();
    }

    public function isActive(): bool { return $this->status === 'active'; }

    /** Accessories yang sedang dipegang (out - return). */
    public function heldAccessories()
    {
        return StockMovement::query()
            ->where('stockable_type', Accessory::class)
            ->where('employee_id', $this->id)
            ->whereIn('type', ['out', 'return'])
            ->get()
            ->groupBy('stockable_id')
            ->map(function ($rows, $id) {
                $qty = $rows->sum(fn ($r) => $r->type === 'out' ? $r->qty : -$r->qty);
                return ['accessory' => Accessory::withTrashed()->find($id), 'qty' => (int) $qty];
            })
            ->filter(fn ($r) => $r['qty'] > 0)
            ->values();
    }

    /**
     * Karyawan resign yang MASIH memegang barang (aset, accessories bersih > 0, seat lisensi aktif), dihitung dengan beberapa query
     * sekaligus. Hasilnya sama dengan menyaring tiap karyawan lewat holdsItems(), yang di Dashboard berarti ratusan query.
     */
    public static function resignedHolding(): \Illuminate\Support\Collection
    {
        $resigned = static::where('status', 'resigned')->get();
        if ($resigned->isEmpty()) return $resigned;
        $ids = $resigned->pluck('id');

        $withAssets = Asset::whereIn('employee_id', $ids)->distinct()->pluck('employee_id')->flip();
        $withSeats = LicenseSeat::whereIn('employee_id', $ids)->whereNull('revoked_at')->distinct()->pluck('employee_id')->flip();
        $withAccessories = StockMovement::where('stockable_type', Accessory::class)->whereIn('employee_id', $ids)->whereIn('type', ['out', 'return'])
            ->get(['employee_id', 'stockable_id', 'type', 'qty'])->groupBy('employee_id')
            ->filter(fn ($rows) => $rows->groupBy('stockable_id')->contains(fn ($r) => $r->sum(fn ($m) => $m->type === 'out' ? $m->qty : -$m->qty) > 0))
            ->keys()->flip();

        return $resigned->filter(fn ($e) => isset($withAssets[$e->id]) || isset($withSeats[$e->id]) || isset($withAccessories[$e->id]))->values();
    }

    public function holdsItems(): bool
    {
        return $this->assets()->exists() || $this->heldAccessories()->isNotEmpty() || $this->licenseSeats()->exists();
    }
}
