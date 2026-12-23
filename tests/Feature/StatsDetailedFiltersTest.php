<?php
namespace Tests\Feature;

use App\Http\Livewire\Inventory\Statsimpledetailed\StatSimpleDetailedTable as DetailedTable;
use App\Http\Livewire\Inventory\Statsimpledetailedgiac\StatSimpleDetailedTable as GiacTable;
use App\Models\{InventorySession, InventorySimple, Product, ProductStock, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Session;
use Tests\TestCase;

class StatsDetailedFiltersTest extends TestCase
{
    use RefreshDatabase;

    private int $sessionId;

    protected function setUp(): void
    {
        parent::setUp();

        // Le query di queste statistiche usano IF() (solo MySQL): su SQLite
        // fallirebbero per il builder, non per i filtri.
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Statistiche inventario: query MySQL-only (IF()).');
        }

        Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin', 'description' => 'a']);
        $user = User::factory()->create();
        $user->attachRole('admin');
        $this->actingAs($user->fresh());

        $this->sessionId = InventorySession::create([
            'description' => 'Sessione test',
            'date_start' => now()->subDay(),
            'date_end' => now()->addDay(),
            'active' => 1,
            'month' => now()->month,
            'year' => now()->year,
        ])->id;

        Session::put('inventory.session.id', $this->sessionId);
        Session::put('products.stock.year', (int) date('Y'));
        Session::put('inventory.stat.order', 'product_id');
        Session::put('inventory.statgiac.order', 'code');

        // P001: inventariato 10, giacenza 10 -> delta 0
        // P002: inventariato 3,  giacenza 10 -> delta -7
        // P003: inventariato 0 (nessuna riga), giacenza 5 -> non inventariato
        Product::insert([
            ['id' => 1, 'code' => 'P001', 'description' => 'VITE METRICA', 'unit' => 'PZ', 'cost' => 1, 'barcode' => 'B1', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'code' => 'P002', 'description' => 'DADO ESAGONALE', 'unit' => 'PZ', 'cost' => 2, 'barcode' => 'B2', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'code' => 'P003', 'description' => 'RONDELLA', 'unit' => 'PZ', 'cost' => 3, 'barcode' => 'B3', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        ProductStock::insert([
            ['product_id' => 1, 'year' => (int) date('Y'), 'stock' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => 2, 'year' => (int) date('Y'), 'stock' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => 3, 'year' => (int) date('Y'), 'stock' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);
        InventorySimple::insert([
            ['product_id' => 1, 'inventory_session_id' => $this->sessionId, 'qty' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => 2, 'inventory_session_id' => $this->sessionId, 'qty' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    /** Codici prodotto restituiti dalla tabella, con i filtri applicati. */
    private function codes(string $component, array $filters = []): array
    {
        $test = Livewire::test($component);
        foreach ($filters as $key => $value) {
            $test->set("{$test->instance()->getTableName()}.filters.{$key}", $value);
        }
        return collect($test->viewData('rows')->items())
            ->pluck('product_code')
            ->sort()
            ->values()
            ->toArray();
    }

    public function test_senza_filtri_mostra_tutto(): void
    {
        $this->assertSame(['P001', 'P002'], $this->codes(DetailedTable::class));
        $this->assertSame(['P001', 'P002', 'P003'], $this->codes(GiacTable::class));
    }

    public function test_filtro_codice_prodotto(): void
    {
        $this->assertSame(['P001'], $this->codes(DetailedTable::class, ['product_code' => 'P001']));
        $this->assertSame(['P002'], $this->codes(GiacTable::class, ['product_code' => 'P002']));
    }

    public function test_filtro_descrizione(): void
    {
        $this->assertSame(['P002'], $this->codes(DetailedTable::class, ['product_desc' => 'DADO']));
        $this->assertSame(['P003'], $this->codes(GiacTable::class, ['product_desc' => 'RONDELLA']));
    }

    public function test_filtro_delta(): void
    {
        $this->assertSame(['P001'], $this->codes(DetailedTable::class, ['delta_filter' => 'zero']));
        $this->assertSame(['P002'], $this->codes(DetailedTable::class, ['delta_filter' => 'neg']));
        $this->assertSame([], $this->codes(DetailedTable::class, ['delta_filter' => 'pos']));

        $this->assertSame([], $this->codes(GiacTable::class, ['delta_filter' => 'pos']));
        $this->assertSame(['P002', 'P003'], $this->codes(GiacTable::class, ['delta_filter' => 'neg']));
        $this->assertSame(['P001'], $this->codes(GiacTable::class, ['delta_filter' => 'zero']));
    }

    public function test_filtro_stato_inventario_solo_su_giacenze(): void
    {
        $this->assertSame(['P001', 'P002'], $this->codes(GiacTable::class, ['stato_inv' => 'inv']));
        $this->assertSame(['P003'], $this->codes(GiacTable::class, ['stato_inv' => 'no_inv']));
    }

    public function test_i_filtri_compaiono_nel_componente(): void
    {
        $this->assertCount(3, Livewire::test(DetailedTable::class)->instance()->filters());
        $this->assertCount(4, Livewire::test(GiacTable::class)->instance()->filters());
    }

    public function test_il_pannello_filtri_e_visibile_in_pagina(): void
    {
        Livewire::test(DetailedTable::class)
            ->assertSee('Prodotto')
            ->assertSee('Descrizione')
            ->assertSee('Delta')
            ->assertSee('Cerca codice prodotto');

        Livewire::test(GiacTable::class)
            ->assertSee('Stato inventario')
            ->assertSee('Solo NON inventariati');
    }

    public function test_la_ricerca_usa_le_colonne_reali(): void
    {
        $t = Livewire::test(DetailedTable::class);
        $t->set($t->instance()->getTableName() . '.search', 'DADO');

        $codes = collect($t->viewData('rows')->items())->pluck('product_code')->toArray();

        $this->assertSame(['P002'], $codes, 'la ricerca deve filtrare su products.code/products.description');
    }
}
