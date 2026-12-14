<?php
namespace Tests\Feature;

use App\Http\Livewire\Inventory\Sessions\InvSessionModalEdit;
use App\Models\{InventorySession, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvSessionEditTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin', 'description' => 'a']);
        $u = User::factory()->create();
        $u->attachRole('admin');

        return $u->fresh();
    }

    public function test_salvare_una_sessione_attiva_non_da_errore(): void
    {
        $this->actingAs($this->admin());

        $s = InventorySession::create([
            'description' => 'Inventario Dicembre',
            'year' => 2026,
            'month' => 12,
            'active' => true,
        ]);

        Livewire::test(InvSessionModalEdit::class, ['id' => $s->id])
            ->assertSet('mode', 'edit')
            ->set('description', 'Inventario Dicembre modificato')
            ->call('save')
            ->assertHasNoErrors(['active', 'month']);

        $this->assertSame('Inventario Dicembre modificato', $s->fresh()->description);
    }

    public function test_modifica_attivo_resta_attivo(): void
    {
        $this->actingAs($this->admin());

        $s = InventorySession::create([
            'description' => 'Sessione',
            'year' => 2026,
            'month' => 11,
            'active' => true,
        ]);

        Livewire::test(InvSessionModalEdit::class, ['id' => $s->id])
            ->set('active', true)
            ->call('save')
            ->assertHasNoErrors(['active']);

        $this->assertTrue((bool) $s->fresh()->active);
    }

    public function test_seconda_sessione_attiva_viene_ancora_bloccata(): void
    {
        $this->actingAs($this->admin());

        InventorySession::create([
            'description' => 'Gia attiva',
            'year' => 2026,
            'month' => 11,
            'active' => true,
        ]);

        $b = InventorySession::create([
            'description' => 'Seconda',
            'year' => 2026,
            'month' => 12,
            'active' => false,
        ]);

        Livewire::test(InvSessionModalEdit::class, ['id' => $b->id])
            ->set('active', true)
            ->call('save')
            ->assertHasErrors(['active']);

        $this->assertFalse((bool) $b->fresh()->active);
    }
}
