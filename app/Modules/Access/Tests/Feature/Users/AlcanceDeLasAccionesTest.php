<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserDeletedNotification;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Una acción de fila alcanza lo que la tabla lista, y nada más (ZBLP-15).
 *
 * El permiso dice qué puede hacer alguien; la consulta de la tabla, sobre qué.
 * El id llega del navegador, así que quien edita el payload puede pedir
 * cualquiera: tu propia cuenta y las protegidas no se listan, y tampoco se tocan.
 */
class AlcanceDeLasAccionesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_delete_themselves_from_the_payload(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        Livewire::test(Table::class)->call('softDelete', $admin->id);

        $this->assertNotSoftDeleted($admin);
    }

    /**
     * Con `forceFill` y no con `delete()`: el modelo ya impide borrar una
     * protegida, y la prueba pasaría sin haber probado nada.
     */
    public function test_a_protected_account_cannot_be_restored_from_the_payload(): void
    {
        $this->actingAs($this->createAdmin());
        $protected = User::factory()->create(['is_protected' => true]);
        $protected->forceFill(['deleted_at' => now()])->save();

        Livewire::test(Table::class)->call('restore', $protected->id);

        $this->assertSoftDeleted($protected);
    }

    public function test_a_listed_row_can_be_deleted_and_restored(): void
    {
        $this->actingAs($this->createAdmin());
        $user = $this->createUser();

        Notification::fake();
        Livewire::test(Table::class)->call('softDelete', $user->id);
        $this->assertSoftDeleted($user);
        Notification::assertSentTimes(UserDeletedNotification::class, 1);

        Livewire::test(Table::class)->call('restore', $user->id);
        $this->assertNotSoftDeleted($user);
    }

    /** El permiso no basta si la Policy del modelo decide sobre ese registro (R39). */
    public function test_the_policy_has_the_last_word_on_each_record(): void
    {
        $this->actingAs($this->createAdmin());
        $kept = User::factory()->create(['username' => 'con.candado']);
        $free = User::factory()->create();
        $trashed = User::factory()->create(['username' => 'con.candado.2']);
        $trashed->delete();
        Gate::policy(User::class, PolicyWithLock::class);

        Livewire::test(Table::class)->call('softDelete', $kept->id)->assertForbidden();
        Livewire::test(Table::class)->call('restore', $trashed->id)->assertForbidden();
        Livewire::test(Table::class)->set('selected', [$kept->id, $free->id])->call('deleteSelected');
        Livewire::test(Table::class)->set('status', 'eliminados')->set('selected', [$trashed->id])->call('restoreSelected');

        $this->assertNotSoftDeleted($kept);
        $this->assertSoftDeleted($free);
        $this->assertSoftDeleted($trashed);
    }

    public function test_deleted_users_are_only_listed_when_asked_for(): void
    {
        $this->actingAs($this->createAdmin());
        User::factory()->create(['username' => 'sigue.aqui']);
        User::factory()->create(['username' => 'ya.no.esta'])->delete();

        Livewire::test(Table::class)
            ->assertSee('sigue.aqui')
            ->assertDontSee('ya.no.esta')
            ->set('status', 'eliminados')
            ->assertDontSee('sigue.aqui')
            ->assertSee('ya.no.esta')
            ->set('status', 'todos')
            ->assertSee('sigue.aqui')
            ->assertSee('ya.no.esta');
    }

    /** «Eliminados» solo existe para quien puede restaurar. */
    public function test_the_delete_dialog_only_promises_what_that_user_can_do(): void
    {
        $user = User::factory()->create();
        $says = fn (string $text): Closure => fn (string $event, array $params): bool => str_contains((string) json_encode($params, JSON_UNESCAPED_UNICODE), $text);

        $this->actingAs($this->createAdmin());
        Livewire::test(Table::class)->call('confirmDelete', $user->id)
            ->assertDispatched('ts-ui:dialog', $says('se puede restaurar'));

        $deleter = $this->createUser();
        $deleter->givePermissionTo(['access.users.view', 'access.users.delete']);
        $this->actingAs($deleter);
        Livewire::test(Table::class)->call('confirmDelete', $user->id)
            ->assertDispatched('ts-ui:dialog', $says('alguien con permiso para restaurar'));
    }

    /** `$status` llega del navegador: el selector escondido no es una defensa. */
    public function test_without_the_restore_permission_deleted_users_stay_hidden(): void
    {
        $reader = $this->createUser();
        $reader->givePermissionTo(Permission::findByName('access.users.view'));
        $this->actingAs($reader);
        User::factory()->create(['username' => 'ya.no.esta'])->delete();

        Livewire::test(Table::class)
            ->assertDontSee(__('platform::table.status.trashed'))
            ->set('status', 'eliminados')
            ->assertDontSee('ya.no.esta');
    }

    public function test_switching_what_is_listed_goes_back_to_the_first_page(): void
    {
        $this->actingAs($this->createAdmin());
        User::factory()->count(26)->create();

        Livewire::test(Table::class)
            ->call('setPage', 2, 'users-page')
            ->set('status', 'todos')
            ->assertSet('paginators.users-page', 1);
    }
}

/** Una regla por registro, como la de una factura pagada que ya no se elimina. */
class PolicyWithLock
{
    public function delete(User $actor, User $user): bool
    {
        return ! str_starts_with($user->username, 'con.candado');
    }

    public function restore(User $actor, User $user): bool
    {
        return ! str_starts_with($user->username, 'con.candado');
    }
}
