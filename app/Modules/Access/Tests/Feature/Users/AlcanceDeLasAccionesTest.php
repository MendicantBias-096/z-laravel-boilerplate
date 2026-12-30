<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserDeletedNotification;
use Illuminate\Database\Eloquent\Collection;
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

    public function test_a_user_cannot_archive_or_delete_themselves_from_the_payload(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        Livewire::test(Table::class)->call('archive', $admin->id);
        $this->assertFalse($admin->refresh()->isArchived());

        $admin->archive();
        Livewire::test(Table::class)->call('delete', $admin->id);
        $this->assertModelExists($admin);
    }

    public function test_a_protected_account_cannot_be_restored_from_the_payload(): void
    {
        $this->actingAs($this->createAdmin());
        $protected = User::factory()->create(['is_protected' => true]);
        $protected->archive();

        Livewire::test(Table::class)->call('restore', $protected->id);

        $this->assertTrue($protected->refresh()->isArchived());
    }

    public function test_a_listed_row_is_archived_restored_and_deleted(): void
    {
        $this->actingAs($this->createAdmin());
        $user = $this->createUser();

        Notification::fake();
        Livewire::test(Table::class)->call('archive', $user->id);
        $this->assertTrue($user->refresh()->isArchived());
        Notification::assertSentTimes(UserDeletedNotification::class, 1);

        Livewire::test(Table::class)->call('restore', $user->id);
        $this->assertFalse($user->refresh()->isArchived());

        // Solo desde «Archivados»: una vigente no se elimina de un paso.
        Livewire::test(Table::class)->call('delete', $user->id);
        $this->assertModelExists($user);

        Livewire::test(Table::class)->call('archive', $user->id)->call('delete', $user->id);
        $this->assertModelMissing($user);
        Notification::assertSentTimes(UserDeletedNotification::class, 3);
    }

    /** El permiso no basta si la Policy del modelo decide sobre ese registro (R39). */
    public function test_the_policy_has_the_last_word_on_each_record(): void
    {
        $this->actingAs($this->createAdmin());
        $kept = User::factory()->create(['username' => 'con.candado']);
        $free = User::factory()->create();
        $archived = User::factory()->create(['username' => 'con.candado.2']);
        $archived->archive();
        Gate::policy(User::class, PolicyWithLock::class);

        // Se dice al pedirlo, no después de confirmar. La Policy puede dar su motivo.
        foreach (['confirmArchive' => $kept, 'confirmRestore' => $archived, 'confirmDelete' => $archived] as $question => $user) {
            Livewire::test(Table::class)->call($question, $user->id)
                ->assertDispatched('ts-ui:toast', fn (string $event, array $params): bool => $params['description'] === __('platform::app.not_allowed'))
                ->assertNotDispatched('ts-ui:dialog');
        }
        Livewire::test(Table::class)->call('archive', $kept->id)->assertForbidden();
        Livewire::test(Table::class)->call('restore', $archived->id)->assertForbidden();
        Livewire::test(Table::class)->call('delete', $archived->id)->assertForbidden();
        Livewire::test(TableThatGoesOn::class)->set('selected', [$kept->id, $free->id])->call('archiveSelected');
        foreach (['restoreSelected', 'deleteSelected'] as $action) {
            Livewire::test(TableThatGoesOn::class)->set('status', 'archivados')->set('selected', [$archived->id])->call($action);
        }

        $this->assertFalse($kept->refresh()->isArchived());
        $this->assertTrue($free->refresh()->isArchived());
        $this->assertTrue($archived->refresh()->isArchived());
    }

    public function test_archived_users_are_only_listed_when_asked_for_and_deleted_ones_never(): void
    {
        $this->actingAs($this->createAdmin());
        User::factory()->create(['username' => 'sigue.aqui']);
        User::factory()->create(['username' => 'en.la.papelera'])->archive();
        User::factory()->create(['username' => 'ya.no.esta', 'archived_at' => now(), 'deleted_at' => now()]);

        Livewire::test(Table::class)
            ->assertSee('sigue.aqui')
            ->assertDontSee('en.la.papelera')
            ->assertDontSee('ya.no.esta')
            ->set('status', 'archivados')
            ->assertDontSee('sigue.aqui')
            ->assertSee('en.la.papelera')
            ->assertDontSee('ya.no.esta')
            ->set('status', 'todos')
            ->assertSee('sigue.aqui')
            ->assertSee('en.la.papelera')
            ->assertDontSee('ya.no.esta');
    }

    /** Quien solo puede eliminar también necesita ver lo archivado: de ahí se elimina. */
    public function test_each_permission_opens_its_own_actions(): void
    {
        $user = User::factory()->create();
        $user->archive();
        $deleter = $this->createUser();
        $deleter->givePermissionTo(['access.users.view', 'access.users.delete']);
        $this->actingAs($deleter);

        Livewire::test(Table::class)
            ->set('status', 'archivados')
            ->assertSeeHtml("confirmDelete({$user->id})")
            ->assertDontSeeHtml("confirmRestore({$user->id})")
            ->call('restore', $user->id)
            ->assertForbidden();

        $archiver = $this->createUser();
        $archiver->givePermissionTo(['access.users.view', 'access.users.archive']);
        $this->actingAs($archiver);

        Livewire::test(Table::class)
            ->set('status', 'archivados')
            ->assertSeeHtml("confirmRestore({$user->id})")
            ->assertDontSeeHtml("confirmDelete({$user->id})")
            ->call('delete', $user->id)
            ->assertForbidden();
    }

    /** `$status` llega del navegador: el selector escondido no es una defensa. */
    public function test_without_those_permissions_archived_users_stay_hidden(): void
    {
        $reader = $this->createUser();
        $reader->givePermissionTo(Permission::findByName('access.users.view'));
        $this->actingAs($reader);
        User::factory()->create(['username' => 'en.la.papelera'])->archive();

        Livewire::test(Table::class)
            ->assertDontSee(__('platform::table.status.archived'))
            ->set('status', 'archivados')
            ->assertDontSee('en.la.papelera');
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

/** Sin motivo para detenerse, la fila que la Policy niega se queda y las demás siguen. */
class TableThatGoesOn extends Table
{
    #[\Override]
    protected function refusedBySelection(string $ability, Collection $models): ?string
    {
        return null;
    }
}

/** Una regla por registro, como la de una factura pagada que ya no se elimina. */
class PolicyWithLock
{
    public function archive(User $actor, User $user): bool
    {
        return ! str_starts_with($user->username, 'con.candado');
    }

    public function delete(User $actor, User $user): bool
    {
        return ! str_starts_with($user->username, 'con.candado');
    }
}
