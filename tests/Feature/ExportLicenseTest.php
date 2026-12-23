<?php
namespace Tests\Feature;

use App\Http\Livewire\Inventory\Statsimple\MeasureSimpleTable;
use App\Models\{InventorySession, InventorySimple, Permission, Product, Role, User, Warehouse, WarehouseType};
use App\Support\ExportLicense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Session;
use Tests\TestCase;

class ExportLicenseTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin', 'description' => 'a']);
        Role::firstOrCreate(['name' => 'user'], ['display_name' => 'User', 'description' => 'u']);

        // bulkActions() delle misurazioni richiede tasks-update.
        $perm = Permission::firstOrCreate(
            ['name' => 'tasks-update'],
            ['display_name' => 'Tasks Update', 'description' => 't']
        );
        $role->attachPermission($perm);

        $u = User::factory()->create();
        $u->attachRole('admin');

        return $u->fresh();
    }

    private function setLicense(bool $enabled, ?int $year = null): void
    {
        config([
            'license.export.enabled' => $enabled,
            'license.export.year' => $year ?? (int) date('Y'),
        ]);
    }

    private function routeNames(): array
    {
        return [
            'exportxls_simple',
            'exportxls_simple_total',
            'exportcsv_simple',
            'exportstockinv',
            'products_export_proforma',
        ];
    }

    /** Inventario di un dato esercizio, con una riga selezionabile. */
    private function inventoryOfYear(int $year): InventorySession
    {
        // product_id 1 e' inserito esplicitamente: su MySQL la FK lo richiede.
        Product::insert([
            ['id' => 1, 'code' => 'P001', 'description' => 'VITE', 'unit' => 'PZ', 'cost' => 1,
             'barcode' => 'B1', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $session = InventorySession::create([
            'description' => 'Inventario ' . $year,
            'date_start' => now()->subDay(),
            'date_end' => now()->addDay(),
            'active' => 1,
            'month' => 1,
            'year' => $year,
        ]);

        InventorySimple::insert([
            ['product_id' => 1, 'inventory_session_id' => $session->id, 'qty' => 1,
             'created_at' => now(), 'updated_at' => now()],
        ]);

        Session::put('inventory.session.id', $session->id);

        return $session;
    }

    public function test_licenza_attiva_anno_corrente(): void
    {
        $this->setLicense(true);
        $this->assertTrue(ExportLicense::isEnabled());
    }

    public function test_licenza_disabilitata(): void
    {
        $this->setLicense(false);
        $this->assertFalse(ExportLicense::isEnabled());
    }

    public function test_licenza_di_un_altro_anno_non_vale(): void
    {
        $this->setLicense(true, (int) date('Y') - 1);
        $this->assertFalse(ExportLicense::isEnabled());
    }

    public function test_esercizio_coperto_solo_se_coincide_con_la_licenza(): void
    {
        $this->setLicense(true, 2026);

        $this->assertTrue(ExportLicense::allows(2026));
        $this->assertFalse(ExportLicense::allows(2025), 'esercizio diverso -> non coperto');
        $this->assertFalse(ExportLicense::allows(null), 'esercizio sconosciuto -> non coperto');
    }

    public function test_licenza_spenta_nega_qualsiasi_esercizio(): void
    {
        $this->setLicense(false, 2026);
        $this->assertFalse(ExportLicense::allows(2026));
    }

    public function test_messaggio_contiene_anno_corrente(): void
    {
        $this->assertStringContainsString((string) date('Y'), ExportLicense::denialMessage());
        $this->assertStringContainsString('Licenza non abilitata', ExportLicense::denialMessage());
    }

    public function test_messaggio_esercizio_diverso_cita_entrambi_gli_anni(): void
    {
        $this->setLicense(true, 2026);

        $msg = ExportLicense::denialMessage(2025);

        $this->assertStringContainsString('2025', $msg, 'esercizio richiesto');
        $this->assertStringContainsString('2026', $msg, 'esercizio della licenza');
    }

    // ------------------------------------------------------------------
    // I pulsanti restano sempre visibili
    // ------------------------------------------------------------------

    public function test_bulk_actions_mostrano_sempre_export_anche_senza_licenza(): void
    {
        $this->setLicense(false);
        $this->actingAs($this->admin());
        $this->inventoryOfYear(2026);

        $actions = Livewire::test(MeasureSimpleTable::class)->instance()->bulkActions();

        $this->assertArrayHasKey('deleteRows', $actions);
        $this->assertArrayHasKey('xlsExport', $actions);
        $this->assertArrayHasKey('xlsExportTot', $actions);
        $this->assertArrayHasKey('csvExport', $actions);
        $this->assertArrayHasKey('xlsExportStockInv', $actions);
    }

    public function test_bulk_actions_mostrano_export_anche_con_esercizio_non_coperto(): void
    {
        $this->setLicense(true, 2026);
        $this->actingAs($this->admin());
        $this->inventoryOfYear(2025); // esercizio diverso da quello della licenza

        $actions = Livewire::test(MeasureSimpleTable::class)->instance()->bulkActions();

        $this->assertArrayHasKey('xlsExport', $actions);
    }

    // ------------------------------------------------------------------
    // Il blocco scatta sull'esercizio esportato
    // ------------------------------------------------------------------

    public function test_export_bloccato_se_esercizio_diverso_dalla_licenza(): void
    {
        $this->setLicense(true, 2026);
        $admin = $this->admin();
        $this->inventoryOfYear(2025);

        Livewire::actingAs($admin)
            ->test(MeasureSimpleTable::class)
            ->set('selected', [1])
            ->call('xlsExport')
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertStringContainsString('2025', session('error'));
    }

    public function test_export_consentito_se_esercizio_coincide(): void
    {
        $this->setLicense(true, 2025);
        $admin = $this->admin();
        $this->inventoryOfYear(2025);

        $component = Livewire::actingAs($admin)->test(MeasureSimpleTable::class);

        $this->assertTrue($component->instance()->exportLicenseEnabled());
    }

    public function test_route_export_inventario_bloccate_se_esercizio_non_coperto(): void
    {
        $this->setLicense(true, 2026);
        $admin = $this->admin();
        $this->inventoryOfYear(2025); // esercizio diverso

        // Come fa il componente: gli id selezionati viaggiano in sessione.
        Session::put('invsimple.xlsExport.inv_ids', [1]);

        $res = $this->actingAs($admin)->get(route('exportxls_simple'));

        $res->assertRedirect();
        $res->assertSessionHas('error');
        $this->assertStringContainsString('2025', session('error'));
    }

    public function test_route_export_passano_il_middleware_con_esercizio_coperto(): void
    {
        $this->setLicense(true, 2025);
        $admin = $this->admin();
        $this->inventoryOfYear(2025);

        Session::put('invsimple.xlsExport.inv_ids', [1]);

        $res = $this->actingAs($admin)->get(route('exportxls_simple'));

        $this->assertFalse(
            $res->baseResponse->isRedirect() && session('error') !== null,
            'export dell\'esercizio coperto non deve essere bloccato'
        );
    }

    public function test_proforma_bloccato_su_esercizio_non_coperto(): void
    {
        $this->setLicense(true, 2026);
        $admin = $this->admin();

        $res = $this->actingAs($admin)->get(route('products_export_proforma', ['year' => 2025]));

        $res->assertRedirect();
        $res->assertSessionHas('error');
        $this->assertStringContainsString('2025', session('error'));
    }

    public function test_il_messaggio_di_licenza_si_vede_in_pagina(): void
    {
        $this->setLicense(false);
        $admin = $this->admin();

        // Bloccata -> redirect -> la pagina di arrivo mostra il messaggio.
        $this->actingAs($admin)
            ->followingRedirects()
            ->get(route('products_export_proforma', ['year' => (int) date('Y')]))
            ->assertSee('Licenza non abilitata')
            ->assertSee('alert-danger', false);
    }
}
