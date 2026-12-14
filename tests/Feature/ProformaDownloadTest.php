<?php
namespace Tests\Feature;

use App\Models\{Product, ProductStock, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ProformaDownloadTest extends TestCase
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

    public function test_download_produce_un_xlsx_valido(): void
    {
        $this->actingAs($this->admin());
        $this->withExportLicense();
        Product::insert([
            ['code' => '000004054', 'description' => 'Guida', 'unit' => 'PZ', 'cost' => 1.28, 'barcode' => '800000000071', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        ProductStock::insert([
            ['product_id' => 1, 'year' => 2026, 'stock' => 12.5, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $res = $this->get(route('products_export_proforma', ['year' => 2026]));

        $res->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('content-type') ?? '');

        // Excel::download restituisce un BinaryFileResponse: il file sta su disco
        $path = $res->baseResponse->getFile()->getPathname();

        $sheet = IOFactory::load($path)->getActiveSheet();
        $rows = $sheet->rangeToArray('A1:G2', null, false, false);

        $this->assertSame(
            ['Ubicazione', 'Codice Articolo', 'Descrizione', 'Um1', 'Giac.fisc.1', 'Costo un.1', 'Barcode'],
            $rows[0]
        );
        $this->assertSame('000004054', (string) $rows[1][1]);
        $this->assertEquals(12.5, (float) $rows[1][4]);

        @unlink($path);
    }
}
