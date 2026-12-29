<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Auth;

use App\Modules\Access\Models\User;
use App\Modules\Platform\Contracts\NotificationAudience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Una cuenta archivada no entra por ningún lado hasta que se restaura (R59). */
class CuentaArchivadaTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_cannot_sign_in_and_is_told_why(): void
    {
        $user = User::factory()->create();
        $user->archive();

        $this->signIn($user)->assertSessionHasErrors(['email' => __('access::auth.account_archived')]);
        $this->assertGuest();

        $user->unarchive();

        $this->signIn($user)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    /** De una eliminada no se dice ni que existió. */
    public function test_a_deleted_one_is_unknown(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['deleted_at' => now()])->save();

        $this->signIn($user)->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    public function test_an_open_session_is_closed(): void
    {
        $user = $this->createAdmin();
        $this->signIn($user);
        $user->archive();
        Auth::forgetGuards(); // Otra petición: se vuelve a leer de la base.

        $this->get(route('access.users.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => __('access::auth.account_archived')]);
    }

    public function test_its_token_stops_working_until_it_comes_back(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('app')->plainTextToken;
        $this->withToken($token)->getJson('/api/user')->assertOk();

        $user->archive();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertForbidden()->assertJsonPath('message', __('access::auth.account_archived'));

        $user->unarchive();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertOk();
    }

    /** Lo mismo que en la pantalla: antes, su token seguía sirviendo. */
    public function test_a_deactivated_account_does_not_use_the_api_either(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->withToken($user->createToken('app')->plainTextToken)->getJson('/api/user')->assertForbidden();
    }

    public function test_it_gets_no_notices(): void
    {
        [$here, $away] = [$this->createAdmin(), $this->createAdmin()];
        $away->archive();

        $audience = app(NotificationAudience::class)->withPermission('access.users.view');

        $this->assertSame([$here->id], $audience->pluck('id')->all());
    }

    private function signIn(User $user): TestResponse
    {
        return $this->from(route('login'))->post('/login', ['email' => $user->email, 'password' => 'password']);
    }
}
