<?php
namespace Tests\Feature;

use App\Imports\ProductsImport;
use App\Models\{Product, ProductImportFile, ProductStock, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * L'anno di giacenza dell'import non e' piu' hardcoded: arriva dal form
 * (product_import_files.stock_year).
 */
class ImportStockYearTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin', 'description' => 'a']);
        $u = User::factory()->create();
        $u->attachRole('admin');

        return $u->fresh();
    }

    private function xlsx(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $s = $sheet->getActiveSheet();
        $s->fromArray([
            ['Ubicazione', 'Codice Articolo', 'Descrizione', 'Um1', 'Giac.fisc.1', 'Costo un.1', 'Barcode'],
            ['', 'P001', 'VITE', 'PZ', 42, 1.5, '800000000001'],
        ]);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);

        return $path;
    }

    private function runImport(int $year): void
    {
        $user = $this->admin();
        $this->actingAs($user);
        $file = $this->xlsx();

        $importFile = ProductImportFile::create([
            'filename' => 'test.xlsx',
            'path' => $file,
            'date_upload' => now(),
            'status' => 'File Caricato',
            'stock_year' => $year,
        ]);

        $import = new ProductsImport($importFile->id);
        Excel::import($import, $file);
        $import->finalizeImport();

        @unlink($file);
    }

    public function test_usa_lanno_del_file_di_import(): void
    {
        $this->runImport(2027);

        $productId = Product::where('code', 'P001')->value('id');
        $this->assertNotNull($productId);

        $this->assertEquals(42, (float) ProductStock::where('product_id', $productId)->where('year', 2027)->value('stock'));
        $this->assertNull(
            ProductStock::where('product_id', $productId)->where('year', 2026)->first(),
            'non deve scrivere sull anno 2026'
        );
    }

    public function test_anno_diverso_non_tocca_gli_altri_anni(): void
    {
        $this->runImport(2026);
        $productId = Product::where('code', 'P001')->value('id');
        ProductStock::create(['product_id' => $productId, 'year' => 2025, 'stock' => 7]);

        $this->runImport(2027);

        $this->assertEquals(42, (float) ProductStock::where('product_id', $productId)->where('year', 2026)->value('stock'));
        $this->assertEquals(42, (float) ProductStock::where('product_id', $productId)->where('year', 2027)->value('stock'));
        $this->assertEquals(7, (float) ProductStock::where('product_id', $productId)->where('year', 2025)->value('stock'));
    }

    public function test_fallback_anno_corrente_se_colonna_vuota(): void
    {
        $this->runImport((int) date('Y'));
        $productId = Product::where('code', 'P001')->value('id');

        $this->assertEquals(42, (float) ProductStock::where('product_id', $productId)->where('year', (int) date('Y'))->value('stock'));
    }
}
