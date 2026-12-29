<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Form;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** La ficha separa lo que da el rol de lo que la persona tiene aparte (ZBLP-77). */
class FichaConAdicionalesTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRoles();
        Role::create(['name' => 'asesor', 'display_name' => 'Asesor'])->givePermissionTo('access.users.view');
        Role::create(['name' => 'auxiliar', 'display_name' => 'Auxiliar administrativo'])
            ->givePermissionTo('access.users.view', 'access.users.create', 'access.roles.view');
        $this->ana = User::factory()->create(['username' => 'ana_ruiz'])->assignRole('asesor');
    }

    public function test_what_the_role_gives_is_shown_but_not_offered(): void
    {
        $this->ana->givePermissionTo('access.users.create');

        $this->form()
            ->assertSet('permissionList', ['access.users.create'])
            ->assertSeeHtml('wire:key="celda-accessuserscreate"')
            ->assertSeeHtml('wire:key="celda-accessusersview-rol"')
            ->assertSee(__('access::roles.matrix.from_role', ['role' => 'Asesor']));
    }

    public function test_the_permissions_of_another_role_are_lent_until_a_day(): void
    {
        $until = today()->addWeek()->toDateString();

        $this->form()
            ->set('lendRole', 'auxiliar')
            ->set('lendUntil', $until)
            ->call('lendFromRole')
            ->assertHasNoErrors()
            // Ver usuarios ya se lo da su rol.
            ->assertSet('permissionList', ['access.users.create', 'access.roles.view'])
            ->call('save')
            ->assertHasNoErrors();

        $ana = $this->ana->fresh();
        $this->assertSame(['asesor'], $ana?->getRoleNames()->all());
        $this->assertSame([$until, $until], $ana->permissions->map(fn (Permission $own): string => $own->pivot->expires_on)->all());
        $this->assertTrue($ana->can('access.users.create'));
    }

    public function test_the_day_can_be_changed_or_removed(): void
    {
        $this->ana->permissions()->attach(Permission::findByName('access.users.create'), ['expires_on' => today()->addDay()->toDateString()]);

        $this->form()
            ->assertSet('expirations', ['access:users:create' => today()->addDay()->toDateString()])
            ->set('expirations', ['access:users:create' => ''])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($this->ana->fresh()?->permissions->sole()->pivot->expires_on);
    }

    public function test_a_day_that_already_passed_is_refused_where_it_was_written(): void
    {
        $this->form()
            ->set('permissionList', ['access.users.create'])
            ->set('expirations', ['access:users:create' => today()->subDay()->toDateString()])
            ->set('section', 'identity')
            ->call('save')
            ->assertHasErrors('expirations.access:users:create')
            ->assertSet('section', 'access');

        $this->assertCount(0, $this->ana->fresh()->permissions ?? []);
    }

    /** Cambiar de puesto no le quita la ayuda que da. */
    public function test_a_new_role_keeps_the_extra_permissions(): void
    {
        $this->ana->givePermissionTo('access.users.create');
        Role::create(['name' => 'bodega', 'display_name' => 'Bodega'])->givePermissionTo('access.roles.view');

        $this->form()->set('form.role', 'bodega')->call('save')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['access.roles.view', 'access.users.create'],
            $this->ana->fresh()?->getAllPermissions()->pluck('name')->all(),
        );
    }

    /** Un cambio en el rol no toca lo suyo, ni guardando la ficha en medio. */
    public function test_what_was_given_to_a_person_stays_when_their_role_gives_it_too(): void
    {
        $until = today()->addWeek()->toDateString();
        $giver = $this->createAdmin();
        $this->ana->permissions()->attach(Permission::findByName('access.users.create'), ['expires_on' => $until, 'granted_by' => $giver->id, 'granted_at' => now()->subYear()]);
        $asesor = Role::findByName('asesor')->givePermissionTo('access.users.create');

        $this->form()
            ->assertSee(__('access::users.form.no_date_but', ['date' => today()->addWeek()->isoFormat('LL')]))
            ->set('form.first_name', 'Ana María')
            ->call('save')
            ->assertHasNoErrors();
        $asesor->revokePermissionTo('access.users.create');

        $own = $this->ana->fresh()?->permissions->sole();
        $this->assertSame('access.users.create', $own?->name);
        $this->assertSame([$until, $giver->id], [$own->pivot->expires_on, $own->pivot->granted_by]);
    }

    public function test_going_to_another_role_and_back_keeps_what_was_theirs(): void
    {
        $this->ana->givePermissionTo('access.users.create');

        $this->form()->set('form.role', 'auxiliar')->call('save')->assertHasNoErrors();
        $this->form()->set('form.role', 'asesor')->call('save')->assertHasNoErrors();

        $this->assertTrue($this->ana->fresh()?->can('access.users.create'));
        $this->assertFalse($this->ana->fresh()?->can('access.roles.view'));
    }

    public function test_what_the_role_gives_too_can_be_taken_away_by_hand(): void
    {
        $this->ana->givePermissionTo('access.users.create');
        Role::findByName('asesor')->givePermissionTo('access.users.create');

        $this->form()->call('removeExtra', 'access.users.create')->call('save')->assertHasNoErrors();

        $this->assertCount(0, $this->ana->fresh()->permissions ?? []);
        $this->assertTrue($this->ana->fresh()?->can('access.users.create'));
    }

    /** El rol lo da siempre: ponerle fecha a lo asignado no se lo quitaría a nadie. */
    public function test_what_the_role_gives_takes_no_date_until_the_role_changes_back(): void
    {
        $this->ana->givePermissionTo('access.users.create');
        $until = today()->addWeek()->toDateString();

        $form = $this->form()
            ->assertSeeHtml('wire:model.live="expirations.access:users:create"')
            ->set('expirations', ['access:users:create' => $until])
            ->set('form.role', 'auxiliar')
            ->assertDontSeeHtml('wire:model.live="expirations.access:users:create"')
            ->assertSee(__('access::users.form.no_date'));
        $this->assertSame(['access.users.create' => null], $form->instance()->extras());

        $form->set('form.role', 'asesor')->assertSeeHtml('wire:model.live="expirations.access:users:create"');
        $this->assertSame(['access.users.create' => $until], $form->instance()->extras());
    }

    /** Lo que se dio hasta un día termina ese día, aunque hoy el rol también lo dé. */
    public function test_a_date_it_already_had_is_kept_and_shown(): void
    {
        $until = today()->addWeek();
        $this->ana->permissions()->attach(Permission::findByName('access.users.create'), ['expires_on' => $until->toDateString()]);

        $this->form()
            ->set('form.role', 'auxiliar')
            ->assertSee(__('access::users.form.no_date_but', ['date' => $until->isoFormat('LL')]))
            ->set('expirations', ['access:users:create' => 'no es una fecha'])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($until->toDateString(), $this->ana->fresh()?->permissions->first()?->getRelationValue('pivot')->expires_on);
    }

    /** Marcarlo y luego elegir un rol que ya lo trae no lo vuelve suyo. */
    public function test_what_the_new_role_gives_is_not_added_apart(): void
    {
        $this->form()->set('permissionList', ['access.users.create'])->set('form.role', 'auxiliar')->call('save')->assertHasNoErrors();

        $this->assertCount(0, $this->ana->fresh()->permissions ?? []);
    }

    /** Sin esto, apagar la fila diría que le quitó algo que el rol le sigue dando. */
    public function test_a_master_checkbox_leaves_the_role_alone(): void
    {
        $form = $this->form()->call('toggleModule', 'usuarios');
        $this->assertNotContains('access.users.view', $form->get('permissionList'));
        $this->assertSame('all', $form->instance()->moduleState('usuarios'));

        $form->call('toggleModule', 'usuarios')->assertSet('permissionList', []);
        $this->assertSame('some', $form->instance()->moduleState('usuarios'));
    }

    /** Lo que el actor no puede repartir se queda fuera, en vez de fallar al guardar. */
    public function test_lending_a_role_skips_what_the_actor_cannot_give(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo('access.users.view', 'access.users.update', 'access.users.create');

        $this->form($actor)->set('lendRole', 'auxiliar')->call('lendFromRole')
            ->assertSet('permissionList', ['access.users.create'])
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_someone_helping_for_a_week_cannot_hand_it_out(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo('access.users.view', 'access.users.update');
        $actor->permissions()->attach(Permission::findByName('access.users.create'), ['expires_on' => today()->addWeek()->toDateString()]);

        $this->form($actor)->set('permissionList', ['access.users.create'])->call('save')->assertHasErrors('permissionList.0');
    }

    /** Varias llamadas en una petición: se guarda lo que se validó, no lo de antes. */
    public function test_what_is_saved_is_what_was_validated(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo('access.users.view', 'access.users.update');

        $this->form($actor)->update(
            calls: [
                ['method' => 'extrasChanged', 'params' => [], 'path' => ''],
                ['method' => 'removeExtra', 'params' => ['platform.settings.manage'], 'path' => ''],
                ['method' => 'save', 'params' => [], 'path' => ''],
            ],
            updates: ['permissionList' => ['platform.settings.manage']],
        );

        $this->assertFalse($this->ana->fresh()?->can('platform.settings.manage'));
    }

    private function form(?User $actor = null): Testable
    {
        return Livewire::actingAs($actor ?? $this->createAdmin())->test(Form::class, ['record' => $this->ana->fresh(), 'section' => 'access']);
    }
}
