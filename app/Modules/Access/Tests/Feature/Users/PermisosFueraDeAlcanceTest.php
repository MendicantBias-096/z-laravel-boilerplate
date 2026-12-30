<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Actions\SaveRole;
use App\Modules\Access\Actions\SaveUser;
use App\Modules\Access\Data\RoleData;
use App\Modules\Access\Data\UserData;
use App\Modules\Access\Livewire\Roles\Form as RoleForm;
use App\Modules\Access\Livewire\Users\Form as UserForm;
use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Services\PermissionCatalog;
use DOMDocument;
use DOMXPath;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Nadie asigna ni quita lo que no puede repartir, y la pantalla lo dice (ZBLP-81).
 *
 * Marta supervisa: edita usuarios y roles, y no tiene la configuración.
 */
class PermisosFueraDeAlcanceTest extends TestCase
{
    use RefreshDatabase;

    private const string BEYOND = 'platform.settings.manage';

    private User $marta;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRoles();
        Role::create(['name' => 'supervisor', 'display_name' => 'Supervisor'])
            ->givePermissionTo('access.users.view', 'access.users.update', 'access.roles.view', 'access.roles.update');
        $this->marta = User::factory()->create()->assignRole('supervisor');
        $this->ana = User::factory()->create(['username' => 'ana_ruiz', 'email' => 'ana@example.com']);
        $this->ana->profile()->update(['first_name' => 'Ana', 'last_name' => 'Ruiz']);
    }

    public function test_the_record_says_why_it_cannot_be_saved(): void
    {
        $this->ana->givePermissionTo(self::BEYOND);

        Livewire::actingAs($this->marta)->test(UserForm::class, ['record' => $this->ana])
            ->assertSee(__('access::users.form.beyond'))
            ->assertSee(PermissionCatalog::label(self::BEYOND))
            ->set('form.email', 'otro@example.com')
            ->call('save')
            ->assertNoRedirect();

        $this->assertSame('ana@example.com', $this->ana->fresh()?->email);
    }

    public function test_someone_within_reach_is_saved_as_always(): void
    {
        $this->ana->givePermissionTo('access.users.view');

        Livewire::actingAs($this->marta)->test(UserForm::class, ['record' => $this->ana])
            ->assertDontSee(__('access::users.form.beyond'))
            ->set('form.email', 'otro@example.com')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('otro@example.com', $this->ana->fresh()?->email);
    }

    /** Quitarle el rol a un administrador también es repartir permisos. */
    public function test_what_one_cannot_give_one_cannot_take_away(): void
    {
        $admin = $this->createAdmin();
        $this->ana->givePermissionTo(self::BEYOND);

        Livewire::actingAs($this->marta)->test(UserForm::class, ['record' => $this->ana])->call('removeExtra', self::BEYOND)->call('save');
        Livewire::actingAs($this->marta)->test(UserForm::class, ['record' => $admin])->set('form.role', 'user')->call('save');

        $this->assertTrue($this->ana->fresh()?->can(self::BEYOND));
        $this->assertTrue($admin->fresh()?->hasRole('admin'));
    }

    /** Lo que se tiene unos días se usa, pero no se reparte. */
    public function test_a_permission_with_an_end_date_does_not_open_the_record(): void
    {
        $this->ana->givePermissionTo(self::BEYOND);
        $this->marta->permissions()->attach(Permission::findByName(self::BEYOND), ['expires_on' => today()->addWeek()->toDateString()]);

        Livewire::actingAs($this->marta->fresh())->test(UserForm::class, ['record' => $this->ana])
            ->assertSee(__('access::users.form.beyond'));
    }

    public function test_the_matrix_does_not_offer_what_cannot_be_given(): void
    {
        $form = Livewire::actingAs($this->marta)->test(UserForm::class, ['record' => $this->ana, 'section' => 'access'])
            ->assertSee(__('access::roles.matrix.beyond'))
            ->call('toggleModule', 'usuarios')
            ->assertSet('permissionList', ['access.users.view', 'access.users.update']);

        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$form->html(), LIBXML_NOERROR);
        $isDisabled = fn (string $permission): bool => new DOMXPath($dom)->query("//input[@value='{$permission}'][@disabled]")->length === 1;

        $this->assertTrue($isDisabled(self::BEYOND));
        $this->assertTrue($isDisabled('access.users.delete'));
        $this->assertFalse($isDisabled('access.users.view'));
    }

    /** Si llega de todos modos, el motivo se lee. */
    public function test_the_error_is_shown_next_to_the_permissions(): void
    {
        $expected = __('validation.grant_beyond_own', ['permission' => PermissionCatalog::label(self::BEYOND)]);

        Livewire::actingAs($this->marta)->test(UserForm::class, ['record' => $this->ana])
            ->set('permissionList', [self::BEYOND])->call('save')->assertSee($expected);
        Livewire::actingAs($this->marta)->test(RoleForm::class, ['record' => Role::create(['name' => 'ventas'])])
            ->set('permissionList', [self::BEYOND])->call('save')->assertSee($expected);
    }

    public function test_a_role_beyond_reach_is_shown_but_not_saved(): void
    {
        $role = Role::create(['name' => 'gerente', 'display_name' => 'Gerente'])->givePermissionTo(self::BEYOND);

        Livewire::actingAs($this->marta)->test(RoleForm::class, ['record' => $role])
            ->assertSee(__('access::roles.form.beyond'))
            ->set('permissionList', [])
            ->call('save')
            ->assertNoRedirect();

        $this->assertTrue($role->fresh()?->hasPermissionTo(self::BEYOND));
    }

    public function test_changing_the_role_of_several_stops_and_names_who(): void
    {
        $admin = $this->createAdmin();
        $admin->profile()->update(['first_name' => 'Rosa', 'last_name' => 'Medina']);

        Livewire::actingAs($this->marta)->test(Table::class)
            ->set('selected', [(string) $this->ana->id, (string) $admin->id])
            ->set('bulkRole', 'supervisor')
            ->call('changeRoleSelected')
            ->assertHasErrors('bulkRole')
            ->assertSee('Rosa Medina')
            ->assertNotDispatched('bulk-done');

        $this->assertTrue($admin->fresh()?->hasRole('admin'));
        $this->assertFalse($this->ana->fresh()?->hasRole('supervisor'));
    }

    /** Desactivarla la deja fuera igual que quitarle los permisos. */
    public function test_activating_or_deactivating_several_stops_and_names_who(): void
    {
        $admin = $this->createAdmin();
        $admin->profile()->update(['first_name' => 'Rosa', 'last_name' => 'Medina']);

        Livewire::actingAs($this->marta)->test(Table::class)
            ->set('selected', [(string) $this->ana->id, (string) $admin->id])
            ->call('deactivateSelected')
            ->assertDispatched('ts-ui:toast', fn (string $event, array $params): bool => str_contains((string) json_encode($params), 'Rosa Medina'))
            ->assertNotDispatched('bulk-done')
            ->set('selected', [(string) $this->ana->id])
            ->call('deactivateSelected')
            ->assertDispatched('bulk-done');

        $this->assertTrue($admin->fresh()?->is_active);
        $this->assertFalse($this->ana->fresh()?->is_active);
    }

    /** La pantalla avisa; la puerta está aquí. */
    public function test_the_actions_refuse_it_too(): void
    {
        $this->ana->givePermissionTo(self::BEYOND);
        $role = Role::create(['name' => 'gerente', 'display_name' => 'Gerente'])->givePermissionTo(self::BEYOND);
        $data = new UserData('ana', 'ana@example.com', 'Ana', 'Ruiz', true, null, null, []);

        $this->assertThrows(fn () => app(SaveUser::class)->handle($this->marta, $data, $this->ana), AuthorizationException::class);
        $this->assertThrows(fn () => app(SaveRole::class)->handle($this->marta, new RoleData('gerente', 'Gerente', []), $role), AuthorizationException::class);
    }
}
