<?php
namespace Tests\Feature;

use App\Http\Livewire\Inventory\Statsimple\MeasureSimpleTable;
use App\Models\{Permission, Role, User};
use App\Support\ExportLicense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

    public function test_messaggio_contiene_anno_corrente(): void
    {
        $this->assertStringContainsString((string) date('Y'), ExportLicense::denialMessage());
        $this->assertStringContainsString('Licenza non abilitata', ExportLicense::denialMessage());
    }

    public function test_route_export_bloccate_senza_licenza(): void
    {
        $this->setLicense(false);
        $admin = $this->admin();

        foreach ($this->routeNames() as $name) {
            $res = $this->actingAs($admin)->get(route($name));
            $res->assertRedirect();
            $res->assertSessionHas('error');
        }
    }

    public function test_il_messaggio_di_licenza_si_vede_in_pagina(): void
    {
        $this->setLicense(false);
        $admin = $this->admin();

        // Bloccata -> redirect -> la pagina di arrivo mostra il messaggio.
        $this->actingAs($admin)
            ->followingRedirects()
            ->get(route('exportxls_simple'))
            ->assertSee('Licenza non abilitata per l\'anno ' . date('Y'))
            ->assertSee('alert-danger', false);
    }

    public function test_route_export_passano_il_middleware_con_licenza(): void
    {
        $this->setLicense(true);
        $admin = $this->admin();

        // Non devono essere redirette dal middleware (possono poi fallire per
        // dati mancanti: qui interessa solo che il middleware lasci passare).
        foreach ($this->routeNames() as $name) {
            $res = $this->actingAs($admin)->get(route($name));
            $this->assertFalse(
                $res->baseResponse->isRedirect() && session('error') !== null,
                "route {$name} non deve essere bloccata dal middleware"
            );
        }
    }

    public function test_bulk_actions_senza_licenza_non_mostrano_export(): void
    {
        $this->setLicense(false);
        $this->actingAs($this->admin());

        $actions = Livewire::test(MeasureSimpleTable::class)->instance()->bulkActions();

        $this->assertArrayHasKey('deleteRows', $actions);
        $this->assertArrayNotHasKey('xlsExport', $actions);
        $this->assertArrayNotHasKey('xlsExportTot', $actions);
        $this->assertArrayNotHasKey('csvExport', $actions);
        $this->assertArrayNotHasKey('xlsExportStockInv', $actions);
    }

    public function test_bulk_actions_con_licenza_mostrano_export(): void
    {
        $this->setLicense(true);
        $this->actingAs($this->admin());

        $actions = Livewire::test(MeasureSimpleTable::class)->instance()->bulkActions();

        $this->assertArrayHasKey('deleteRows', $actions);
        $this->assertArrayHasKey('xlsExport', $actions);
        $this->assertArrayHasKey('xlsExportTot', $actions);
        $this->assertArrayHasKey('csvExport', $actions);
        $this->assertArrayHasKey('xlsExportStockInv', $actions);
    }

    public function test_metodo_export_senza_licenza_imposta_errore(): void
    {
        $this->setLicense(false);
        $this->actingAs($this->admin());

        Livewire::test(MeasureSimpleTable::class)
            ->call('xlsExport')
            ->assertHasErrors(['license']);
    }
}
