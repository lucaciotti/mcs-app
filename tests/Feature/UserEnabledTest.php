<?php
namespace Tests\Feature;

use App\Http\Livewire\Sys\User\UserBulkPassword;
use App\Http\Livewire\Sys\User\UserModalEdit;
use App\Http\Livewire\Sys\User\UserTable;
use App\Models\{Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UserEnabledTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, array $attrs = []): User
    {
        Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role), 'description' => $role]);
        $u = User::factory()->create($attrs);
        $u->attachRole($role);

        return $u->fresh();
    }

    public function test_default_abilitato(): void
    {
        $u = $this->makeUser('user');
        $this->assertTrue((bool) $u->enabled);
    }

    public function test_admin_puo_disabilitare_e_abilitare(): void
    {
        $admin = $this->makeUser('admin');
        $a = $this->makeUser('user');
        $b = $this->makeUser('user');

        $this->actingAs($admin);
        Livewire::test(UserTable::class)
            ->set('selected', [(string) $a->id, (string) $b->id])
            ->call('disableRows');

        $this->assertFalse((bool) $a->fresh()->enabled);
        $this->assertFalse((bool) $b->fresh()->enabled);

        Livewire::test(UserTable::class)
            ->set('selected', [(string) $a->id])
            ->call('enableRows');

        $this->assertTrue((bool) $a->fresh()->enabled);
        $this->assertFalse((bool) $b->fresh()->enabled);
    }

    public function test_manager_non_puo_disabilitare(): void
    {
        $manager = $this->makeUser('manager');
        $u = $this->makeUser('user');

        $this->actingAs($manager);
        Livewire::test(UserTable::class)
            ->set('selected', [(string) $u->id])
            ->call('disableRows');

        $this->assertTrue((bool) $u->fresh()->enabled);
    }

    public function test_admin_non_puo_disabilitare_se_stesso(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin);
        Livewire::test(UserTable::class)
            ->set('selected', [(string) $admin->id])
            ->call('disableRows');

        $this->assertTrue((bool) $admin->fresh()->enabled);
    }

    public function test_utente_disabilitato_non_puo_fare_login(): void
    {
        $u = $this->makeUser('user', ['email' => 'off@test.local', 'password' => Hash::make('secret123')]);
        $u->update(['enabled' => false]);

        $res = $this->post('/login', ['email' => 'off@test.local', 'password' => 'secret123']);

        $res->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString(
            'Utente disabilitato',
            session('errors')->first('email')
        );
    }

    public function test_utente_abilitato_puo_fare_login(): void
    {
        $this->makeUser('user', ['email' => 'on@test.local', 'password' => Hash::make('secret123')]);

        $this->post('/login', ['email' => 'on@test.local', 'password' => 'secret123']);

        $this->assertAuthenticated();
    }

    public function test_password_unica_per_ruolo_user(): void
    {
        $admin = $this->makeUser('admin');
        $u1 = $this->makeUser('user');
        $u2 = $this->makeUser('user');
        $manager = $this->makeUser('manager');
        $managerHash = $manager->password;

        $this->actingAs($admin);
        Livewire::test(UserBulkPassword::class)
            ->set('password', 'unica12345')
            ->set('password_confirmation', 'unica12345')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('unica12345', $u1->fresh()->password));
        $this->assertTrue(Hash::check('unica12345', $u2->fresh()->password));
        $this->assertSame($managerHash, $manager->fresh()->password, 'gli altri ruoli non vanno toccati');
    }

    public function test_password_unica_rifiuta_password_corte(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('user');

        $this->actingAs($admin);
        Livewire::test(UserBulkPassword::class)
            ->set('password', 'short')
            ->set('password_confirmation', 'short')
            ->call('save')
            ->assertHasErrors(['password']);
    }

    public function test_admin_crea_utente_con_password_assegnata(): void
    {
        $admin = $this->makeUser('admin');
        Role::firstOrCreate(['name' => 'user'], ['display_name' => 'User', 'description' => 'user']);
        $this->actingAs($admin);

        Livewire::test(UserModalEdit::class)
            ->set('name', 'Nuovo Utente')
            ->set('email', 'nuovo@test.local')
            ->set('role_name', 'user')
            ->set('password', 'assegnata123')
            ->set('enabled', true)
            ->call('save')
            ->assertHasNoErrors();

        $u = User::where('email', 'nuovo@test.local')->first();
        $this->assertNotNull($u);
        $this->assertTrue(Hash::check('assegnata123', $u->password));
        $this->assertTrue((bool) $u->enabled);
        $this->assertTrue($u->hasRole('user'));
    }

    public function test_admin_modifica_password_utente_esistente(): void
    {
        $admin = $this->makeUser('admin');
        $u = $this->makeUser('user', ['email' => 'mod@test.local']);
        $old = $u->password;

        $this->actingAs($admin);
        Livewire::test(UserModalEdit::class, ['user_id' => $u->id])
            ->set('password', 'nuovapass123')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $u->fresh();
        $this->assertNotSame($old, $fresh->password);
        $this->assertTrue(Hash::check('nuovapass123', $fresh->password));
    }

    public function test_modifica_senza_password_non_la_cambia(): void
    {
        $admin = $this->makeUser('admin');
        $u = $this->makeUser('user', ['email' => 'keep@test.local']);
        $old = $u->password;

        $this->actingAs($admin);
        Livewire::test(UserModalEdit::class, ['user_id' => $u->id])
            ->set('password', '')
            ->set('name', 'Nome Cambiato')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $u->fresh();
        $this->assertSame($old, $fresh->password, 'la password non deve cambiare');
        $this->assertSame('Nome Cambiato', $fresh->name);
    }

    public function test_edit_email_non_va_in_conflitto_con_se_stesso(): void
    {
        $admin = $this->makeUser('admin');
        $u = $this->makeUser('user', ['email' => 'self@test.local']);

        $this->actingAs($admin);
        Livewire::test(UserModalEdit::class, ['user_id' => $u->id])
            ->set('name', 'Altro Nome')
            ->call('save')
            ->assertHasNoErrors(['email']);
    }

    public function test_admin_puo_disabilitare_utente_dal_modal(): void
    {
        $admin = $this->makeUser('admin');
        $u = $this->makeUser('user');

        $this->actingAs($admin);
        Livewire::test(UserModalEdit::class, ['user_id' => $u->id])
            ->set('enabled', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse((bool) $u->fresh()->enabled);
    }

    public function test_password_unica_rifiuta_conferma_diversa(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('user');

        $this->actingAs($admin);
        Livewire::test(UserBulkPassword::class)
            ->set('password', 'unica12345')
            ->set('password_confirmation', 'altra12345')
            ->call('save')
            ->assertHasErrors(['password']);
    }
}
