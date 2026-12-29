<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * El rol da su lista en vivo; lo que una persona tiene aparte va en sus permisos
 * directos, con quién se lo dio y hasta cuándo (ZBLP-77).
 */
class PermisosAdicionalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
    }

    /** Las tres preguntas que hace el sistema dicen lo mismo, y sin tarea que limpie. */
    public function test_an_expired_permission_stops_counting_everywhere(): void
    {
        $user = $this->advisorWith('access.users.create', today()->toDateString());

        $this->assertAccess(true, $user, 'access.users.create');

        $this->travel(1)->days();

        $this->assertAccess(false, $user, 'access.users.create');
        $this->assertAccess(true, $user, 'access.users.view');
    }

    /** La fila vencida sigue ahí, y su llave chocaría con la nueva. */
    public function test_an_expired_permission_can_be_given_again(): void
    {
        $user = $this->advisorWith('access.users.create', today()->subDay()->toDateString());

        $user->fresh()?->givePermissionTo('access.users.create');

        $this->assertAccess(true, $user, 'access.users.create');
    }

    public function test_only_what_the_role_does_not_give_is_extra(): void
    {
        $user = $this->advisorWith('access.users.create');
        $user->givePermissionTo('access.users.view');

        $this->assertSame(['access.users.create'], $user->fresh()?->extraPermissions->pluck('name')->all());
        $this->assertSame(1, (int) User::withCount('extraPermissions')->findOrFail($user->id)->extra_permissions_count);
    }

    /** Sin esto, alguien de apoyo por una semana repartiría su acceso para siempre. */
    public function test_a_borrowed_permission_cannot_be_handed_out(): void
    {
        $user = $this->advisorWith('access.users.create', today()->addWeek()->toDateString());
        $user->givePermissionTo('access.users.delete');
        $user = $user->fresh();

        $this->assertTrue($user->can('access.users.create'));
        $this->assertFalse($user->canGrant('access.users.create'));
        $this->assertTrue($user->canGrant('access.users.delete'));
        $this->assertTrue($user->canGrant('access.users.view'));
        $this->assertFalse($user->canGrant('access.roles.view'));
    }

    /** Antes, guardar a alguien le copiaba los permisos de su rol. */
    public function test_the_copies_are_dropped_and_nobody_gains_or_loses(): void
    {
        $user = $this->advisorWith('access.users.create');
        $user->givePermissionTo('access.users.view');
        $loose = User::factory()->create()->givePermissionTo('access.users.view');
        // Desde la ficha queda la fecha: se le dio a propósito, aunque su rol lo repita.
        $given = User::factory()->create()->assignRole('asesor');
        $given->permissions()->attach(Permission::findByName('access.users.view'), ['granted_at' => now()]);
        $before = $user->fresh()?->getAllPermissions()->pluck('name')->all();

        $this->artisan('access:drop-copied-permissions --dry-run')->expectsOutputToContain('1 permisos');
        $this->assertDatabaseCount('model_has_permissions', 4);

        $this->artisan('access:drop-copied-permissions')->assertSuccessful();

        $this->assertEqualsCanonicalizing($before, $user->fresh()?->getAllPermissions()->pluck('name')->all());
        $this->assertTrue($loose->fresh()?->can('access.users.view'));
        $this->assertCount(1, $given->fresh()->permissions ?? []);
        $this->assertSame(
            ['access.users.create', 'access.users.view', 'access.users.view'],
            DB::table('model_has_permissions')->join('permissions', 'permissions.id', '=', 'permission_id')->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_the_listing_finds_who_has_more_than_their_role(): void
    {
        $this->actingAs($this->createAdmin());
        $soon = $this->advisorWith('access.users.create', today()->addDays(7)->toDateString());
        $always = User::factory()->create()->givePermissionTo('access.users.create');
        $later = User::factory()->create();
        $later->permissions()->attach(Permission::findByName('access.users.create'), ['expires_on' => today()->addDays(8)->toDateString()]);
        $none = User::factory()->create()->assignRole('asesor');
        // Ya se lo da su rol: aunque lo tenga aparte, no es de más.
        $same = User::factory()->create()->assignRole('asesor')->givePermissionTo('access.users.view');

        $listed = fn (string $filter): array => Livewire::test(Table::class)->set('filterExtras', $filter)->viewData('users')->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$soon->id, $always->id, $later->id], $listed('con'));
        $this->assertSame([$soon->id], $listed('vencen'));
        $this->assertEqualsCanonicalizing([$none->id, $same->id], $listed('sin'));
    }

    private function advisorWith(string $permission, ?string $until = null): User
    {
        $role = Role::create(['name' => 'asesor', 'display_name' => 'Asesor'])->givePermissionTo('access.users.view');
        $user = User::factory()->create()->assignRole($role);
        $user->permissions()->attach(Permission::findByName($permission), ['expires_on' => $until]);

        return $user;
    }

    private function assertAccess(bool $expected, User $user, string $permission): void
    {
        $user = User::findOrFail($user->id);

        $this->assertSame($expected, $user->can($permission));
        $this->assertSame($expected, $user->getAllPermissions()->contains('name', $permission));
        $this->assertSame($expected, User::permission($permission)->whereKey($user->id)->exists());
    }
}
