<?php

namespace App\Filament\Resources\Disposals;

use App\Filament\Resources\Disposals\Pages\ManageDisposals;
use App\Filament\Support\Ui;
use App\Models\Asset;
use App\Models\Disposal;
use App\Services\DisposalService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class DisposalResource extends Resource
{
    protected static ?string $model = Disposal::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;
    protected static string|UnitEnum|null $navigationGroup = 'Transaksi';
    protected static ?int $navigationSort = 3;
    protected static ?string $modelLabel = 'Scrap';
    protected static ?string $pluralModelLabel = 'Scrap';
    protected static ?string $navigationLabel = 'Scrap';

    /** Field unggah file pengajuan scrap (opsional): PDF / JPG / PNG, disimpan privat. */
    public static function documentField(): FileUpload
    {
        return FileUpload::make('document')->label('File pengajuan scrap (opsional)')->disk('local')->directory('disposal')->visibility('private')
            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240)->storeFileNamesIn('document_name')
            ->helperText('Unggah dokumen pengajuan scrap Anda sendiri (PDF / JPG / PNG, maks. 10 MB).');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('asset_id')->label('Aset')->required()->searchable()
                ->options(fn () => Asset::active()->where('ownership', 'owned')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->asset_tag} — {$a->brand} {$a->model}"])),
            Textarea::make('reason')->label('Alasan')->required(),
            self::documentField(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['asset.category', 'requester', 'approver']))->columns([
            TextColumn::make('asset.asset_tag')->label('Aset')->searchable()->weight('semibold'),
            TextColumn::make('asset.serial_number')->label('SN')->placeholder('-')->searchable()->copyable()->copyMessage('SN disalin'),
            TextColumn::make('merek_model')->label('Merek / Model')->placeholder('-')
                ->state(fn ($record) => trim(($record->asset?->brand ?? '') . ' ' . ($record->asset?->model ?? '')) ?: null)
                ->description(fn ($record) => $record->asset?->category?->name)
                ->searchable(query: fn ($query, string $search) => $query->whereHas('asset', fn ($q) => $q->where(fn ($w) => $w->where('brand', 'like', "%{$search}%")->orWhere('model', 'like', "%{$search}%")
                    ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"))))),
            TextColumn::make('reason')->label('Alasan')->lineClamp(2)->wrap()->tooltip(fn ($record) => mb_strlen((string) $record->reason) > 60 ? $record->reason : null)
                ->searchable()->extraCellAttributes(['style' => 'min-width:11rem;max-width:18rem']),
            IconColumn::make('has_file')->label('File')->state(fn ($record) => $record->ba_pdf_path ? 'yes' : null)
                ->icon(fn ($state) => $state ? Heroicon::OutlinedPaperClip : null)->color('primary')->tooltip(fn ($record) => $record->ba_pdf_path ? $record->documentDownloadName() : null)
                ->placeholder('-')->alignCenter(),
            TextColumn::make('method')->label('Metode')->placeholder('-')->formatStateUsing(fn ($state) => Disposal::METHODS[$state] ?? null)->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('sale_price')->label('Harga jual')->money('IDR', locale: 'id')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('gain_loss')->label('Laba/Rugi')->toggleable(isToggledHiddenByDefault: true)
                ->state(fn ($record) => self::gainLoss($record))
                ->money('IDR', locale: 'id')->placeholder('-')->color(fn ($state) => $state === null ? null : ($state >= 0 ? 'success' : 'danger')),
            TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => self::STATUS[$state] ?? $state)
                ->description(fn ($record) => $record->method ? (Disposal::METHODS[$record->method] ?? $record->method) : null)
                ->color(fn ($state) => ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$state] ?? 'gray'),
            TextColumn::make('requester.name')->label('Pengaju')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('approver.name')->label('Diproses oleh')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('created_at')->label('Diajukan')->date('d/m/Y')->sortable()->extraCellAttributes(['style' => 'white-space:nowrap'])
                ->description(fn ($record) => $record->requester?->name ? 'oleh ' . $record->requester->name : null),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('category')->label('Kategori')->options(fn () => \App\Models\Category::where('type', 'asset')->orderBy('name')->pluck('name', 'id'))
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('asset', fn ($q) => $q->where('category_id', $data['value'])) : $query),
            ])
            ->recordAction('detail')->recordUrl(null)   // klik baris: buka detail pengajuan
            ->recordActions([
                self::detailAction(),
                self::approveAction(),
                self::rejectAction(),
                ActionGroup::make([
                    Action::make('ba_view')->label('Lihat file')->icon(Heroicon::OutlinedEye)
                        ->visible(fn ($record) => (bool) $record->ba_pdf_path)
                        ->url(fn ($record) => route('disposal.ba.view', $record), shouldOpenInNewTab: true),
                    Action::make('ba')->label('Unduh file')->icon(Heroicon::OutlinedDocumentArrowDown)
                        ->visible(fn ($record) => (bool) $record->ba_pdf_path)
                        ->url(fn ($record) => route('disposal.ba', $record), shouldOpenInNewTab: true),
                    self::removeAction(),
                ])->icon(Heroicon::OutlinedEllipsisVertical)->iconButton()->label('Lainnya')->tooltip('Lainnya'),
            ]);
    }

    public const STATUS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    /** Setujui pengajuan scrap (tabel dan footer detail). */
    public static function approveAction(string $name = 'approve'): Action
    {
        return Action::make($name)->label('Setujui')->icon(Heroicon::OutlinedCheck)->color('success')
            ->visible(fn ($record) => $record->status === 'pending' && auth()->user()->can('approve disposal'))
            ->schema([
                Select::make('method')->label('Metode scrap')->options(Disposal::METHODS)->required()->live(),
                \Filament\Forms\Components\TextInput::make('sale_price')->label('Harga jual / hasil lelang')->numeric()->maxValue(100000000000)->prefix('Rp')->minValue(0)
                    ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => in_array($get('method'), ['sell', 'auction'], true))
                    ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => in_array($get('method'), ['sell', 'auction'], true))
                    ->helperText('Dipakai untuk menghitung laba/rugi pelepasan terhadap nilai buku.'),
            ])
            ->action(fn (array $data, Disposal $record, Action $action) => Ui::run(fn () => app(DisposalService::class)->approve($record, $data['method'], isset($data['sale_price']) && $data['sale_price'] !== '' ? (float) $data['sale_price'] : null), 'Pengajuan scrap disetujui, status aset menjadi Scrap', $action));
    }

    /** Tolak pengajuan scrap (tabel dan footer detail). */
    public static function rejectAction(string $name = 'reject'): Action
    {
        return Action::make($name)->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')->requiresConfirmation()
            ->visible(fn ($record) => $record->status === 'pending' && auth()->user()->can('approve disposal'))
            ->action(fn (Disposal $record, Action $action) => Ui::run(fn () => app(DisposalService::class)->reject($record), 'Pengajuan scrap ditolak', $action));
    }


    /** Laba (+) / rugi (−) pelepasan; hanya untuk pengajuan yang sudah disetujui. */
    public static function gainLoss(Disposal $record): ?float
    {
        return $record->status === 'approved' && $record->asset
            ? app(\App\Services\DepreciationService::class)->gainLoss($record->asset, (float) $record->sale_price) : null;
    }

    /** Detail pengajuan scrap (juga terbuka saat baris tabel diklik). */
    public static function detailAction(): Action
    {
        return Action::make('detail')->label('Detail')->icon(Heroicon::OutlinedInformationCircle)->color('gray')
            ->modalHeading(fn ($record) => 'Detail Scrap — ' . ($record->asset?->asset_tag ?? '#' . $record->id))
            ->modalContent(fn ($record) => view('filament.disposal-detail', ['d' => $record->load(['asset.category', 'asset.location', 'requester', 'approver'])]))
            ->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
            ->modalFooterActionsAlignment(\Filament\Support\Enums\Alignment::End)
            // pengajuan yang menunggu bisa langsung diputuskan dari detail
            ->extraModalFooterActions([
                self::rejectAction('detail_reject')->cancelParentActions(),
                self::approveAction('detail_approve')->cancelParentActions(),
            ]);
    }

    /** Hapus pengajuan yang salah input. Yang sudah disetujui juga memulihkan aset; hanya yang berhak menyetujui. */
    public static function removeAction(): Action
    {
        return Action::make('hapus')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn ($record) => $record->status === 'approved' ? auth()->user()->can('approve disposal') : auth()->user()->can('manage inventory'))
            ->modalHeading(fn ($record) => 'Hapus pengajuan scrap ' . ($record->asset?->asset_tag ?? '') . '?')
            ->modalDescription(fn ($record) => $record->status === 'approved'
                ? 'Pengajuan ini sudah disetujui. Jika dihapus, aset dikembalikan ke keadaan sebelum scrap'
                    . ($record->prev_status ? ' (' . (Asset::STATUSES[$record->prev_status] ?? $record->prev_status) . ($record->prev_employee_id ? ', pemegang semula' : '') . ')' : ' (Tersedia, tanpa pemegang, karena data lama tidak mencatat keadaan sebelumnya)')
                    . ' dan penyusutan berjalan lagi. Seat lisensi yang sudah dicabut dan RAM/HDD/SSD yang sudah dilepas otomatis TIDAK dipulihkan.'
                : 'Pengajuan akan dihapus beserta file yang diunggah. Status aset tidak berubah.')
            ->modalSubmitActionLabel('Ya, hapus')
            ->schema([\Filament\Forms\Components\Textarea::make('why')->label('Alasan penghapusan')->required()->maxLength(500)->placeholder('Mis. salah input aset / salah pilih laptop')])
            ->action(fn (array $data, Disposal $record, Action $action) => Ui::run(fn () => app(DisposalService::class)->remove($record, $data['why']), 'Pengajuan scrap dihapus', $action));
    }

    public static function canCreate(): bool { return auth()->user()?->can('manage inventory') ?? false; }

    public static function getPages(): array
    {
        return ['index' => ManageDisposals::route('/')];
    }
}
