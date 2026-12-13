<?php
namespace Tests\Feature;

use App\Exports\ProductsProformaExport;
use App\Models\{Product, ProductStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProformaExportTest extends TestCase
{
    use RefreshDatabase;

    private function seedData(): void
    {
        Product::insert([
            ['code' => '000004054', 'description' => 'Guida Inferiore', 'unit' => 'PZ', 'cost' => 1.28493, 'barcode' => '800000000071', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['code' => '000004122', 'description' => 'Profilo', 'unit' => 'PZ', 'cost' => 0, 'barcode' => null, 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        ProductStock::insert([
            ['product_id' => 1, 'year' => 2026, 'stock' => 12.5, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => 1, 'year' => 2025, 'stock' => 999, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function test_intestazioni_e_colonne(): void
    {
        $this->seedData();
        $exp = new ProductsProformaExport(2026);

        $this->assertSame(
            ['Ubicazione', 'Codice Articolo', 'Descrizione', 'Um1', 'Giac.fisc.1', 'Costo un.1', 'Barcode'],
            $exp->headings()
        );

        $rows = $exp->query()->get()->map(fn ($p) => $exp->map($p))->toArray();
        $this->assertCount(2, $rows);
        $this->assertSame('', $rows[0][0], 'la colonna Ubicazione resta vuota');
        $this->assertSame('000004054', $rows[0][1]);
        $this->assertSame('Guida Inferiore', $rows[0][2]);
        $this->assertSame('PZ', $rows[0][3]);
    }

    public function test_giacenza_anno_2026_non_2025(): void
    {
        $this->seedData();
        $exp = new ProductsProformaExport(2026);
        $rows = $exp->query()->get()->map(fn ($p) => $exp->map($p))->toArray();

        $this->assertEquals(12.5, $rows[0][4], 'deve prendere la giacenza 2026, non quella 2025');
        $this->assertEquals(0, $rows[1][4], 'prodotto senza giacenza 2026 => 0');
    }

    public function test_un_solo_record_per_prodotto(): void
    {
        $this->seedData();
        ProductStock::insert([
            ['product_id' => 1, 'year' => 2026, 'stock' => 77, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $exp = new ProductsProformaExport(2026);
        $rows = $exp->query()->get();

        $this->assertCount(2, $rows, 'la subquery non deve duplicare i prodotti');
    }

    public function test_formati_colonna(): void
    {
        $exp = new ProductsProformaExport(2026);
        $formats = $exp->columnFormats();

        $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT, $formats['B']);
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT, $formats['G']);
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_NUMBER_00, $formats['E']);
    }
}
