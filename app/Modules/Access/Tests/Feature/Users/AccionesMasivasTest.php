<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Lo que se le hace a varios usuarios a la vez. El motor solo dice cuáles son:
 * el permiso, el alcance y el aviso son de esta tabla.
 */
class AccionesMasivasTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_status_changes_for_every_selected_user_and_leaves_a_trail(): void
    {
        // owen-it no audita desde la consola, y las pruebas corren en ella.
        config(['audit.console' => true]);
        $this->actingAs($this->createAdmin());
        [$first, $second, $other] = User::factory()->count(3)->create();

        Livewire::test(Table::class)
            ->set('selected', [(string) $first->id, (string) $second->id])
            ->call('deactivateSelected')
            ->assertSet('selected', []);

        $this->assertFalse($first->refresh()->is_active);
        $this->assertFalse($second->refresh()->is_active);
        $this->assertTrue($other->refresh()->is_active);
        $this->assertSame(2, Audit::query()->where('event', 'updated')->whereIn('auditable_id', [$first->id, $second->id])->count());

        Livewire::test(Table::class)->set('selected', [(string) $first->id])->call('activateSelected');

        $this->assertTrue($first->refresh()->is_active);
    }

    /** Quien administra recibe un aviso con la cuenta, no uno por usuario. */
    public function test_a_bulk_change_sends_a_single_notice(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);
        $users = User::factory()->count(3)->create();

        Livewire::test(Table::class)
            ->set('selected', $users->map(fn (User $user): string => (string) $user->id)->all())
            ->call('archiveSelected');

        $this->assertCount(1, $admin->notifications);
        $this->assertSame(trans_choice('access::notifications.user_archived_bulk', 3), $admin->notifications->sole()->data['message']);
    }

    /** Quien deja de ser administrador no se queda con lo que podía por serlo. */
    public function test_a_new_role_takes_away_what_the_old_one_gave(): void
    {
        $this->actingAs($this->createAdmin());
        $user = $this->createAdmin();

        Livewire::test(Table::class)
            ->set('selected', [(string) $user->id])
            ->set('bulkRole', 'user')
            ->call('changeRoleSelected')
            ->assertHasNoErrors()
            ->assertDispatched('bulk-done');

        $user = $user->fresh();
        $this->assertSame(['user'], $user?->getRoleNames()->all());
        $this->assertFalse($user->can('access.users.archive'));
    }

    /** Lo mismo que deja la ficha: lo que tiene aparte no era del rol anterior. */
    public function test_a_new_role_brings_its_permissions_and_keeps_the_extra_ones(): void
    {
        $this->actingAs($this->createAdmin());
        $user = $this->createUser()->givePermissionTo('access.users.view');
        Role::create(['name' => 'bodega'])->givePermissionTo('access.roles.view');

        Livewire::test(Table::class)
            ->set('selected', [(string) $user->id])
            ->set('bulkRole', 'bodega')
            ->call('changeRoleSelected');

        $this->assertEqualsCanonicalizing(
            ['access.roles.view', 'access.users.view'],
            $user->fresh()?->getAllPermissions()->pluck('name')->all(),
        );
    }

    /** Pasar por un rol que también lo da no lo vuelve del rol. */
    public function test_going_to_another_role_and_back_keeps_what_was_theirs(): void
    {
        $this->actingAs($this->createAdmin());
        $user = $this->createUser()->givePermissionTo('access.users.view');
        Role::create(['name' => 'auxiliar'])->givePermissionTo('access.users.view', 'access.roles.view');

        foreach (['auxiliar', 'user'] as $role) {
            Livewire::test(Table::class)->set('selected', [(string) $user->id])->set('bulkRole', $role)->call('changeRoleSelected');
        }

        $this->assertSame(['access.users.view'], $user->fresh()?->getAllPermissions()->pluck('name')->all());
    }

    /** Con dos o más, Laravel vigila las relaciones que se leen sin cargar. */
    public function test_the_role_changes_for_every_selected_user(): void
    {
        $this->actingAs($this->createAdmin());
        $users = collect([$this->createUser(), $this->createUser()]);

        Livewire::test(Table::class)
            ->set('selected', $users->map(fn (User $user): string => (string) $user->id)->all())
            ->set('bulkRole', 'admin')
            ->call('changeRoleSelected')
            ->assertDispatched('bulk-done');

        $users->each(fn (User $user) => $this->assertSame(['admin'], $user->fresh()?->getRoleNames()->all()));
    }

    public function test_a_role_without_a_label_shows_its_name(): void
    {
        $this->actingAs($this->createAdmin());
        Role::create(['name' => 'sin_rotulo']);

        Livewire::test(Table::class)
            ->assertViewHas('roles', fn (array $roles): bool => $roles['sin_rotulo'] === 'sin_rotulo')
            // La X de ese control limpia filtros, y el rol del panel no lo es.
            ->assertDontSeeHtml("clearFilter('bulkRole')");
    }

    public function test_a_row_changed_on_its_own_leaves_the_selection(): void
    {
        $this->actingAs($this->createAdmin());
        [$first, $second] = User::factory()->count(2)->create();

        Livewire::test(Table::class)
            ->set('selected', [(string) $first->id, (string) $second->id])
            ->call('archive', $first->id)
            ->assertSet('selected', [(string) $second->id])
            ->set('status', 'archivados')
            ->set('selected', [(string) $first->id])
            ->call('delete', $first->id)
            ->assertSet('selected', []);
    }

    /** En «Todos» se marcan de los dos lados: cada diálogo cuenta los suyos. */
    public function test_each_dialog_counts_only_the_users_it_will_change(): void
    {
        $this->actingAs($this->createAdmin());
        [$archived, $one, $two] = User::factory()->count(3)->create();
        $archived->archive();
        $says = fn (string $text): \Closure => fn (string $event, array $params): bool => str_contains((string) json_encode($params, JSON_UNESCAPED_UNICODE), $text);

        $table = Livewire::test(Table::class)
            ->set('status', 'todos')
            ->set('selected', [(string) $archived->id, (string) $one->id, (string) $two->id])
            ->assertSee(trans_choice('access::users.table.bulk.change_role_scope', 2));

        $table->call('confirmArchiveSelected')
            ->assertDispatched('ts-ui:dialog', $says(trans_choice('access::users.table.bulk.archive_title', 2)));
        $table->call('confirmDeleteSelected')
            ->assertDispatched('ts-ui:dialog', $says(trans_choice('access::users.table.bulk.delete_title', 1)));
    }

    public function test_nobody_hands_out_a_role_with_more_than_they_have(): void
    {
        $actor = $this->createUser();
        $actor->givePermissionTo('access.users.view', 'access.users.update');
        $this->actingAs($actor);
        $user = $this->createUser();

        Livewire::test(Table::class)
            ->set('selected', [(string) $user->id])
            ->set('bulkRole', 'admin')
            ->call('changeRoleSelected')
            ->assertHasErrors('bulkRole')
            ->assertNotDispatched('bulk-done');

        $this->assertSame(['user'], $user->fresh()?->getRoleNames()->all());
    }

    public function test_everything_that_matches_can_be_archived_restored_and_deleted(): void
    {
        $this->actingAs($this->createAdmin());
        $matching = User::factory()->count(30)->create(['is_active' => false]);
        $other = User::factory()->create();

        Livewire::test(Table::class)
            ->set('filterActive', 'inactivo')
            ->call('selectAllMatching')
            ->call('archiveSelected');

        $this->assertSame(30, User::query()->whereNotNull('archived_at')->count());
        $this->assertFalse($other->refresh()->isArchived());

        Livewire::test(Table::class)
            ->set('status', 'archivados')
            ->call('selectAllMatching')
            ->call('restoreSelected');

        $this->assertSame(0, User::query()->whereNotNull('archived_at')->count());

        $matching->each->archive();
        Livewire::test(Table::class)
            ->set('status', 'archivados')
            ->call('selectAllMatching')
            ->call('deleteSelected');

        $matching->each(fn (User $user) => $this->assertModelMissing($user));
        $this->assertModelExists($other);
    }

    /** @return array<string, array{string}> */
    public static function bulkActions(): array
    {
        return [
            'activar' => ['activateSelected'],
            'desactivar' => ['deactivateSelected'],
            'cambiar el rol' => ['changeRoleSelected'],
            'archivar' => ['archiveSelected'],
            'restaurar' => ['restoreSelected'],
            'eliminar' => ['deleteSelected'],
        ];
    }

    #[DataProvider('bulkActions')]
    public function test_a_bulk_action_asks_for_its_permission(string $action): void
    {
        $reader = $this->createUser();
        $reader->givePermissionTo('access.users.view');
        $this->actingAs($reader);

        Livewire::test(Table::class)
            ->set('selected', [(string) $this->createUser()->id])
            ->set('bulkRole', 'user')
            ->call($action)
            ->assertForbidden();
    }

    /** La selección llega del navegador: ni tu cuenta ni las protegidas entran. */
    #[DataProvider('bulkActions')]
    public function test_a_bulk_action_does_not_reach_what_the_table_hides(string $action): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);
        $protected = $this->createAdmin();
        $protected->forceFill([
            'is_protected' => true,
            'is_active' => false,
            // Restaurar y eliminar solo tienen algo que hacer con una archivada.
            'archived_at' => in_array($action, ['restoreSelected', 'deleteSelected'], true) ? now() : null,
        ])->save();
        $before = User::withTrashed()->whereKey([$admin->id, $protected->id])->orderBy('id')->get()->toArray();

        Livewire::test(Table::class)
            ->set('status', 'todos')
            ->set('selected', [(string) $admin->id, (string) $protected->id])
            ->set('bulkRole', 'user')
            ->call($action);

        $this->assertSame($before, User::withTrashed()->whereKey([$admin->id, $protected->id])->orderBy('id')->get()->toArray());
        $this->assertSame(['admin'], $admin->fresh()?->getRoleNames()->all());
        $this->assertSame(['admin'], $protected->fresh()?->getRoleNames()->all());
    }
}
