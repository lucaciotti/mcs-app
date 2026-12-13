<?php
namespace Tests\Feature;

use App\Http\Livewire\Inventory\Measuresimple\Content as MeasuresimpleContent;
use App\Http\Livewire\Inventory\Measurement\Content as MeasurementContent;
use App\Models\{InventorySession,Product,Role,Ubication,User,Warehouse,WarehouseType};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DisabledInInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin', 'description' => 'a']);
        $u = User::factory()->create();
        $u->attachRole('admin');

        return $u->fresh();
    }

    private function seedBase(): void
    {
        InventorySession::create([
            'description' => 'Sessione test',
            'date_start' => now()->subDay(), 'date_end' => now()->addDay(),
            'active' => 1, 'month' => now()->month, 'year' => now()->year,
        ]);
        Warehouse::insert([
            ['code' => '00', 'description' => 'Attivo', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'ZZ', 'description' => 'Spento', 'enabled' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
        Product::insert([
            ['code' => 'P001', 'description' => 'Attivo', 'unit' => 'PZ', 'barcode' => 'BC001', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'P002', 'description' => 'Spento', 'unit' => 'PZ', 'barcode' => 'BC002', 'enabled' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function test_measuresimple_esclude_magazzini_disabilitati(): void
    {
        $this->actingAs($this->admin());
        $this->seedBase();

        $c = Livewire::test(MeasuresimpleContent::class);
        $codes = collect($c->get('warehouses'))->pluck('code')->toArray();

        $this->assertContains('00', $codes);
        $this->assertNotContains('ZZ', $codes, 'il magazzino disabilitato non deve comparire');
    }

    public function test_measuresimple_esclude_prodotti_disabilitati_dalla_ricerca(): void
    {
        $this->actingAs($this->admin());
        $this->seedBase();

        $c = Livewire::test(MeasuresimpleContent::class);
        $c->set('search', 'P00');
        $codes = collect($c->get('listProds'))->pluck('code')->toArray();

        $this->assertContains('P001', $codes);
        $this->assertNotContains('P002', $codes, 'il prodotto disabilitato non deve comparire nella ricerca');
    }

    public function test_measuresimple_rifiuta_prodotto_disabilitato_dal_codice(): void
    {
        $this->actingAs($this->admin());
        $this->seedBase();

        $c = Livewire::test(MeasuresimpleContent::class);
        $c->set('codProd', 'P002');

        $this->assertNull($c->get('product_id'), 'un prodotto disabilitato non deve essere accettato');
        $this->assertNotNull($c->get('codProd'), 'il codice deve restare per correzione');
    }

    public function test_measurement_rifiuta_prodotto_disabilitato(): void
    {
        $this->actingAs($this->admin());
        $this->seedBase();

        $c = Livewire::test(MeasurementContent::class);
        $c->set('codProd', 'P002');

        $this->assertNull($c->get('product_id'));
    }

    public function test_measuresimple_scarta_magazzino_in_sessione_se_disabilitato(): void
    {
        $this->actingAs($this->admin());
        $this->seedBase();

        $zz = (int) Warehouse::where('code', 'ZZ')->value('id');
        session(['inventory.session.warehouse_id' => $zz]);

        $c = Livewire::test(MeasuresimpleContent::class);

        $this->assertNull($c->get('warehouse_id'), 'un magazzino disabilitato in sessione deve essere scartato');
        $this->assertNull(session('inventory.session.warehouse_id'), 'la sessione deve essere ripulita');
    }
}
