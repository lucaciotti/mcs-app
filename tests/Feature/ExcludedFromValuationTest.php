<?php
namespace Tests\Feature;

use App\Exports\InventorySimpleExcludedExport;
use App\Exports\InventorySimpleExport;
use App\Http\Livewire\Inventory\Measuresimple\Content as MeasuresimpleContent;
use App\Http\Livewire\Inventory\Measurement\Content as MeasurementContent;
use App\Imports\ExcludedFromValuationImport;
use App\Models\{InventorySession, InventorySimple, Product, ProductImportFile, ProductStock, Role, User, Warehouse, WarehouseType};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Prodotti esclusi dalla valorizzazione inventario (es. imballaggi):
 * - campo booleano `exclude_inventory_valuation`, default false
 * - import Excel dedicato che accende il flag sui codici del file
 * - restano fuori dagli export di inventario, hanno un export dedicato
 * - si inventariano anche se disabilitati
 */
class ExcludedFromValuationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin', 'description' => 'a']);
        $u = User::factory()->create();
        $u->attachRole('admin');

        return $u->fresh();
    }

    private function seedProducts(): void
    {
        // I componenti di misurazione leggono la sessione inventariale attiva.
        InventorySession::create([
            'description' => 'Sessione test',
            'date_start' => now()->subDay(), 'date_end' => now()->addDay(),
            'active' => 1, 'month' => now()->month, 'year' => now()->year,
        ]);

        Product::create([
            'code' => 'P001', 'description' => 'NORMALE', 'unit' => 'PZ', 'cost' => 1,
            'enabled' => 1, 'exclude_inventory_valuation' => 0,
        ]);
        Product::create([
            'code' => 'P002', 'description' => 'IMBALLAGGIO SPENTO', 'unit' => 'PZ', 'cost' => 2,
            'enabled' => 0, 'exclude_inventory_valuation' => 0,
        ]);

        $warehouse = Warehouse::create(['code' => '00', 'description' => 'Attivo', 'enabled' => 1]);
        WarehouseType::create(['code' => 'R1', 'description' => 'Reparto', 'warehouse_id' => $warehouse->id]);
    }

    /** Id veri: su MySQL l'auto-increment non riparte da 1 a ogni test. */
    private function pid(string $code): int
    {
        return (int) Product::where('code', $code)->value('id');
    }

    private function wid(): int
    {
        return (int) Warehouse::value('id');
    }

    private function wtid(): int
    {
        return (int) WarehouseType::value('id');
    }

    private function importFile(array $codes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'exc') . '.xlsx';
        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $s = $sheet->getActiveSheet();
        $rows = [['COD. ARTICOLO', 'DESCRIZIONE']];
        foreach ($codes as $code) {
            $rows[] = [$code, 'imballaggio'];
        }
        $s->fromArray($rows);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);

        return $path;
    }

    private function runImport(array $codes): ExcludedFromValuationImport
    {
        $file = ProductImportFile::create([
            'filename' => 'Articoli imballaggio non presenti in inventario.xlsx',
            'path' => 'x',
            'status' => 'File Caricato',
            'date_upload' => now(),
            'stock_year' => (int) date('Y'),
            'type' => ProductImportFile::TYPE_EXCLUDED,
        ]);

        $import = new ExcludedFromValuationImport($file->id);
        Excel::import($import, $this->importFile($codes));
        $import->finalizeImport();

        return $import;
    }

    public function test_default_del_campo_e_false(): void
    {
        $this->seedProducts();

        $this->assertFalse(
            (bool) Product::where('code', 'P001')->value('exclude_inventory_valuation')
        );
    }

    public function test_import_accende_il_flag_sui_codici_del_file(): void
    {
        $this->seedProducts();
        $this->runImport(['P002']);

        $this->assertTrue(Product::where('code', 'P002')->first()->exclude_inventory_valuation);
        $this->assertFalse(Product::where('code', 'P001')->first()->exclude_inventory_valuation);
    }

    public function test_import_spegne_il_flag_sui_codici_non_piu_presenti(): void
    {
        $this->seedProducts();
        $this->runImport(['P002']);
        $this->assertTrue(Product::where('code', 'P002')->first()->exclude_inventory_valuation);

        // Secondo file senza P002: torna incluso.
        $this->runImport(['P001']);

        $this->assertFalse(
            Product::where('code', 'P002')->first()->exclude_inventory_valuation,
            'un prodotto non piu presente nel file torna incluso'
        );
        $this->assertTrue(Product::where('code', 'P001')->first()->exclude_inventory_valuation);
    }

    public function test_import_non_tocca_abilitazione_ne_giacenze(): void
    {
        $this->seedProducts();
        ProductStock::insert([
            ['product_id' => $this->pid('P002'), 'year' => (int) date('Y'), 'stock' => 7,
             'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->runImport(['P002']);

        $p = Product::where('code', 'P002')->first();
        $this->assertFalse((bool) $p->enabled, 'l\'import non deve abilitare il prodotto');
        $this->assertSame(7.0, (float) ProductStock::where('product_id', $this->pid('P002'))->value('stock'));
    }

    public function test_import_con_file_vuoto_non_azzera_nulla(): void
    {
        $this->seedProducts();
        $this->runImport(['P002']);

        // File senza codici: non deve svuotare la lista.
        $this->runImport([]);

        $this->assertTrue(
            Product::where('code', 'P002')->first()->exclude_inventory_valuation,
            'un file vuoto non deve riportare tutti a incluso'
        );
    }

    public function test_codice_sconosciuto_non_crea_prodotti(): void
    {
        $this->seedProducts();
        $this->runImport(['NON_ESISTE']);

        $this->assertNull(Product::where('code', 'NON_ESISTE')->first());
        $this->assertSame(2, Product::count());
    }

    public function test_scope_measurable_include_esclusi_anche_se_disabilitati(): void
    {
        $this->seedProducts();
        Product::where('code', 'P002')->update(['exclude_inventory_valuation' => true]);

        $codes = Product::measurable()->pluck('code')->toArray();

        $this->assertContains('P001', $codes, 'abilitato -> misurabile');
        $this->assertContains('P002', $codes, 'escluso dalla valorizzazione -> misurabile anche se disabilitato');
    }

    public function test_measuresimple_accetta_prodotto_escluso_disabilitato(): void
    {
        $this->actingAs($this->admin());
        $this->seedProducts();
        Product::where('code', 'P002')->update(['exclude_inventory_valuation' => true]);

        $c = Livewire::test(MeasuresimpleContent::class);
        $c->set('codProd', 'P002');

        $this->assertSame($this->pid('P002'), (int) $c->get('product_id'), 'deve accettare il prodotto escluso anche se disabilitato');
    }

    public function test_measuresimple_rifiuta_disabilitato_non_escluso(): void
    {
        $this->actingAs($this->admin());
        $this->seedProducts();

        $c = Livewire::test(MeasuresimpleContent::class);
        $c->set('codProd', 'P002');

        $this->assertNull($c->get('product_id'), 'un disabilitato NON escluso resta rifiutato');
    }

    public function test_measuresimple_trova_esclusi_nella_ricerca(): void
    {
        $this->actingAs($this->admin());
        $this->seedProducts();
        Product::where('code', 'P002')->update(['exclude_inventory_valuation' => true]);

        $c = Livewire::test(MeasuresimpleContent::class);
        $c->set('search', 'P00');
        $codes = collect($c->get('listProds'))->pluck('code')->toArray();

        $this->assertContains('P002', $codes, 'il prodotto escluso deve comparire nella ricerca');
    }

    public function test_measurement_accetta_prodotto_escluso_disabilitato(): void
    {
        $this->actingAs($this->admin());
        $this->seedProducts();
        Product::where('code', 'P002')->update(['exclude_inventory_valuation' => true]);

        $c = Livewire::test(MeasurementContent::class);
        $c->set('codProd', 'P002');

        $this->assertSame($this->pid('P002'), (int) $c->get('product_id'));
    }

    // ------------------------------------------------------------------
    // Export
    // ------------------------------------------------------------------

    private function inventoryWithBoth(): int
    {
        $this->seedProducts();
        Product::where('code', 'P002')->update([
            'exclude_inventory_valuation' => true,
            'enabled' => false,
        ]);

        $session = InventorySession::first();

        InventorySimple::insert([
            ['product_id' => $this->pid('P001'), 'inventory_session_id' => $session->id, 'warehouse_id' => $this->wid(),
             'warehouse_type_id' => $this->wtid(), 'qty' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => $this->pid('P002'), 'inventory_session_id' => $session->id, 'warehouse_id' => $this->wid(),
             'warehouse_type_id' => $this->wtid(), 'qty' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return $session->id;
    }

    private function codesFrom(array $rows): array
    {
        return array_column($rows, 0);
    }

    public function test_export_inventario_esclude_i_prodotti_esclusi(): void
    {
        $this->inventoryWithBoth();
        $ids = InventorySimple::pluck('id')->toArray();

        $codes = $this->codesFrom((new InventorySimpleExport($ids))->array());

        $this->assertContains('P001', $codes);
        $this->assertNotContains('P002', $codes, 'il prodotto escluso non deve comparire negli export di inventario');
    }

    public function test_export_dedicato_mostra_solo_i_prodotti_esclusi(): void
    {
        $this->inventoryWithBoth();
        $ids = InventorySimple::pluck('id')->toArray();

        $rows = (new InventorySimpleExcludedExport($ids))->array();
        $codes = $this->codesFrom($rows);

        $this->assertSame(['P002'], $codes, 'l\'export dedicato contiene solo gli esclusi');
        $this->assertSame(3.0, (float) $rows[0][3], 'quantita inventariata');
    }

    public function test_export_dedicato_vuoto_senza_esclusi(): void
    {
        $this->seedProducts();

        $session = InventorySession::first();
        InventorySimple::insert([
            ['product_id' => $this->pid('P001'), 'inventory_session_id' => $session->id, 'warehouse_id' => $this->wid(),
             'warehouse_type_id' => $this->wtid(), 'qty' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = (new InventorySimpleExcludedExport(InventorySimple::pluck('id')->toArray()))->array();

        $this->assertSame([], $rows);
    }

    /**
     * Verifica con il file realmente consegnato dal cliente: i codici lunghi
     * (13 cifre) devono essere letti come stringhe e non persi.
     */
    public function test_import_del_file_reale_del_cliente(): void
    {
        $path = storage_path('app/public/Articoli imballaggio non presenti in inventario.xlsx');
        if (!file_exists($path)) {
            $this->markTestSkipped('file del cliente non presente in storage/app/public');
        }

        $this->seedProducts();

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        $codes = [];
        foreach (array_slice($sheet->toArray(), 1) as $r) {
            $c = trim((string) ($r[0] ?? ''));
            if ($c !== '') {
                $codes[] = $c;
            }
        }
        $this->assertNotEmpty($codes, 'il file deve contenere codici');
        $this->assertIsString($codes[0], 'i codici lunghi restano stringhe');

        Product::insert(array_map(fn ($code) => [
            'code' => $code, 'description' => 'IMBALLAGGIO', 'unit' => 'PZ', 'cost' => 0,
            'enabled' => 0, 'exclude_inventory_valuation' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $codes));

        $file = ProductImportFile::create([
            'filename' => basename($path),
            'path' => 'x',
            'status' => 'File Caricato',
            'date_upload' => now(),
            'stock_year' => (int) date('Y'),
            'type' => ProductImportFile::TYPE_EXCLUDED,
        ]);

        $import = new ExcludedFromValuationImport($file->id);
        Excel::import($import, $path);
        $import->finalizeImport();

        $this->assertSame(
            count($codes),
            Product::excludedFromValuation()->count(),
            'tutti i codici del file reale devono risultare esclusi'
        );
        $this->assertFalse(
            Product::where('code', 'P001')->first()->exclude_inventory_valuation,
            'i prodotti fuori dal file restano inclusi'
        );
    }

    public function test_route_export_dedicato_esiste(): void
    {
        $this->assertSame(
            url('/inventory/exportxls_simple_excluded'),
            route('exportxls_simple_excluded')
        );
    }
}
