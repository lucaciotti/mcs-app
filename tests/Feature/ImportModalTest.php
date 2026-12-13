<?php
namespace Tests\Feature;
use App\Http\Livewire\ProductsImportFile\ImportsModalEdit;
use App\Models\{Role,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
class ImportModalTest extends TestCase
{
    use RefreshDatabase;
    private function admin(): User {
        Role::firstOrCreate(['name'=>'admin'],['display_name'=>'Admin','description'=>'a']);
        $u=User::factory()->create(); $u->attachRole('admin'); return $u->fresh();
    }
    public function test_default_anno_corrente(): void {
        $this->actingAs($this->admin());
        $c = Livewire::test(ImportsModalEdit::class);
        $this->assertSame((int) date('Y'), (int) $c->get('stock_year'));
    }
    public function test_valida_anno_non_numerico(): void {
        $this->actingAs($this->admin());
        Livewire::test(ImportsModalEdit::class)
            ->set('stock_year', 'abc')
            ->assertHasErrors(['stock_year']);
    }
    public function test_rifiuta_anno_fuori_range(): void {
        $this->actingAs($this->admin());
        Livewire::test(ImportsModalEdit::class)->set('stock_year', 1999)->assertHasErrors(['stock_year']);
        Livewire::test(ImportsModalEdit::class)->set('stock_year', 2101)->assertHasErrors(['stock_year']);
    }
    public function test_accetta_anno_valido(): void {
        $this->actingAs($this->admin());
        Livewire::test(ImportsModalEdit::class)->set('stock_year', 2027)->assertHasNoErrors(['stock_year']);
    }
}
