<?php

namespace Tests\Feature;

use App\Http\Livewire\Products\ProductsTable;
use App\Http\Livewire\Warehouses\WarehousesTable;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BulkEnabledTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        \App\Models\Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role), 'description' => $role]);

        $user = User::factory()->create();
        $user->attachRole($role);

        return $user->fresh();
    }

    private function seedProducts(): void
    {
        Product::insert([
            ['code' => 'P001', 'description' => 'Vite', 'unit' => 'PZ', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'P002', 'description' => 'Dado', 'unit' => 'PZ', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'P003', 'description' => 'Rondella', 'unit' => 'PZ', 'enabled' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function test_admin_sees_bulk_actions_and_can_disable_selected(): void
    {
        $this->actingAs($this->userWithRole('admin'));
        $this->seedProducts();

        $ids = Product::whereIn('code', ['P001', 'P002'])->pluck('id')->map(fn ($id) => (string) $id)->toArray();

        Livewire::test(ProductsTable::class)
            ->assertSee('Disabilita selezionati')
            ->set('selected', $ids)
            ->call('disableRows')
            ->assertHasNoErrors();

        $this->assertSame(0, (int) Product::where('code', 'P001')->value('enabled'), 'P001 doveva essere disabilitato');
        $this->assertSame(0, (int) Product::where('code', 'P002')->value('enabled'), 'P002 doveva essere disabilitato');
        $this->assertSame(0, (int) Product::where('code', 'P003')->value('enabled'), 'P003 era gia disabilitato');
    }

    public function test_admin_can_enable_selected(): void
    {
        $this->actingAs($this->userWithRole('admin'));
        $this->seedProducts();

        $id = (string) Product::where('code', 'P003')->value('id');

        Livewire::test(ProductsTable::class)
            ->set('selected', [$id])
            ->call('enableRows')
            ->assertHasNoErrors();

        $this->assertSame(1, (int) Product::where('code', 'P003')->value('enabled'), 'P003 doveva essere riabilitato');
        $this->assertSame(1, (int) Product::where('code', 'P001')->value('enabled'), 'P001 non doveva cambiare');
    }

    public function test_plain_user_cannot_bulk_toggle(): void
    {
        $this->actingAs($this->userWithRole('user'));
        $this->seedProducts();

        $id = (string) Product::where('code', 'P001')->value('id');

        Livewire::test(ProductsTable::class)
            ->assertDontSee('Disabilita selezionati')
            ->set('selected', [$id])
            ->call('disableRows');

        $this->assertSame(1, (int) Product::where('code', 'P001')->value('enabled'), 'un utente semplice non deve poter disabilitare');
    }

    public function test_manager_can_bulk_toggle_warehouses(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        Warehouse::insert([
            ['code' => '00', 'description' => 'Centrale', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'ZZ', 'description' => 'Altro', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $id = (string) Warehouse::where('code', 'ZZ')->value('id');

        Livewire::test(WarehousesTable::class)
            ->set('selected', [$id])
            ->call('disableRows')
            ->assertHasNoErrors();

        $this->assertSame(0, (int) Warehouse::where('code', 'ZZ')->value('enabled'));
        $this->assertSame(1, (int) Warehouse::where('code', '00')->value('enabled'));
    }
}
