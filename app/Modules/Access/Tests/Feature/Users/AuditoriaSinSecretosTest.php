<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Auth\Login;
use App\Modules\Access\Livewire\Settings\TwoFactorForm;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuditoriaSinSecretosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // owen-it no audita desde la consola, y las pruebas corren en ella.
        config(['audit.console' => true]);
    }

    public function test_ninguna_fila_de_auditoria_trae_el_token_de_sesion_ni_los_secretos_del_2fa(): void
    {
        // Como lo crea el formulario de usuarios: sin token de sesión.
        $user = User::factory()->create(['remember_token' => null]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'password')
            ->set('remember', true)
            ->call('login');

        $user->refresh();
        $this->assertNotNull($user->remember_token);
        $secretos = [$user->remember_token];

        $this->activarDosPasos($user);
        $secretos[] = $user->two_factor_secret;
        $secretos[] = $user->two_factor_recovery_codes;

        Livewire::actingAs($user)->test(TwoFactorForm::class)->call('regenerateCodes');
        $user->refresh();
        $secretos[] = $user->two_factor_recovery_codes;

        $user->archive();
        $user->unarchive();

        Livewire::actingAs($user->refresh())->test(TwoFactorForm::class)->call('disable');
        $user->refresh()->delete();

        $auditorias = Audit::query()
            ->where('auditable_type', $user->getMorphClass())
            ->where('auditable_id', $user->id)
            ->get();

        $this->assertEqualsCanonicalizing(
            ['created', 'updated', 'deleted'],
            $auditorias->pluck('event')->unique()->values()->all(),
        );

        $valores = $auditorias
            ->flatMap(fn (Audit $auditoria): array => [...array_values($auditoria->old_values), ...array_values($auditoria->new_values)])
            ->all();

        foreach ($secretos as $secreto) {
            $this->assertNotContains($secreto, $valores);
        }
    }

    public function test_activar_el_2fa_deja_rastro_en_la_auditoria(): void
    {
        $user = User::factory()->create();

        $this->activarDosPasos($user);

        $this->assertTrue(
            $user->audits()->where('event', 'updated')->get()
                ->contains(fn (Audit $auditoria): bool => isset($auditoria->new_values['two_factor_confirmed_at'])),
        );
    }

    /**
     * Activa y confirma el 2FA por la pantalla de ajustes, con las acciones de
     * Fortify que escriben las columnas `two_factor_*`.
     */
    private function activarDosPasos(User $user): void
    {
        $formulario = Livewire::actingAs($user)->test(TwoFactorForm::class)->call('enable');

        $user->refresh();

        $formulario
            ->set('confirmationCode', app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret)))
            ->call('confirm')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
    }
}
