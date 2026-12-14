<?php
namespace Tests\Feature;

use App\Imports\ProductsImport;
use App\Models\{Product, ProductImportFile, ProductStock, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Il proforma deve essere ricaricabile da ProductsImport senza perdere dati:
 * stesso codice, stessa descrizione, stessa UM, stessa giacenza 2026, stesso costo/barcode.
 */
class ProformaRoundTripTest extends TestCase
{
    use RefreshDatabase;

    /** Il download del proforma e' protetto dalla licenza esportazioni. */
    private function withExportLicense(): void
    {
        config([
            'license.export.enabled' => true,
            'license.export.year' => (int) date('Y'),
        ]);
    }

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin', 'description' => 'a']);
        $u = User::factory()->create();
        $u->attachRole('admin');

        return $u->fresh();
    }

    public function test_il_proforma_e_ricaricabile_dallimport(): void
    {
        $user = $this->admin();
        $this->withExportLicense();
        $this->actingAs($user);

        Product::insert([
            ['code' => '000004054', 'description' => 'GUIDA INFERIORE', 'unit' => 'PZ', 'cost' => 1.28493, 'barcode' => '800000000071', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['code' => '000004122', 'description' => 'PROFILO', 'unit' => 'PZ', 'cost' => 0.5, 'barcode' => '800000000075', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        ProductStock::insert([
            ['product_id' => 1, 'year' => 2026, 'stock' => 12.5, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => 2, 'year' => 2026, 'stock' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // 1. scarica il proforma
        $res = $this->get(route('products_export_proforma', ['year' => 2026]));
        $res->assertStatus(200);
        $path = $res->baseResponse->getFile()->getPathname();
        $tmp = tempnam(sys_get_temp_dir(), 'proforma') . '.xlsx';
        copy($path, $tmp);

        // 2. azzera i dati (prodotti disabilitati, giacenze sbagliate)
        Product::query()->update(['enabled' => 0]);
        ProductStock::query()->update(['stock' => 0]);

        // 3. reimporta il proforma
        $importFile = ProductImportFile::create([
            'filename' => 'proforma.xlsx',
            'path' => $tmp,
            'date_upload' => now(),
            'stock_year' => 2026,
            'user_created' => $user->id,
            'status' => 'Processing',
        ]);
        $import = new ProductsImport($importFile->id);
        Excel::import($import, $tmp);
        $import->finalizeImport();

        // 4. i valori devono essere tornati quelli di partenza
        $this->assertSame('GUIDA INFERIORE', Product::where('code', '000004054')->value('description'));
        $this->assertEquals(12.5, (float) ProductStock::where('product_id', 1)->where('year', 2026)->value('stock'));
        $this->assertEquals(3, (float) ProductStock::where('product_id', 2)->where('year', 2026)->value('stock'));
        $this->assertSame('800000000071', Product::where('code', '000004054')->value('barcode'));
        $this->assertEquals(1, Product::where('code', '000004054')->value('enabled'), 'il prodotto nel file deve tornare abilitato');

        @unlink($tmp);
    }
}
