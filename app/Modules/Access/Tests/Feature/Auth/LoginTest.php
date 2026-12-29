<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Auth;

use App\Modules\Access\Livewire\Auth\Login;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_accessible_for_guests(): void
    {
        $this->get(route('login'))->assertStatus(200);
    }

    public function test_authenticated_user_is_redirected_away_from_login(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_cannot_login_with_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors();

        $this->assertGuest();
    }

    public function test_user_cannot_login_with_nonexistent_email(): void
    {
        $this->post('/login', [
            'email' => 'noexiste@example.com',
            'password' => 'password',
        ])->assertSessionHasErrors();

        $this->assertGuest();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_guest_cannot_access_dashboard(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_la_pantalla_entra_con_credenciales_validas(): void
    {
        $user = User::factory()->create();

        $this->entrarPorLaPantalla($user->email, 'password')->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_la_pantalla_rechaza_una_clave_equivocada(): void
    {
        $user = User::factory()->create();

        $this->entrarPorLaPantalla($user->email, 'otra-clave')
            ->assertSee('Estas credenciales no coinciden con nuestros registros.')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_la_pantalla_explica_que_la_cuenta_esta_desactivada(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->entrarPorLaPantalla($user->email, 'password')
            ->assertSee(__('access::auth.account_deactivated'))
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_la_pantalla_explica_que_la_cuenta_esta_archivada(): void
    {
        $user = User::factory()->create();
        $user->archive();

        $this->entrarPorLaPantalla($user->email, 'password')
            ->assertSee(__('access::auth.account_archived'))
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_la_pantalla_bloquea_tras_cinco_intentos_fallidos(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $intento) {
            $this->entrarPorLaPantalla($user->email, 'otra-clave');
        }

        $this->entrarPorLaPantalla($user->email, 'password')
            ->assertSee('Demasiados intentos de acceso.')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    /**
     * Subir `BCRYPT_ROUNDS` solo sirve si las claves viejas se actualizan, y el
     * único momento en que se tiene la clave en claro es al entrar.
     */
    public function test_la_pantalla_actualiza_un_hash_con_menos_rondas(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password', ['rounds' => 4])]);
        Hash::setRounds(5);

        $this->entrarPorLaPantalla($user->email, 'password')->assertRedirect(route('dashboard'));

        $this->assertSame(5, password_get_info($user->refresh()->password)['options']['cost']);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    /** @return Testable<Login> */
    private function entrarPorLaPantalla(string $email, string $password): Testable
    {
        return Livewire::test(Login::class)
            ->set('email', $email)
            ->set('password', $password)
            ->call('login');
    }

    public function test_quick_login_authenticates_in_local(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $user = User::factory()->create(['email' => 'admin@example.com']);

        Livewire::test(Login::class)
            ->call('quickLogin', 'admin@example.com')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    /**
     * La guarda vive en el servidor, no en el `@if` de la vista: ocultar el
     * botón no basta si alguien invoca el método desde el cliente.
     */
    public function test_quick_login_is_forbidden_outside_local(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        User::factory()->create(['email' => 'admin@example.com']);

        Livewire::test(Login::class)
            ->call('quickLogin', 'admin@example.com')
            ->assertForbidden();

        $this->assertGuest();
    }

    /**
     * Con la base sin sembrar el fallo era un 404 mudo. Ahora el mensaje
     * nombra el comando que lo arregla.
     */
    public function test_quick_login_explains_when_the_user_is_not_seeded(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');

        Livewire::test(Login::class)
            ->call('quickLogin', 'user@example.com')
            ->assertHasErrors('email')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    /**
     * `isLocal()` depende de una variable de entorno; esta guarda no. Sin ella
     * un `APP_ENV=local` copiado por error abre cualquier cuenta con solo su
     * correo, que es toda la superficie que hace falta.
     */
    public function test_quick_login_solo_acepta_las_cuentas_de_ejemplo(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        User::factory()->create(['email' => 'victima@example.com']);

        Livewire::test(Login::class)
            ->call('quickLogin', 'victima@example.com')
            ->assertForbidden();

        $this->assertGuest();
    }
}
