<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Auth;

use App\Modules\Access\Livewire\Auth\Login;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Features;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * La pantalla de login pide el segundo factor a quien lo tiene confirmado.
 *
 * Entra por el componente y no por `POST /login`: la pantalla no usa ese
 * endpoint, y una prueba que sí lo usara seguiría en verde con el hueco abierto.
 */
class SegundoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_con_segundo_factor_la_pantalla_manda_al_reto_sin_abrir_sesion(): void
    {
        $user = $this->usuarioConSegundoFactor();

        $this->entrarPorLaPantalla($user)->assertRedirect('/two-factor-challenge');

        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertOk();
    }

    public function test_con_el_codigo_correcto_entra(): void
    {
        $user = $this->usuarioConSegundoFactor();
        $this->entrarPorLaPantalla($user);

        $this->post('/two-factor-challenge', ['code' => $this->codigoVigente($user)])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_recordarme_sobrevive_al_reto(): void
    {
        $user = $this->usuarioConSegundoFactor();

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'password')
            ->set('remember', true)
            ->call('login');

        $this->post('/two-factor-challenge', ['recovery_code' => 'codigo-valido'])
            ->assertCookie(Auth::guard('web')->getRecallerName());

        $this->assertAuthenticatedAs($user);
    }

    public function test_con_un_codigo_equivocado_no_entra_y_la_pantalla_lo_dice(): void
    {
        $user = $this->usuarioConSegundoFactor();
        $this->entrarPorLaPantalla($user);

        $this->followingRedirects()
            ->from('/two-factor-challenge')
            ->post('/two-factor-challenge', ['code' => '000000'])
            ->assertOk()
            ->assertSeeText('El código de autenticación no es válido.');

        $this->assertGuest();
    }

    public function test_un_codigo_de_recuperacion_equivocado_se_avisa_en_su_campo(): void
    {
        $user = $this->usuarioConSegundoFactor();
        $this->entrarPorLaPantalla($user);

        $this->followingRedirects()
            ->from('/two-factor-challenge')
            ->post('/two-factor-challenge', ['recovery_code' => 'no-existe'])
            ->assertOk()
            ->assertSeeText('El código de recuperación no es válido.');

        $this->assertGuest();
    }

    public function test_el_reto_sin_haber_pasado_por_el_login_devuelve_al_login(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect('/login');
    }

    /**
     * Sin la función, Fortify no registra el `POST` del reto: mandar ahí a
     * alguien lo dejaría sin forma de entrar.
     */
    public function test_con_la_funcion_apagada_no_se_manda_al_reto(): void
    {
        config(['fortify.features' => array_values(array_diff(
            config('fortify.features'),
            [Features::twoFactorAuthentication()],
        ))]);
        $user = $this->usuarioConSegundoFactor();

        $this->entrarPorLaPantalla($user)->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    private function codigoVigente(User $user): string
    {
        return app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
    }

    private function usuarioConSegundoFactor(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(['codigo-valido'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    /** @return Testable<Login> */
    private function entrarPorLaPantalla(User $user, string $password = 'password'): Testable
    {
        return Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', $password)
            ->call('login');
    }
}
