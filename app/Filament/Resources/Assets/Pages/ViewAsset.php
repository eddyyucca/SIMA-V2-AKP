<?php

namespace App\Filament\Resources\Assets\Pages;

use App\Filament\Forms\SignaturePad;
use App\Filament\Resources\Assets\AssetResource;
use App\Filament\Resources\Components\ComponentResource;
use App\Filament\Support\Ui;
use App\Models\AccessoryHandover;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetBastFile;
use App\Models\Component;
use App\Models\Disposal;
use App\Models\Employee;
use App\Models\Location;
use App\Services\AccessoryHandoverService;
use App\Services\AssetService;
use App\Services\ComponentService;
use App\Services\NotificationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ViewAsset extends ViewRecord
{
    protected static string $resource = AssetResource::class;
    protected string $view = 'filament.asset-detail';
    private const DOC_PREFIX = 'h';

    private function can(): bool { return auth()->user()->can('manage inventory'); }

    /** @param bool $signatures false untuk pengembalian: hanya dicatat di riwayat, tanpa BAST / tanda tangan */
    private function handoverFields(bool $withEmployee, string $label = 'Penerima', bool $employeeOptional = false, bool $signatures = true): array
    {
        return array_values(array_filter([
            $withEmployee ? Select::make('employee_id')->label($employeeOptional ? 'Karyawan penerima (opsional)' : 'Karyawan penerima')->searchable()->required(! $employeeOptional)->live()
                ->helperText($employeeOptional ? 'Kosongkan bila aset hanya ditempatkan di sebuah lokasi; lokasi tujuan wajib diisi.' : null)
                ->options(fn () => Employee::activeOptionsWithNik()) : null,
            Select::make('condition')->label('Kondisi saat ini')->options(Asset::CONDITIONS)->default('good')->required(),
            \App\Filament\Support\QuickAdd::location(Select::make('location_id')->label($employeeOptional ? 'Lokasi tujuan' : 'Lokasi')->searchable()->options(fn () => Location::pluck('name', 'id'))
                ->required($employeeOptional ? fn (Get $get) => blank($get('employee_id')) : false)),
            Textarea::make('notes')->label('Catatan'),
            $withEmployee ? Toggle::make('borrowed')->label('Peminjaman sementara (status Dipinjam)')->visible(fn (Get $get) => ! $employeeOptional || filled($get('employee_id'))) : null,
            // tanda tangan hanya relevan bila ada penerima: penempatan ke lokasi tidak memakai BAST
            $signatures ? SignaturePad::row([
                SignaturePad::make('signature_it')->label('Tanda tangan Staff IT'),
                SignaturePad::make('signature_receiver')->label("Tanda tangan {$label}"),
            ])->visible(fn (Get $get) => ! $employeeOptional || filled($get('employee_id'))) : null,
        ]));
    }

    private function hasBastDocs(): bool
    {
        return $this->record->assignments()->withDocument()->exists() || $this->record->bastFiles()->exists() || $this->record->handoverDocs()->exists();
    }

    /**
     * Pilihan dokumen untuk unggahan TTD, digabung dari dua modul: BAST aset (kunci = id) dan dokumen komponen / barang pendukung (kunci = "h" + id).
     * @return array<string, array<int|string, string>>
     */
    private function signableDocs(): array
    {
        $mark = fn (int $n) => $n > 0 ? ' · sudah TTD' : ' · belum TTD';
        $docs = $this->record->handoverDocs()->withCount('files')->get();
        $label = fn ($h) => [self::DOC_PREFIX . $h->id => $h->bast_number . ' — ' . AccessoryHandover::TYPES[$h->type] . ' ' . $h->handed_at->format('d/m/Y') . $mark($h->files_count)];
        return array_filter([
            'BAST aset (serah terima / mutasi)' => $this->documentAssignments()->withCount('bastFiles')->get()
                ->mapWithKeys(fn ($x) => [$x->id => $x->bast_number . ' — ' . AssetAssignment::TYPES[$x->type] . ' ' . $x->assigned_at->format('d/m/Y') . $mark($x->bast_files_count)])->all(),
            'Pemasangan komponen' => $docs->where('type', 'install')->mapWithKeys($label)->all(),
            'Barang pendukung' => $docs->where('type', '!=', 'install')->mapWithKeys($label)->all(),
        ]);
    }

    private function documentAssignments()
    {
        return $this->record->assignments()->withDocument()->reorder()->orderByDesc('assigned_at')->orderByDesc('id');
    }

    /** Dokumen terbaru (BAST atau komponen) yang belum bertanda tangan; bila semua sudah, BAST terakhir. */
    private function defaultSignableDoc(): int|string|null
    {
        $a = $this->documentAssignments()->doesntHave('bastFiles')->first();
        $h = $this->record->handoverDocs()->doesntHave('files')->first();
        if ($h && (! $a || $h->handed_at->gte($a->assigned_at))) return self::DOC_PREFIX . $h->id;
        return $a?->id ?? $this->documentAssignments()->value('id');
    }

    /** File di arsip BAST aset ini dan aset yang satu dokumen dengannya (laptop <-> RAM / HDD / SSD). */
    private function linkableFiles()
    {
        $ids = $this->record->handoverDocs()->with('items')->get()->flatMap(fn ($h) => $h->items->where('stockable_type', Asset::class)->pluck('stockable_id')->push($h->asset_id));
        return AssetBastFile::query()->whereIn('asset_id', $ids->push($this->record->id)->filter()->unique()->values());
    }

    private function findHandover(string $key): AccessoryHandover
    {
        return $this->record->handoverDocs()->findOrFail((int) substr($key, strlen(self::DOC_PREFIX)));
    }

    /** Jalankan perubahan RAM / HDD / SSD; sukses -> nomor dokumen + tombol cetak, gagal -> alasan dan aksi dibatalkan. */
    private function partRun(Action $action, callable $fn, string $title): void
    {
        try {
            $h = $fn();
        } catch (\InvalidArgumentException $e) {
            \Filament\Notifications\Notification::make()->title('Gagal memasang / melepas komponen')->body($e->getMessage())->danger()->send();
            $action->halt();
            return;
        }
        \Filament\Notifications\Notification::make()->success()->title($title . ' — ' . $h->bast_number)->body('Cetak bukti pemasangan, tanda tangani, lalu unggah scan-nya.')
            ->actions([Action::make('print')->label('Cetak Bukti')->url(route('accessory-bast.view', $h), shouldOpenInNewTab: true)->button()])->send();
        $this->record->refresh();
    }

    /** Tambah / lepas accessories kelengkapan; sukses -> nomor dokumen + tombol cetak, gagal -> alasan dan aksi dibatalkan. */
    private function accessoryRun(Action $action, callable $fn, string $title): void
    {
        try {
            $h = $fn();
        } catch (\InvalidArgumentException $e) {
            \Filament\Notifications\Notification::make()->title('Gagal memproses accessories')->body($e->getMessage())->danger()->send();
            $action->halt();
            return;
        }
        \Filament\Notifications\Notification::make()->success()->title($title . ' — ' . $h->bast_number)
            ->body($this->record->employee_id ? 'Kelengkapan pada BAST pemegang sudah diperbarui.' : 'Kelengkapan akan tercantum pada BAST saat aset diserahkan.')
            ->actions([Action::make('print')->label('Cetak Bukti')->url(route('accessory-bast.view', $h), shouldOpenInNewTab: true)->button()])->send();
        $this->record->refresh();
    }

    protected function getHeaderActions(): array
    {
        /** @var Asset $r */
        return [
            ActionGroup::make(\App\Filament\Support\AgentActions::make(fn () => $this->record))->label('Agent')->icon(Heroicon::OutlinedComputerDesktop)->button()->color('gray')
                ->visible(fn () => $this->can()),
            Action::make('checkout')->label('Checkout')->icon(Heroicon::OutlinedArrowUpTray)->color('primary')
                ->visible(fn () => $this->can() && $this->record->status === 'available')
                ->schema(fn () => $this->record->partKind()
                    ? [
                        Select::make('target')->label('Tujuan')->native(false)->required()->live()->default('asset')
                            ->options(['asset' => 'Perangkat (Laptop / PC) — dipasang langsung', 'employee' => 'Karyawan / Lokasi'])
                            ->helperText('Perangkat: komponen terpasang di laptop / PC, spesifikasinya diperbarui, dan dokumen serah terima dibuat.'),
                        \Filament\Schemas\Components\Group::make([
                            Select::make('parent_id')->label('Perangkat tujuan')->searchable()->native(false)->required(fn (Get $get) => $get('target') === 'asset')
                                ->options(fn () => \App\Filament\Support\ComponentInstallAction::assetOptions()),
                            Select::make('reason')->label('Alasan')->options(\App\Models\AccessoryHandover::INSTALL_REASONS)->native(false)->default('Upgrade'),
                            Select::make('pic_id')->label('Peminta (opsional)')->searchable()->native(false)->options(fn () => Employee::optionsWithNik(true)),
                            Textarea::make('part_notes')->label('Catatan (opsional)')->rows(2),
                        ])->visible(fn (Get $get) => $get('target') === 'asset'),
                        \Filament\Schemas\Components\Group::make($this->handoverFields(true, 'Penerima', true))->visible(fn (Get $get) => $get('target') === 'employee'),
                    ]
                    : $this->handoverFields(true, 'Penerima', true))
                ->fillForm(fn () => ['condition' => $this->record->condition, 'location_id' => $this->record->location_id] + ($this->record->partKind() ? ['target' => 'asset', 'reason' => 'Upgrade'] : []))
                ->action(function (array $data, Action $action) {
                    if ($this->record->partKind() && ($data['target'] ?? 'asset') === 'asset') {
                        $this->partRun($action, fn () => app(\App\Services\AssetPartService::class)->install(
                            \App\Models\Asset::findOrFail($data['parent_id']), $this->record, $data['part_notes'] ?? null, $data['reason'] ?? 'Upgrade', ! empty($data['pic_id']) ? (int) $data['pic_id'] : null,
                        ), 'Komponen diserahkan & terpasang, spesifikasi diperbarui');
                        return;
                    }
                    $to = filled($data['employee_id'] ?? null) ? Employee::findOrFail($data['employee_id']) : null;
                    Ui::run(fn () => app(AssetService::class)->checkout($this->record, $to, $data), $to ? 'Serah terima dicatat, BAST dibuat' : 'Aset ditempatkan di lokasi', $action);
                    $this->record->refresh();
                }),
            ActionGroup::make([
                Action::make('bast_file')->label('File')->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn () => $this->hasBastDocs())
                    ->modalHeading(fn () => 'Arsip BAST — ' . $this->record->asset_tag)
                    ->modalContent(fn () => view('filament.asset-bast-files', ['asset' => $this->record->fresh()]))
                    ->modalWidth('4xl')->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Action::make('bast_upload')->label('Upload')->icon(Heroicon::OutlinedArrowUpOnSquare)
                    ->visible(fn () => $this->can())
                    ->modalHeading('Upload dokumen bertanda tangan')
                    ->modalDescription('Setiap unggahan disimpan permanen dan tidak menimpa file sebelumnya. Pilih dokumen yang sesuai agar status TTD-nya ikut berubah.')
                    ->modalSubmitActionLabel('Simpan')
                    ->fillForm(fn (array $arguments) => ['assignment_id' => $arguments['doc'] ?? $this->defaultSignableDoc()])
                    ->schema([
                        Select::make('assignment_id')->label('Untuk dokumen')->native(false)->placeholder('Tidak terkait dokumen tertentu')
                            ->options(fn () => $this->signableDocs())
                            ->helperText('BAST serah terima / mutasi, pemasangan komponen (BPA / BLA), dan barang pendukung aset ini.'),
                        TextInput::make('note')->label('Keterangan (opsional)')->maxLength(250)->placeholder('mis. Mutasi dari Andi ke Budi'),
                        FileUpload::make('files')->label('File PDF bertanda tangan')->required()->multiple()->maxFiles(10)->disk('local')->directory('bast-signed')->visibility('private')
                            ->acceptedFileTypes(['application/pdf'])->maxSize(10240)->helperText('Format PDF, maksimal 10 MB per file, boleh beberapa file sekaligus.'),
                    ])
                    ->action(function (array $data, Action $action) {
                        Ui::run(function () use ($data) {
                            $key = (string) ($data['assignment_id'] ?? '');
                            if (str_starts_with($key, self::DOC_PREFIX)) {
                                $h = $this->findHandover($key);
                                foreach ((array) $data['files'] as $path) {
                                    app(AccessoryHandoverService::class)->attachSignedFromAsset($this->record, $h, (string) $path, null, $data['note'] ?? null);
                                }
                                return;
                            }
                            $a = $key !== '' ? AssetAssignment::findOrFail($key) : null;
                            foreach ((array) $data['files'] as $path) {
                                app(AssetService::class)->attachSignedBast($this->record, $a, (string) $path, $data['note'] ?? null);
                            }
                        }, 'Dokumen diunggah dan diarsipkan', $action);
                        $this->record->refresh();
                    }),
                Action::make('bast_link')->label('Tautkan file')->icon(Heroicon::OutlinedLink)
                    ->visible(fn () => $this->can() && $this->linkableFiles()->exists() && $this->record->handoverDocs()->exists())
                    ->modalHeading('Tautkan file ke dokumen komponen / barang pendukung')
                    ->modalDescription('Untuk scan yang sudah terlanjur diunggah sebagai BAST aset. File dipindahkan ke dokumen yang dipilih, tidak perlu unggah ulang.')
                    ->modalSubmitActionLabel('Tautkan')
                    ->schema([
                        Select::make('file_id')->label('File yang sudah diunggah')->required()->native(false)
                            ->options(fn () => $this->linkableFiles()->with(['asset', 'assignment'])->latest('id')->get()->mapWithKeys(fn ($f) => [$f->id => 'Diunggah ' . $f->created_at->format('d/m/Y H:i')
                                . ' · ' . $f->asset?->asset_tag . ' · ' . ($f->assignment?->bast_number ?? 'tanpa dokumen') . ($f->note ? ' · ' . $f->note : '')])->all()),
                        Select::make('doc')->label('Untuk dokumen')->required()->native(false)
                            ->options(fn () => array_diff_key($this->signableDocs(), ['BAST aset (serah terima / mutasi)' => 1])),
                    ])
                    ->fillForm(fn () => ['doc' => ($h = $this->record->handoverDocs()->doesntHave('files')->first()) ? self::DOC_PREFIX . $h->id : null])
                    ->action(function (array $data, Action $action) {
                        Ui::run(fn () => app(AccessoryHandoverService::class)->adoptBastFile($this->linkableFiles()->findOrFail($data['file_id']), $this->findHandover((string) $data['doc'])),
                            'File ditautkan, status TTD diperbarui', $action);
                        $this->record->refresh();
                    }),
                Action::make('bast_print')->label('Cetak')->icon(Heroicon::OutlinedPrinter)
                    ->visible(fn () => $this->can())
                    ->modalHeading('Cetak formulir BAST')
                    ->modalDescription('Formulir berisi data aset ini dan nomor dokumen otomatis, siap dicetak dan ditandatangani. Nomor yang sama dipakai saat serah terima dicatat. Tidak mengubah status atau pemegang aset.')
                    ->modalSubmitActionLabel('Buat PDF')
                    ->fillForm(fn () => ['type' => $this->record->employee_id ? 'transfer' : 'checkout'])
                    ->schema([
                        Select::make('type')->label('Jenis BAST')->required()->native(false)->options(array_intersect_key(AssetAssignment::TYPES, array_flip(AssetAssignment::DOCUMENT_TYPES))),
                        Select::make('employee_id')->label('Karyawan penerima (opsional, kosongkan untuk diisi tulisan tangan)')->searchable()
                            ->options(fn () => Employee::activeOptionsWithNik()),
                    ])
                    ->action(function (array $data, Action $action) {
                        try {
                            $pdf = app(AssetService::class)->bastFormPdf($this->record, $data['type'], ! empty($data['employee_id']) ? Employee::find($data['employee_id']) : null);
                        } catch (\InvalidArgumentException $e) {
                            \Filament\Notifications\Notification::make()->title('Gagal membuat BAST aset')->body($e->getMessage())->danger()->send();
                            return null;
                        }
                        return response()->streamDownload(fn () => print($pdf), 'Formulir-BAST-' . str_replace('/', '-', $this->record->asset_tag) . '.pdf', ['Content-Type' => 'application/pdf']);
                    }),
            ])->label('BAST')->icon(Heroicon::OutlinedDocumentText)->button()->color('gray')->visible(fn () => $this->can() || $this->hasBastDocs()),
            Action::make('contract_upload')->label('Upload Kontrak Sewa')->icon(Heroicon::OutlinedDocumentArrowUp)
                ->visible(fn () => $this->can() && $this->record->ownership === 'rental')
                ->modalHeading('Upload PDF kontrak sewa')
                ->modalDescription('Ketik jenis kontrak (mis. Kontrak Utama, Addendum, SLA); jumlahnya tidak dibatasi. Untuk pembaruan tahunan, pilih "Pembaruan tahunan" dan isi periode barunya. Berkas lama tetap tersimpan.')
                ->modalSubmitActionLabel('Simpan')
                ->fillForm(function () {
                    $last = $this->record->load('rentalContracts')->currentContracts()->first()?->first();
                    return ['label' => $last?->label ?? 'Kontrak Utama', 'kind' => $last ? 'renewal' : 'initial', 'contract_no' => $last?->contract_no ?? $this->record->rental_contract_no,
                        'start_date' => $last ? $last->end_date->copy()->addDay()->toDateString() : $this->record->rental_start?->toDateString(),
                        'end_date' => $last ? $last->end_date->copy()->addYear()->toDateString() : $this->record->rental_end?->toDateString(),
                        'update_rental_end' => ! $last];
                })
                ->schema([
                    TextInput::make('label')->label('Jenis kontrak')->required()->maxLength(60)->datalist(fn () => collect(\App\Models\RentalContract::LABEL_SUGGESTIONS)
                        ->merge($this->record->rentalContracts->pluck('label'))->unique()->values()->all())
                        ->helperText('Ketik sendiri atau pilih saran. Nama yang sama = riwayat/pembaruan dari kontrak yang sama.'),
                    Select::make('kind')->label('Jenis')->options(\App\Models\RentalContract::KINDS)->required()->native(false),
                    TextInput::make('contract_no')->label('No. kontrak')->maxLength(255),
                    \Filament\Forms\Components\DatePicker::make('start_date')->label('Periode mulai')->required(),
                    \Filament\Forms\Components\DatePicker::make('end_date')->label('Periode berakhir')->required()->afterOrEqual('start_date'),
                    TextInput::make('note')->label('Keterangan (opsional)')->maxLength(250),
                    Toggle::make('update_rental_end')->label('Perbarui tanggal akhir sewa aset mengikuti periode ini')->helperText('Aktifkan untuk kontrak utama saja.'),
                    FileUpload::make('file')->label('File PDF kontrak')->required()->storeFileNamesIn('file_name')->disk('local')->directory('rental-contracts')->visibility('private')
                        ->acceptedFileTypes(['application/pdf'])->maxSize(10240)->helperText('Format PDF, maksimal 10 MB.'),
                ])
                ->action(function (array $data, Action $action) {
                    Ui::run(fn () => app(AssetService::class)->addRentalContract($this->record, [
                        'label' => $data['label'], 'update_rental_end' => (bool) ($data['update_rental_end'] ?? false), 'kind' => $data['kind'], 'contract_no' => $data['contract_no'] ?? null,
                        'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'note' => $data['note'] ?? null,
                        'original_name' => is_array($data['file_name'] ?? null) ? (string) reset($data['file_name']) : ($data['file_name'] ?? null),
                        'path' => is_array($data['file']) ? (string) reset($data['file']) : (string) $data['file'],
                    ]), 'Kontrak sewa diunggah dan diarsipkan', $action);
                    $this->record->refresh();
                }),
            Action::make('transfer')->label('Mutasi')->icon(Heroicon::OutlinedArrowsRightLeft)
                ->visible(fn () => $this->can() && in_array($this->record->status, ['deployed', 'borrowed']) && $this->record->employee_id)
                ->schema(fn () => $this->handoverFields(true))
                ->fillForm(fn () => ['condition' => $this->record->condition, 'location_id' => $this->record->location_id])
                ->action(function (array $data, Action $action) {
                    Ui::run(fn () => app(AssetService::class)->transfer($this->record, Employee::findOrFail($data['employee_id']), $data), 'Mutasi dicatat, BAST baru dibuat', $action);
                    $this->record->refresh();
                }),
            Action::make('checkin')->label('Checkin')->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn () => $this->can() && ($this->record->employee_id || $this->record->isPlacedAtLocation()))
                ->modalDescription('Pengembalian hanya dicatat di riwayat pemegang, tanpa dokumen BAST.')
                ->schema(fn () => $this->handoverFields(false, 'Pengembali', false, false))
                ->fillForm(fn () => ['condition' => $this->record->condition, 'location_id' => $this->record->employee_id ? $this->record->location_id : Location::stockId()])
                ->action(function (array $data, Action $action) {
                    Ui::run(fn () => app(AssetService::class)->checkin($this->record, $data), 'Pengembalian dicatat di riwayat', $action);
                    $this->record->refresh();
                }),
            ActionGroup::make([
                Action::make('install_part')->label('Pasang / Ganti RAM, HDD, SSD')->icon(Heroicon::OutlinedCpuChip)
                    ->visible(fn () => $this->can() && \App\Models\Asset::isComputerCategory($this->record->category_id) && ! in_array($this->record->status, [...\App\Models\Asset::INACTIVE, 'lost'], true))
                    ->modalDescription('Pilih RAM / HDD / SSD (aset) yang Tersedia, dan yang dilepas bila diganti. Spesifikasi RAM / HDD laptop diperbarui otomatis dan dokumen bukti pemasangan dibuat.')
                    ->schema(fn () => \App\Filament\Support\PartOptions::installFields($this->record))
                    ->action(function (array $data, Action $action) {
                        $this->partRun($action, fn () => app(\App\Services\AssetPartService::class)->change(
                            $this->record, (array) ($data['install_ids'] ?? []),
                            collect((array) ($data['remove_ids'] ?? []))->map(fn ($id) => ['id' => $id, 'condition' => $data['condition'] ?? 'good'])->all(),
                            $data['reason'] ?? 'Upgrade', $data['notes'] ?? null, ! empty($data['pic_id']) ? (int) $data['pic_id'] : null,
                        ), 'Komponen tercatat, spesifikasi diperbarui');
                    }),
                Action::make('detach_from')->label('Lepas dari Laptop / PC')->icon(Heroicon::OutlinedMinusCircle)
                    ->visible(fn () => $this->can() && $this->record->parent_asset_id)
                    ->modalDescription('Komponen yang baik kembali ke stok (Tersedia). Yang rusak ditandai Rusak Berat dan bisa diajukan scrap.')
                    ->schema([
                        Select::make('condition')->label('Kondisi')->native(false)->default('good')->required()
                            ->options(['good' => 'Baik — kembali ke stok tersedia', 'broken' => 'Rusak — tandai Rusak Berat']),
                        Select::make('reason')->label('Alasan')->options(\App\Models\AccessoryHandover::INSTALL_REASONS)->required()->native(false)->default('Perbaikan'),
                        Textarea::make('notes')->label('Catatan (opsional)')->rows(2),
                    ])
                    ->action(function (array $data, Action $action) {
                        $this->partRun($action, fn () => app(\App\Services\AssetPartService::class)->uninstall($this->record, $data['condition'] ?? 'good', $data['notes'] ?? null, $data['reason'] ?? 'Perbaikan'), 'Komponen dilepas, spesifikasi diperbarui');
                    }),
            ])->label('RAM / HDD / SSD')->icon(Heroicon::OutlinedCpuChip)->button()->color('gray')
                ->visible(fn () => $this->can() && (\App\Models\Asset::isComputerCategory($this->record->category_id) || $this->record->partKind())),
            ActionGroup::make([
                Action::make('install')->label('Pasang Komponen')->icon(Heroicon::OutlinedCpuChip)
                    ->modalDescription('Untuk upgrade / perbaikan. Membuat dokumen bukti pemasangan; aset yang belum ada pemegangnya juga bisa dipasangi.')
                    ->schema(fn () => \App\Filament\Support\ComponentInstallAction::fields(true, false, $this->record->id))
                    ->action(function (array $data, Action $action) {
                        \App\Filament\Support\ComponentInstallAction::run($action, $this->record, $data);
                        $this->record->refresh();
                    }),
                Action::make('uninstall')->label('Lepas Komponen')->icon(Heroicon::OutlinedMinusCircle)
                    ->visible(fn () => $this->record->installedComponents()->isNotEmpty())
                    ->modalDescription('Komponen yang dilepas dicatat di dokumen. Yang baik kembali ke stok, yang rusak dihapus dari stok.')
                    ->schema([
                        Select::make('component_id')->label('Komponen')->required()->native(false)
                            ->options(fn () => $this->record->installedComponents()->mapWithKeys(fn ($r) => [$r['component']->id => "{$r['component']->name} (terpasang " . (int) $r['qty'] . ')'])->all()),
                        TextInput::make('qty')->label('Jumlah')->numeric()->maxValue(1000000)->integer()->minValue(1)->default(1)->required(),
                        Select::make('reason')->label('Alasan')->options(\App\Models\AccessoryHandover::INSTALL_REASONS)->required()->native(false),
                        Select::make('condition')->label('Kondisi komponen')->native(false)->default('good')
                            ->options(['good' => 'Baik — kembali ke stok tersedia', 'broken' => 'Rusak — dihapus dari stok (tidak kembali)']),
                        Textarea::make('note')->label('Catatan (mis. rusak)')->rows(2),
                    ])
                    ->action(function (array $data, Action $action) {
                        \App\Filament\Support\ComponentInstallAction::run($action, $this->record, [
                            'old_id' => $data['component_id'], 'old_qty' => $data['qty'], 'old_condition' => $data['condition'] ?? 'good', 'old_note' => $data['note'] ?? null, 'reason' => $data['reason'],
                        ], 'Komponen dilepas');
                        $this->record->refresh();
                    }),
                Action::make('add_accessories')->label('Tambah Accessories')->icon(Heroicon::OutlinedPuzzlePiece)
                    ->visible(fn () => ! in_array($this->record->status, [...Asset::INACTIVE, 'lost'], true))
                    ->modalHeading('Tambah accessories ke aset')
                    ->modalDescription('Accessories (mis. charger, tas, mouse) dicatat sebagai kelengkapan aset ini: stok berkurang, dokumen bukti dibuat, dan kelengkapan pada BAST pemegang ikut diperbarui.')
                    ->schema([
                        \Filament\Forms\Components\Repeater::make('lines')->label('Accessories')->required()->minItems(1)->defaultItems(1)
                            ->addAction(fn (\Filament\Actions\Action $action) => $action->label('Tambah Barang')->icon(\Filament\Support\Icons\Heroicon::OutlinedPlus)->button()->color('primary')->size('sm'))->reorderable(false)->columns(4)
                            ->schema([
                                Select::make('accessory_id')->label('Barang')->required()->searchable()->native(false)->columnSpan(3)
                                    ->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                    ->options(fn () => \App\Models\Accessory::orderBy('name')->get()
                                        ->mapWithKeys(fn ($i) => [$i->id => trim($i->name . ($i->brand_model ? ' · ' . $i->brand_model : '')) . ' (stok ' . $i->qty_available . ')'])->all()),
                                TextInput::make('qty')->label('Jumlah')->numeric()->integer()->minValue(1)->maxValue(1000000)->default(1)->required(),
                            ]),
                        Textarea::make('notes')->label('Catatan (opsional)')->rows(2),
                    ])
                    ->action(function (array $data, Action $action) {
                        $this->accessoryRun($action, fn () => app(\App\Services\AccessoryHandoverService::class)->checkout(
                            $this->record->employee, collect($data['lines'] ?? [])->map(fn ($l) => ['item' => 'accessory:' . $l['accessory_id'], 'qty' => $l['qty']])->all(),
                            null, $data['notes'] ?? null, ['type' => 'asset', 'asset_id' => $this->record->id]), 'Accessories ditambahkan sebagai kelengkapan');
                    }),
                Action::make('remove_accessories')->label('Lepas Accessories')->icon(Heroicon::OutlinedMinusCircle)
                    ->visible(fn () => $this->record->attachedAccessories()->isNotEmpty())
                    ->modalHeading('Lepas accessories dari aset')
                    ->modalDescription('Accessories kembali ke stok IT dan hilang dari kelengkapan BAST pemegang.')
                    ->schema([
                        Select::make('accessory_id')->label('Accessories')->required()->native(false)
                            ->options(fn () => $this->record->attachedAccessories()->mapWithKeys(fn ($r) => [$r['accessory']->id => $r['accessory']->name . ' (terpasang ' . $r['qty'] . ')'])->all()),
                        TextInput::make('qty')->label('Jumlah')->numeric()->integer()->minValue(1)->maxValue(1000000)->default(1)->required(),
                        Select::make('condition')->label('Kondisi saat kembali')->options(Asset::CONDITIONS)->default('good')->required()->native(false),
                        Textarea::make('notes')->label('Catatan (opsional)')->rows(2),
                    ])
                    ->action(function (array $data, Action $action) {
                        $this->accessoryRun($action, fn () => app(\App\Services\AccessoryHandoverService::class)->receiveBack(
                            $this->record->employee, [['item' => 'accessory:' . $data['accessory_id'], 'qty' => $data['qty'], 'condition' => $data['condition']]],
                            $data['notes'] ?? null, ['type' => 'asset', 'asset_id' => $this->record->id]), 'Accessories dilepas dan kembali ke stok');
                    }),
                Action::make('damage')->label('Catat Kerusakan')->icon(Heroicon::OutlinedExclamationTriangle)->color('warning')
                    ->schema([Textarea::make('issue')->label('Kerusakan')->required()])
                    ->action(function (array $data, Action $action) {
                        Ui::run(fn () => app(AssetService::class)->reportDamage($this->record, $this->record->employee, $data['issue']), 'Perbaikan dicatat, status: Dalam Perbaikan', $action);
                        $this->record->refresh();
                    }),
                Action::make('lost')->label('Tandai Hilang')->icon(Heroicon::OutlinedQuestionMarkCircle)->color('danger')->requiresConfirmation()
                    ->visible(fn () => ! in_array($this->record->status, ['lost', 'disposed', 'returned']))
                    ->action(function () { $this->record->update(['status' => 'lost']); $this->record->refresh(); }),
                Action::make('found')->label('Tandai Ditemukan')->icon(Heroicon::OutlinedCheckCircle)->color('success')->requiresConfirmation()
                    ->modalDescription(fn () => $this->record->employee_id
                        ? 'Aset kembali berstatus Dipakai oleh ' . $this->record->employee?->name . ', dan penyusutan berjalan lagi.'
                        : ($this->record->hasOpenPlacement()
                            ? 'Aset kembali berstatus Dipakai di lokasi semula, dan penyusutan berjalan lagi.'
                            : 'Aset kembali berstatus Tersedia, dan penyusutan berjalan lagi.'))
                    ->visible(fn () => $this->record->status === 'lost')
                    ->action(function () {
                        $this->record->update(['status' => $this->record->employee_id || $this->record->hasOpenPlacement() ? 'deployed' : 'available']);
                        $this->record->refresh();
                        \Filament\Notifications\Notification::make()->title('Aset ditandai ditemukan')->success()->send();
                    }),
                Action::make('dispose')->label('Ajukan Scrap')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn () => $this->record->ownership === 'owned' && $this->record->status !== 'disposed' && ! $this->record->disposals()->where('status', 'pending')->exists())
                    ->schema([
                        Textarea::make('reason')->label('Alasan')->required(),
                        \App\Filament\Resources\Disposals\DisposalResource::documentField(),
                    ])
                    ->action(function (array $data, Action $action) {
                        Ui::run(fn () => app(\App\Services\DisposalService::class)->request($this->record->id, $data['reason'], $data['document'] ?? null, $data['document_name'] ?? null), 'Pengajuan scrap dikirim', $action);
                    }),
                Action::make('return_vendor')->label('Kembalikan ke Vendor')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                    ->visible(fn () => $this->record->ownership === 'rental' && $this->record->status !== 'returned')
                    ->schema([
                        \Filament\Forms\Components\DatePicker::make('returned_at')->label('Tanggal dikembalikan')->default(now())->required(),
                        Select::make('condition')->label('Kondisi saat dikembalikan')->options(Asset::CONDITIONS)->default('good')->required(),
                        Toggle::make('data_wiped')->label('Data pada perangkat sudah di-wipe (wajib)')->accepted()->validationMessages(['accepted' => 'Wipe data wajib sebelum dikembalikan.']),
                        Textarea::make('notes')->label('Catatan / no. berita acara pengembalian'),
                    ])
                    ->action(function (array $data, Action $action) {
                        Ui::run(fn () => app(AssetService::class)->returnToVendor($this->record, $data), 'Aset dikembalikan ke vendor', $action);
                        $this->record->refresh();
                    }),
                Action::make('extend_rental')->label('Perpanjang Sewa')->icon(Heroicon::OutlinedCalendarDays)
                    ->visible(fn () => $this->record->ownership === 'rental' && $this->record->status !== 'returned')
                    ->fillForm(fn () => ['rental_end' => $this->record->rental_end?->copy()->addYear()->toDateString(), 'monthly' => $this->record->rental_monthly_cost])
                    ->schema([
                        \Filament\Forms\Components\DatePicker::make('rental_end')->label('Berakhir pada')->required(),
                        TextInput::make('monthly')->label('Biaya per bulan (kosongkan jika tetap)')->numeric()->minValue(0)->maxValue(100000000000)->prefix('Rp'),
                    ])
                    ->action(function (array $data, Action $action) {
                        Ui::run(fn () => app(AssetService::class)->extendRental($this->record, (string) $data['rental_end'], isset($data['monthly']) && $data['monthly'] !== '' ? (float) $data['monthly'] : null), 'Masa sewa diperpanjang', $action);
                        $this->record->refresh();
                    }),
                Action::make('label')->label('Cetak Label (Brother)')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn () => route('labels.print', ['kind' => 'asset', 'ids' => $this->record->id]), shouldOpenInNewTab: true),
            ])->label('Lainnya')->icon(Heroicon::OutlinedEllipsisVertical)->button()->color('gray')->visible(fn () => $this->can()),
            EditAction::make()->color('gray')->visible(fn () => $this->can()),
        ];
    }
}
