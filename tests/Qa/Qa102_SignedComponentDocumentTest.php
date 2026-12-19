<?php

namespace Tests\Qa;

use App\Filament\Pages\Reports;
use App\Filament\Resources\Assets\Pages\ViewAsset;
use App\Models\AccessoryHandover;
use App\Models\Asset;
use App\Models\AssetBastFile;
use App\Models\Category;
use App\Services\AccessoryHandoverService;
use App\Services\AssetPartService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\QaTestCase;

/** BPA pemasangan komponen yang sudah TTD dapat diunggah dari halaman aset dan statusnya sama di semua modul; tabel slide laporan menyesuaikan isi. */
class Qa102_SignedComponentDocumentTest extends QaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->as($this->staff());
    }

    private function pdf(): UploadedFile { return UploadedFile::fake()->createWithContent('bpa.pdf', "%PDF-1.4\n%%EOF"); }

    private function page(Asset $a) { return Livewire::test(ViewAsset::class, ['record' => $a->getKey()]); }

    /** @return array{Asset, Asset, AccessoryHandover} laptop, RAM terpasang, dokumen BPA */
    private function installed(): array
    {
        static $n = 0; $n++;
        $laptopCat = Category::where('type', 'asset')->get()->first(fn ($c) => Asset::isComputerCategory($c->id));
        $ramCat = Category::where('type', 'asset')->where('name', 'RAM')->firstOrFail();
        $laptop = Asset::create(['asset_tag' => "Q102-NB-$n", 'category_id' => $laptopCat->id, 'brand' => 'ASUS', 'model' => 'X', 'status' => 'available', 'condition' => 'good']);
        $ram = Asset::create(['asset_tag' => "Q102-RAM-$n", 'category_id' => $ramCat->id, 'brand' => 'ADATA', 'model' => 'DDR4', 'status' => 'available', 'condition' => 'good', 'spec_data' => ['capacity' => '32 GB']]);
        return [$laptop, $ram, app(AssetPartService::class)->install($laptop, $ram, null, 'Upgrade')];
    }

    public function test_signed_bpa_uploaded_from_the_asset_page_marks_the_install_document_signed(): void
    {
        [$laptop, $ram, $h] = $this->installed();
        $this->page($laptop)->assertSee('Belum TTD')->mountAction('bast_upload')->assertActionDataSet(['assignment_id' => "h{$h->id}"]);   // dokumen yang belum TTD terpilih otomatis
        $this->page($laptop)->assertSeeHtml("mountAction('bast_upload', { doc: 'h{$h->id}' })")                      // tautan Upload di baris riwayat
            ->call('mountAction', 'bast_upload', ['doc' => "h{$h->id}"])->assertActionMounted('bast_upload')->assertActionDataSet(['assignment_id' => "h{$h->id}"]);
        $this->page($laptop)->callAction('bast_upload', ['assignment_id' => "h{$h->id}", 'files' => [$this->pdf()], 'note' => 'ttd basah'])->assertHasNoActionErrors();

        $f = $h->files()->sole();
        Storage::disk('local')->assertExists($f->path);
        $this->assertStringStartsWith('accessory-bast-signed/', $f->path);
        $this->assertSame(0, AssetBastFile::where('asset_id', $laptop->id)->count(), 'satu arsip, tidak ganda');
        foreach ([$laptop, $ram] as $a) {                                           // laptop dan RAM menunjuk dokumen yang sama
            $this->page($a)->assertSee($h->bast_number)->assertSee('TTD ✓')->assertDontSee('Belum TTD');
            $this->assertStringContainsString(route('accessory-bast.file', $f), view('filament.asset-bast-files', ['asset' => $a])->render());
        }
        $this->get(route('accessory-bast.file', $f))->assertOk();
    }

    public function test_bpa_already_uploaded_as_asset_bast_can_be_linked_without_uploading_again(): void
    {
        [$laptop, $ram, $h] = $this->installed();
        $this->page($ram)->callAction('bast_upload', ['assignment_id' => null, 'files' => [$this->pdf()], 'note' => 'BPA RAM']);
        $old = AssetBastFile::where('asset_id', $ram->id)->sole();
        AssetBastFile::whereKey($old->id)->update(['created_at' => '2026-12-01 08:00:00']);

        $this->page($laptop)->callAction('bast_link', ['file_id' => $old->id, 'doc' => "h{$h->id}"])->assertHasNoActionErrors();
        $f = $h->files()->sole();
        $this->assertSame(['BPA RAM', $old->uploaded_by, '2026-12-01 08:00:00'], [$f->note, $f->uploaded_by, $f->created_at->toDateTimeString()]);
        Storage::disk('local')->assertExists($f->path);
        Storage::disk('local')->assertMissing($old->path);
        $this->assertNull(AssetBastFile::find($old->id));
        $this->page($laptop)->assertSee('TTD ✓')->assertActionHidden('bast_link');
    }

    public function test_document_of_another_asset_is_rejected(): void
    {
        [, , $h] = $this->installed();
        [$other] = $this->installed();
        $path = $this->pdf()->storeAs('bast-signed', 'x.pdf', 'local');
        $file = AssetBastFile::create(['asset_id' => $other->id, 'path' => $path]);
        $svc = app(AccessoryHandoverService::class);
        foreach ([fn () => $svc->attachSignedFromAsset($other, $h, $path), fn () => $svc->adoptBastFile($file, $h)] as $call) {
            try { $call(); $this->fail('harus ditolak'); } catch (\InvalidArgumentException $e) { $this->assertStringContainsString('bukan milik', $e->getMessage()); }
        }
        Storage::disk('local')->assertExists($path);
        $this->assertSame(0, $h->files()->count());
    }

    public function test_report_table_fills_the_slide_and_model_rows_always_add_up(): void
    {
        $mk = fn (string $cat, string $model) => (object) ['status' => 'deployed', 'cat' => $cat, 'model' => $model];
        $items = collect(range(1, 20))->flatMap(fn ($i) => array_fill(0, $i, $mk('Laptop', "M$i")))->push($mk('PC', 'P1'));
        $rows = Reports::breakdown($items, fn ($a) => $a->cat, 'kategori', fn ($a) => $a->model);
        $this->assertCount(Reports::TABLE_ROWS, $rows, 'sisa baris diberikan ke kategori yang modelnya banyak');
        $this->assertSame(210, array_sum(array_column(array_slice($rows, 1, 10), 'total')));
        $this->assertSame('11 model lainnya', $rows[10]['label']);

        $tiers = Reports::breakdown(collect([$mk('L3', 'A')]), fn ($a) => $a->cat, 'kelas', fn ($a) => $a->model, ['L1', 'L2', 'L3', 'L4']);
        $this->assertSame(['L1', 'L2', 'L3', 'A', 'L4'], array_column($tiers, 'label'), 'kelas tetap berurutan walau kosong');
        foreach (range(1, Reports::TABLE_ROWS) as $n) $this->assertLessThanOrEqual(Reports::TABLE_HEIGHT, Reports::rowHeight($n) * $n);

        $ids = Category::where('type', 'asset')->pluck('id');
        foreach ([[], [$ids[0]], [$ids[0], $ids[1]], $ids->all()] as $cats) {
            Livewire::test(Reports::class)->set('cats', $cats)->assertOk()->assertDontSee('Utilisasi')->assertDontSee('utilisasi');
        }
    }
}
