<?php

namespace App\Filament\Resources\Assets;

use App\Filament\Resources\Assets\Pages\CreateAsset;
use App\Filament\Resources\Assets\Pages\EditAsset;
use App\Filament\Resources\Assets\Pages\ListAssets;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Filament\Support\WithTrashed;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Location;
use App\Models\Vendor;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class AssetResource extends Resource
{
    use WithTrashed;

    protected static ?string $model = Asset::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;
    protected static string|UnitEnum|null $navigationGroup = 'Inventaris';
    protected static ?int $navigationSort = 1;
    protected static ?string $modelLabel = 'Aset';
    protected static ?string $pluralModelLabel = 'Aset';
    protected static ?string $recordTitleAttribute = 'asset_tag';

    public static function getGloballySearchableAttributes(): array
    {
        return ['asset_tag', 'serial_number', 'model', 'brand'];
    }

    /** Aset sewa: halaman Tambah Aset Sewa, atau aset yang sudah berstatus sewa (halaman ubah). */
    public static function isRental(Get $get, $livewire): bool
    {
        return $livewire instanceof \App\Filament\Resources\RentalAssets\Pages\CreateRentalAsset || $get('ownership') === 'rental';
    }

    /**
     * Satu isian spesifikasi: teks biasa, atau pilihan (dropdown bisa dicari) dengan "isi manual / tambah pilihan baru".
     * Nilai manual langsung dipakai; bagi yang berhak mengelola master bisa sekalian disimpan ke daftar pilihan.
     * @param array{0:string,1:string,2:string,3:array} $f
     */
    public static function specComponent(string $k, array $f)
    {
        [$label, $hint, $type, $presets] = $f;
        if ($type !== 'select') {
            return TextInput::make("spec_data.$k")->label($label)->placeholder($hint ?: null)->maxLength(255);
        }
        return Select::make("spec_data.$k")->label($label)->placeholder('Pilih atau cari…')->searchable()->native(false)
            // nilai tersimpan / nilai manual yang belum ada di daftar tetap ikut sebagai pilihan (agar lolos validasi dan tampil)
            ->options(function ($state) use ($presets) {
                $o = $presets;
                if (is_string($state) && trim($state) !== '' && ! in_array($state, $o, true)) $o[] = $state;
                return array_combine($o, $o);
            })
            ->helperText($hint ?: null)
            ->createOptionForm([
                TextInput::make('value')->label($label . ' (isi manual)')->required()->maxLength(100),
                Toggle::make('remember')->label('Simpan ke daftar pilihan')->helperText('Nilai ini akan tersedia di dropdown untuk semua aset berikutnya.')
                    ->default(true)->visible(fn () => auth()->user()?->can('manage master') ?? false),
            ])
            ->createOptionAction(fn ($action) => $action->modalHeading('Isi manual ' . $label)->modalSubmitActionLabel('Pakai nilai ini')->tooltip('Isi manual / tambah pilihan baru'))
            ->createOptionUsing(function (array $data) use ($k) {
                $v = trim((string) $data['value']);
                if (! empty($data['remember']) && (auth()->user()?->can('manage master') ?? false)) Asset::addSpecOption($k, $v);
                return $v;
            });
    }

    /** Status bisa dikoreksi langsung di form edit bila status sekarang termasuk status manual (bukan Scrap / Dikembalikan). */
    public static function statusEditable(string $operation, ?Asset $record): bool
    {
        return $operation === 'edit' && $record && in_array($record->status, \App\Services\AssetService::MANUAL_STATUSES, true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas')->columns(2)->schema([
                Select::make('category_id')->label('Kategori')->required()->searchable()
                    ->options(fn () => Category::where('type', 'asset')->pluck('name', 'id'))
                    ->live()
                    ->afterStateUpdated(function ($state, $old, Set $set, Get $get, string $operation) {
                        if ($operation === 'create' && $state && ($c = Category::find($state))) {
                            $set('asset_tag', Asset::generateTag($c));
                        }
                        // umur ekonomis & residu terisi otomatis dari kategori (Pengaturan → Umur ekonomis); tetap bisa diubah per aset
                        $new = $state ? Category::find($state) : null;
                        $prev = $old ? Category::find($old) : null;
                        $years = $get('useful_life_years'); $res = $get('residual_percent');
                        if ($new && ($years === null || $years === '' || ($prev && (int) $years === $prev->effectiveLifeYears()))) $set('useful_life_years', $new->effectiveLifeYears());
                        if ($new && ($res === null || $res === '' || ($prev && (float) $res === (float) $prev->residual_percent))) $set('residual_percent', (float) $new->residual_percent);
                        // model yang sudah dipilih dikosongkan kalau bukan milik kategori baru
                        if ($state && ($model = $get('asset_model_id')) && AssetModel::where('id', $model)->whereNot('category_id', $state)->exists()) {
                            $set('asset_model_id', null);
                        }
                    }),
                TextInput::make('asset_tag')->label('Kode aset')->maxLength(255)->required()->unique(ignoreRecord: true)->helperText('Terisi otomatis setelah memilih kategori.'),
                Select::make('brand_id')->label('Merek')->searchable()->preload()->live()
                    ->options(fn () => Brand::orderBy('name')->pluck('name', 'id'))
                    ->createOptionForm([\App\Filament\Support\QuickAdd::nameInput('Nama merek', 'brands', message: 'Merek ini sudah ada.')])
                    ->createOptionUsing(fn (array $data) => Brand::resolve($data['name'])->id)
                    ->afterStateUpdated(fn (Set $set) => $set('asset_model_id', null))
                    ->helperText('Dari master Merek. Merek baru bisa ditambah langsung (tombol +).'),
                Select::make('asset_model_id')->label('Model')->searchable()->preload()->live()
                    ->options(function (Get $get, ?Asset $record) {
                        if (! $get('brand_id')) {
                            return [];
                        }
                        // daftar mengikuti kategori; model yang sudah tersimpan di aset ini tetap ikut agar data lama tidak terkunci
                        return AssetModel::where('brand_id', $get('brand_id'))
                            ->when($get('category_id'), fn ($q, $category) => $q->where(
                                fn ($w) => $w->where('category_id', $category)->when($record?->asset_model_id, fn ($w2, $id) => $w2->orWhere('id', $id))
                            ))
                            ->orderBy('name')->pluck('name', 'id');
                    })
                    ->disabled(fn (Get $get) => ! $get('brand_id'))
                    ->createOptionForm(fn (Get $get) => [\App\Filament\Support\QuickAdd::nameInput('Nama model', 'asset_models', ['brand_id' => $get('brand_id')], 'Model ini sudah ada pada merek tersebut (mungkin di kategori lain).'), Textarea::make('default_specs')->label('Spesifikasi bawaan')])
                    ->createOptionUsing(function (array $data, Get $get) {
                        // nama yang pernah dihapus dipulihkan (merek + nama unik di database), lalu mengikuti isian yang baru
                        $model = AssetModel::resolve((int) $get('brand_id'), $data['name'], $get('category_id') ? (int) $get('category_id') : null);
                        $model->update(['category_id' => $get('category_id')] + (filled($data['default_specs'] ?? null) ? ['default_specs' => $data['default_specs']] : []));
                        return $model->id;
                    })
                    ->afterStateUpdated(function ($state, Set $set, Get $get) {
                        if ($state && blank($get('specs')) && ($m = AssetModel::find($state)) && $m->default_specs) $set('specs', $m->default_specs);
                    })
                    ->helperText('Pilih merek dulu; daftar model mengikuti kategori dan merek.'),
                TextInput::make('serial_number')->label('Serial number')->maxLength(255)->rule(fn (?\Illuminate\Database\Eloquent\Model $record) => new \App\Rules\UniqueSerialNumber($record))
                    ->helperText('Tidak boleh sama dengan aset atau komponen lain.'),
                TextInput::make('capacity_gb')->label('Kapasitas (GB)')->numeric()->integer()->minValue(1)->maxValue(100000)->suffix('GB')
                    ->visible(fn (Get $get) => (bool) Asset::partPrefix($get('category_id')))->required(fn (Get $get) => (bool) Asset::partPrefix($get('category_id')))
                    ->helperText('Dipakai mengisi spesifikasi RAM / HDD laptop saat dipasang. 1 TB = 1000.'),
                \App\Filament\Support\QuickAdd::location(Select::make('location_id')->label('Lokasi')->options(fn () => Location::pluck('name', 'id'))),
                Select::make('condition')->label('Kondisi')->options(Asset::CONDITIONS)->default('good')->required(),
                Select::make('ownership')->label('Kepemilikan')->options(Asset::OWNERSHIP)->default('owned')->required()->live()->visible(fn (string $operation) => $operation === 'edit')
                    ->helperText('Pilih "Sewa (Rental)" untuk aset IT yang disewa dari vendor.'),
                // Status: otomatis lewat serah terima / perbaikan / scrap; pada edit bisa dikoreksi langsung (alasan wajib, tercatat di log).
                Select::make('status')->label('Status')->default('available')->live()
                    ->options(fn (string $operation, ?Asset $record) => static::statusEditable($operation, $record)
                        ? collect(\App\Services\AssetService::MANUAL_STATUSES)->mapWithKeys(fn ($s) => [$s => Asset::STATUSES[$s]])->all()
                        : Asset::STATUSES)
                    ->disabled(fn (string $operation, ?Asset $record) => ! static::statusEditable($operation, $record))
                    ->dehydrated(fn (string $operation, ?Asset $record) => $operation === 'create' || static::statusEditable($operation, $record))
                    ->helperText(fn (string $operation, ?Asset $record) => match (true) {
                        $operation !== 'edit' => 'Berubah otomatis lewat serah terima, perbaikan, dan scrap.',
                        ! static::statusEditable($operation, $record) => 'Aset ' . mb_strtolower(Asset::STATUSES[$record?->status] ?? '') . ' tidak bisa diubah dari sini.',
                        default => 'Dipakai / Dipinjam butuh pemegang (Checkout), Tersedia butuh aset sudah di-Checkin. Scrap lewat Ajukan Scrap.',
                    }),
                Textarea::make('status_reason')->label('Alasan perubahan status')->rows(2)->maxLength(500)->required()
                    ->placeholder('mis. salah status saat input, hasil stock opname')
                    ->helperText('Tercatat di log aktivitas aset.')
                    ->visible(fn (Get $get, string $operation, ?Asset $record) => $operation === 'edit' && $record && filled($get('status')) && $get('status') !== $record->status),
                Textarea::make('specs')->columnSpanFull()
                    ->label(fn (Get $get) => Asset::isComputerCategory($get('category_id')) ? 'Catatan spesifikasi tambahan' : 'Spesifikasi')
                    ->helperText(fn (Get $get) => Asset::isComputerCategory($get('category_id')) ? 'Catatan bebas. Riwayat pasang/lepas komponen juga tercatat di sini otomatis.' : null),
            ]),
            Section::make('Spesifikasi Komputer')->columns(1)->visible(fn (Get $get) => Asset::isComputerCategory($get('category_id')))
                ->description('Isi sesuai format pencatatan laptop / PC desktop. Semua kolom boleh dikosongkan dulu.')
                ->schema(collect(Asset::specFields())->map(fn ($f, $k) => static::specComponent((string) $k, $f))->values()->all()),
            Section::make('Sewa (Rental)')->columns(2)->visible(fn (Get $get, $livewire) => static::isRental($get, $livewire))->schema([
                \App\Filament\Support\QuickAdd::vendor(Select::make('vendor_id')->label('Vendor / penyedia sewa')->options(fn () => Vendor::pluck('name', 'id'))->required()),
                TextInput::make('rental_contract_no')->label('No. kontrak sewa')->maxLength(255),
                DatePicker::make('rental_start')->label('Mulai sewa')->required(),
                DatePicker::make('rental_end')->label('Sewa berakhir')->required()->afterOrEqual('rental_start'),
                TextInput::make('rental_monthly_cost')->label('Biaya sewa per bulan')->numeric()->maxValue(100000000000)->prefix('Rp')->minValue(0)->default(0)->required(),
                TextInput::make('rental_deposit')->label('Deposit')->numeric()->maxValue(100000000000)->prefix('Rp')->minValue(0)->default(0)->dehydrateStateUsing(fn ($state) => filled($state) ? $state : 0),
            ]),
            Section::make('Pembelian & Garansi')->columns(2)->visible(fn (Get $get, $livewire) => ! static::isRental($get, $livewire))->schema([
                DatePicker::make('purchase_date')->label('Tanggal beli'),
                \App\Filament\Support\QuickAdd::vendor(Select::make('vendor_id')->label('Vendor')->options(fn () => Vendor::pluck('name', 'id'))),
                TextInput::make('po_pr_no')->label('No. PO / PR')->maxLength(100),
                TextInput::make('purchase_price')->label('Harga beli')->numeric()->minValue(0)->maxValue(100000000000)->prefix('Rp')->default(0)->dehydrateStateUsing(fn ($state) => filled($state) ? $state : 0),
                DatePicker::make('warranty_until')->label('Garansi sampai'),
                TextInput::make('useful_life_years')->label('Umur ekonomis (tahun)')->numeric()->integer()->minValue(1)->maxValue(50)
                    ->afterStateHydrated(function (TextInput $component, $state, Get $get) {
                        if (($state === null || $state === '') && ($c = Category::find($get('category_id')))) $component->state($c->effectiveLifeYears());
                    })
                    ->helperText('Terisi otomatis dari kategori (Pengaturan → Umur ekonomis); boleh diubah untuk aset ini. Dipakai menghitung penyusutan garis lurus.'),
                TextInput::make('residual_percent')->label('Nilai residu (%)')->numeric()->minValue(0)->maxValue(100)->suffix('%')
                    ->afterStateHydrated(function (TextInput $component, $state, Get $get) {
                        if (($state === null || $state === '') && ($c = Category::find($get('category_id')))) $component->state((float) $c->residual_percent);
                    })
                    ->helperText('Terisi otomatis dari kategori; boleh diubah untuk aset ini.'),
            ]),
            Section::make('Foto & Dokumen')->columns(2)->schema([
                FileUpload::make('photo_path')->label('Foto aset (cadangan)')->helperText('Foto Model otomatis ditampilkan untuk semua aset bermodel tersebut dan menimpa foto ini. Foto ini hanya dipakai bila Model belum punya foto.')->image()->maxSize(5120)->disk('public')->imageResizeMode('contain')->imageResizeTargetWidth('1600')->imageResizeTargetHeight('1600')->imageResizeUpscale(false)->visibility('public')->directory('assets'),
                FileUpload::make('documents')->label('Dokumen (invoice, garansi)')->multiple()->maxSize(5120)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->disk('public')->visibility('public')->directory('asset-docs')->downloadable()->openable(),
                Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->where('ownership', 'owned')->with(['category', 'employee', 'location', 'reservationItem.plan', 'modelRef', 'parent']))
            ->columns([
                ImageColumn::make('photo')->label('Foto')->circular()->imageSize(40)->checkFileExistence(false)->extraImgAttributes(['loading' => 'lazy', 'decoding' => 'async'])
                    ->getStateUsing(fn ($record) => \App\Support\Thumb::url($record->displayPhoto(), 96))->toggleable(),
                TextColumn::make('asset_tag')->label('Kode')->searchable()->sortable()->weight('bold')->copyable(),
                TextColumn::make('category.name')->label('Kategori')->searchable()->sortable(),
                TextColumn::make('brand')->label('Merek / Model')->formatStateUsing(fn ($state, $record) => trim("{$record->brand} {$record->model}"))->searchable(['brand', 'model']),
                TextColumn::make('spec_name')->label('Name Asset')->getStateUsing(fn ($record) => $record->specName())->placeholder('-')->badge()->color('info')->searchable(query: fn ($query, string $search) => $query->computers()->whereRaw('spec_data::text ilike ?', ['%"name"%'.$search.'%']))->toggleable(),
                TextColumn::make('parent.asset_tag')->label('Terpasang di')->placeholder('-')->toggleable()->searchable()->url(fn ($record) => $record->parent_asset_id ? static::getUrl('view', ['record' => $record->parent_asset_id]) : null),
                TextColumn::make('serial_number')->label('Serial')->searchable()->toggleable()->copyable(),
                TextColumn::make('employee.name')->label('Pemegang')->searchable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => Asset::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'available' => 'success', 'deployed' => 'info', 'repair' => 'warning', 'borrowed', 'returned' => 'gray', default => 'danger' }),
                TextColumn::make('condition')->label('Kondisi')->badge()->formatStateUsing(fn ($state) => Asset::CONDITIONS[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'good' => 'success', 'minor_damage' => 'warning', default => 'danger' })->toggleable(),
                TextColumn::make('location.name')->label('Lokasi')->searchable()->toggleable(),
                TextColumn::make('warranty_until')->label('Garansi')->date('d/m/Y')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reserved')->label('Dicadangkan untuk')->badge()->color('warning')->placeholder('-')->toggleable()
                    ->state(fn ($record) => $record->reservationItem?->plan?->name),
                TextColumn::make('purchase_price')->label('Harga perolehan')->money('IDR', locale: 'id')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('book_value')->label('Nilai buku')->money('IDR', locale: 'id')->toggleable()
                    ->state(fn ($record) => app(\App\Services\DepreciationService::class)->bookValue($record, now())),
            ])->defaultSort('asset_tag', 'desc')
            ->filters([
                // Semua filter pilihan tunggal: tautan Dashboard memakai bentuk ?filters[nama][value]=...
                // Opsi hanya berisi yang relevan untuk daftar Aset (kategori bertipe aset; merek/model/lokasi yang benar-benar dipakai aset milik sendiri).
                SelectFilter::make('category_id')->label('Kategori')->searchable()
                    ->options(fn () => Category::where('type', 'asset')->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('spec_name')->label('Name Asset')->searchable()
                    ->options(function ($livewire) {
                        $cat = \App\Filament\Support\FilterScope::value($livewire, 'category_id');
                        $opts = \App\Support\DataVersion::remember('assets.filter.spec_name.computers.' . ($cat ?? 'all'), 600, fn () => Asset::query()->computers()->where('ownership', 'owned')
                            ->when($cat, fn ($q) => $q->where('category_id', $cat))
                            ->whereRaw("trim(coalesce(spec_data->>'name', '')) <> ''")
                            // alias wajib: tanpa "as n" PostgreSQL menamai kolomnya "btrim" dan pluck() gagal menemukannya
                            ->selectRaw("distinct trim(spec_data->>'name') as n")->orderBy('n')
                            ->pluck('n')->mapWithKeys(fn ($v) => [$v => $v])->all());

                        return \App\Filament\Support\FilterScope::keepSelected($opts, \App\Filament\Support\FilterScope::value($livewire, 'spec_name'), fn ($v) => $v);
                    })
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null) ? $query->computers()->whereRaw("spec_data->>'name' = ?", [$data['value']]) : $query),
                SelectFilter::make('status')->label('Status')->options(Asset::STATUSES),
                SelectFilter::make('condition')->label('Kondisi')->options(Asset::CONDITIONS),
                // Merek mengikuti Kategori, Model mengikuti Kategori + Merek: pilihan yang tidak mungkin berisi aset tidak ditawarkan.
                SelectFilter::make('brand_id')->label('Merek')->searchable()
                    ->options(function ($livewire) {
                        $cat = \App\Filament\Support\FilterScope::value($livewire, 'category_id');
                        $opts = \App\Support\DataVersion::remember('assets.filter.brand.' . ($cat ?? 'all'), 600, fn () => Brand::whereIn('id', Asset::where('ownership', 'owned')->whereNotNull('brand_id')
                            ->when($cat, fn ($q) => $q->where('category_id', $cat))->select('brand_id'))->orderBy('name')->pluck('name', 'id')->all());

                        return \App\Filament\Support\FilterScope::keepSelected($opts, \App\Filament\Support\FilterScope::value($livewire, 'brand_id'), fn ($id) => Brand::find($id)?->name);
                    }),
                SelectFilter::make('asset_model_id')->label('Model')->searchable()
                    ->options(function ($livewire) {
                        $cat = \App\Filament\Support\FilterScope::value($livewire, 'category_id');
                        $brand = \App\Filament\Support\FilterScope::value($livewire, 'brand_id');
                        $opts = \App\Support\DataVersion::remember('assets.filter.model.' . ($cat ?? 'all') . '.' . ($brand ?? 'all'), 600, fn () => AssetModel::with('brand')
                            ->whereIn('id', Asset::where('ownership', 'owned')->whereNotNull('asset_model_id')
                                ->when($cat, fn ($q) => $q->where('category_id', $cat))
                                ->when($brand, fn ($q) => $q->where('brand_id', $brand))->select('asset_model_id'))->get()
                            ->mapWithKeys(fn ($m) => [$m->id => trim("{$m->brand?->name} {$m->name}")])->sort()->all());

                        return \App\Filament\Support\FilterScope::keepSelected($opts, \App\Filament\Support\FilterScope::value($livewire, 'asset_model_id'),
                            fn ($id) => ($m = AssetModel::with('brand')->find($id)) ? trim("{$m->brand?->name} {$m->name}") : null);
                    }),
                SelectFilter::make('location_id')->label('Lokasi')->searchable()
                    ->options(fn () => \App\Support\DataVersion::remember('assets.filter.location', 600, fn () => Location::whereIn('id', Asset::where('ownership', 'owned')->whereNotNull('location_id')->select('location_id'))->orderBy('name')->pluck('name', 'id')->all())),
                // sakelar yang dipakai tautan Dashboard: sama dengan hitungan "aset aktif" di kartu (bukan scrap / dikembalikan)
                \Filament\Tables\Filters\Filter::make('tanpa_pemegang')->label('Tanpa pemegang')->query(fn ($query) => $query->unheld()),
                \Filament\Tables\Filters\Filter::make('di_lokasi')->label('Dipakai di lokasi (tanpa penerima)')->query(fn ($query) => $query->placedAtLocation()),
                \Filament\Tables\Filters\Filter::make('aktif')->label('Aset aktif (bukan scrap / dikembalikan)')->query(fn ($query) => $query->active()),
                SelectFilter::make('department')->label('Department')->searchable()
                    ->options(fn () => ['none' => '(Belum dipegang / stok ROOM SERVER)', 'nodept' => '(Pemegang tanpa department)'] + \App\Models\Department::options())
                    ->query(function ($query, $data) {
                        $v = $data['value'] ?? null;
                        return match (true) {
                            blank($v) => $query,
                            $v === 'none' => $query->unheld(),
                            $v === 'nodept' => $query->whereHas('employee', fn ($e) => $e->whereNull('department_id')),
                            default => $query->whereHas('employee', fn ($e) => $e->where('department_id', $v)),
                        };
                    }),
                TrashedFilter::make(),
            ])
            ->filtersFormColumns(2)
            ->recordActions([ViewAction::make(), EditAction::make(), \App\Filament\Support\ActivityLogAction::make()])
            ->headerActions(\App\Filament\Support\AssetToolbar::actions())
            ->toolbarActions([
                BulkAction::make('labels')->label('Label A4 (lembar stiker)')->icon(Heroicon::OutlinedPrinter)
                    ->action(function (Collection $records) {
                        $pdf = Pdf::loadView('pdf.labels', ['assets' => $records])->setPaper('a4');
                        return response()->streamDownload(fn () => print($pdf->output()), 'label-aset.pdf');
                    })->deselectRecordsAfterCompletion(),
                BulkAction::make('labels_tape')->label('Label Brother (pita)')->icon(Heroicon::OutlinedPrinter)
                    ->action(function (Collection $records) {
                        $pdf = app(\App\Services\LabelService::class)->pdf('asset', $records, (int) config('labels.tape'), (int) config('labels.length'));
                        return response()->streamDownload(fn () => print($pdf->output()), 'label-aset-pita.pdf');
                    })->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssets::route('/'),
            'create' => CreateAsset::route('/create'),
            'view' => ViewAsset::route('/{record}'),
            'edit' => EditAsset::route('/{record}/edit'),
        ];
    }
}
