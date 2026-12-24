<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Auth;

use App\Modules\Access\Livewire\Auth\Register;
use App\Modules\Access\Models\Profile;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_page_is_accessible_for_guests(): void
    {
        $this->get(route('register'))->assertStatus(200);
    }

    public function test_user_can_register_with_valid_data(): void
    {
        $this->seedRoles();

        $this->post('/register', [
            'first_name' => 'Nuevo',
            'last_name' => 'Usuario',
            'username' => 'nuevo_usuario',
            'email' => 'nuevo@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect();

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'nuevo@example.com', 'username' => 'nuevo_usuario']);
    }

    public function test_registration_creates_a_profile_automatically(): void
    {
        $this->seedRoles();

        $this->post('/register', [
            'first_name' => 'Usuario',
            'last_name' => 'Perfil',
            'username' => 'usuario_con_perfil',
            'email' => 'perfil@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $user = User::where('email', 'perfil@example.com')->first();

        $this->assertNotNull($user);
        $this->assertInstanceOf(Profile::class, $user->profile);
    }

    public function test_registration_fails_with_duplicate_email(): void
    {
        User::factory()->create(['email' => 'existente@example.com']);

        $this->post('/register', [
            'username' => 'otro_usuario',
            'email' => 'existente@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_registration_fails_with_duplicate_username(): void
    {
        User::factory()->create(['username' => 'usuario_existente']);

        $this->post('/register', [
            'username' => 'usuario_existente',
            'email' => 'diferente@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_registration_fails_when_passwords_do_not_match(): void
    {
        $this->post('/register', [
            'username' => 'usuario',
            'email' => 'user@example.com',
            'password' => 'password123',
            'password_confirmation' => 'diferente456',
        ])->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    public function test_authenticated_user_cannot_access_register_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('register'))
            ->assertRedirect(route('dashboard'));
    }

    /**
     * El alta pública crea filas y manda correos de verificación. Sin límite
     * es un endpoint que hace las dos cosas tan rápido como se le pida, y el
     * correo distinto de cada intento no lo encarece: por eso el límite mira
     * la IP y no el correo.
     */
    public function test_el_alta_se_limita_por_ip(): void
    {
        $this->seedRoles();

        for ($intento = 1; $intento <= 5; $intento++) {
            Livewire::test(Register::class)
                ->set('first_name', 'Nombre')
                ->set('last_name', 'Apellido')
                ->set('username', "usuario{$intento}")
                ->set('email', "usuario{$intento}@example.com")
                ->set('password', 'password123')
                ->set('password_confirmation', 'password123')
                ->call('register')
                ->assertHasNoErrors();
        }

        Livewire::test(Register::class)
            ->set('first_name', 'Nombre')
            ->set('last_name', 'Apellido')
            ->set('username', 'usuario6')
            ->set('email', 'usuario6@example.com')
            ->set('password', 'password123')
            ->set('password_confirmation', 'password123')
            ->call('register')
            ->assertHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'usuario6@example.com']);
    }

    /**
     * El campo trampa es la mitad del problema que no necesita un servicio
     * externo. Un captcha de verdad pide credenciales por proyecto; esto no
     * pide nada y para al bot que rellena todo lo que encuentra.
     */
    public function test_el_campo_trampa_descarta_el_alta_sin_delatarse(): void
    {
        $this->seedRoles();

        Livewire::test(Register::class)
            ->set('first_name', 'Bot')
            ->set('last_name', 'Automatico')
            ->set('username', 'bot')
            ->set('email', 'bot@example.com')
            ->set('password', 'password123')
            ->set('password_confirmation', 'password123')
            ->set('website', 'https://spam.example.com')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('verification.notice'));

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.com']);
        $this->assertGuest();
    }
}
