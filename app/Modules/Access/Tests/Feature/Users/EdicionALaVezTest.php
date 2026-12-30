<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Actions\SaveRole;
use App\Modules\Access\Actions\SaveUser;
use App\Modules\Access\Data\RoleData;
use App\Modules\Access\Data\UserData;
use App\Modules\Access\Events\RecordSaved;
use App\Modules\Access\Exceptions\RecordChangedException;
use App\Modules\Access\Livewire\Roles\Form as RoleForm;
use App\Modules\Access\Livewire\Users\Form as UserForm;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Access\Services\RecordSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Dos personas en la misma ficha (ZBLP-82): lo de una no borra lo de la otra, y si las
 * dos cambiaron lo mismo se pregunta cuál se queda.
 *
 * Quien mira la pantalla es Marta. Rosa guarda mientras Marta la tiene abierta.
 */
class EdicionALaVezTest extends TestCase
{
    use RefreshDatabase;

    private User $marta;

    private User $rosa;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Event::fake([RecordSaved::class]);

        [$this->marta, $this->rosa] = [$this->createAdmin(), $this->createAdmin()];
        $this->rosa->profile()->update(['first_name' => 'Rosa', 'last_name' => 'Medina']);
        $this->ana = User::factory()->create(['username' => 'ana_ruiz', 'email' => 'ana@example.com']);
        $this->ana->profile()->update(['first_name' => 'Ana', 'last_name' => 'Ruiz']);
    }

    public function test_each_one_keeps_what_they_changed(): void
    {
        $form = $this->open();
        $this->rosaSaves(['email' => 'rosa-puso@example.com', 'permissions' => ['access.users.view' => null]]);

        $form->set('form.first_name', 'Anabel')->set('permissionList', ['access.roles.view'])->call('save')
            ->assertHasNoErrors()->assertSet('clash', null)->assertRedirect();

        $ana = $this->ana->fresh(['profile', 'permissions']);
        $this->assertSame(['rosa-puso@example.com', 'Anabel'], [$ana?->email, $ana?->profile?->first_name]);
        $this->assertEqualsCanonicalizing(['access.users.view', 'access.roles.view'], $ana?->permissions->pluck('name')->all());
    }

    public function test_the_same_field_is_asked_about_and_nothing_is_saved(): void
    {
        $form = $this->open();
        $this->rosaSaves(['email' => 'rosa-puso@example.com']);

        $form->set('form.first_name', 'Anabel')->set('form.email', 'marta-puso@example.com')->call('save')
            ->assertNoRedirect()
            ->assertSee(__('access::editing.clash.title', ['name' => 'Rosa Medina', 'field' => __('access::editing.fields.email')]))
            ->assertSee('rosa-puso@example.com')
            ->assertSee('marta-puso@example.com')
            ->assertSee(__('access::editing.clash.before', ['value' => 'ana@example.com']));

        $this->assertSame(['rosa-puso@example.com', 'Ana'], [$this->ana->fresh()?->email, $this->ana->fresh()?->profile?->first_name]);
    }

    public function test_keeping_mine_saves_over_theirs(): void
    {
        $this->clash()->call('keepMine')->assertRedirect();

        $this->assertSame('marta-puso@example.com', $this->ana->fresh()?->email);
        $this->assertSame('Anabel', $this->ana->fresh()?->profile?->first_name);
    }

    public function test_leaving_theirs_still_saves_the_rest_of_mine(): void
    {
        $this->clash()->call('takeTheirs')->assertRedirect();

        $this->assertSame('rosa-puso@example.com', $this->ana->fresh()?->email);
        $this->assertSame('Anabel', $this->ana->fresh()?->profile?->first_name);
    }

    public function test_leaving_theirs_with_nothing_else_of_mine_saves_nothing(): void
    {
        $form = $this->open();
        $this->rosaSaves(['email' => 'rosa-puso@example.com']);

        $form->set('form.email', 'marta-puso@example.com')->call('save')->call('takeTheirs')
            ->assertNoRedirect()->assertSet('clash', null)->assertSet('form.email', 'rosa-puso@example.com');
        Event::assertDispatchedTimes(RecordSaved::class, 1);
    }

    public function test_going_back_to_the_form_asks_again_when_saving(): void
    {
        $this->clash()->call('keepEditing')->assertSet('clash', null)->assertSet('form.email', 'marta-puso@example.com')
            ->call('save')->assertNoRedirect()->assertNotSet('clash', null);
    }

    public function test_what_is_saved_with_the_question_open_is_asked_too(): void
    {
        $form = $this->clash();
        $this->rosaSaves(['email' => 'rosa-otra-vez@example.com']);

        $form->call('keepMine')->assertNoRedirect()->assertSee('rosa-otra-vez@example.com');
    }

    public function test_the_end_date_of_the_same_permission_is_asked(): void
    {
        $form = $this->open();
        $this->rosaSaves(['permissions' => ['access.users.view' => null]]);

        $form->set('permissionList', ['access.users.view'])
            ->set('expirations', ['access:users:view' => today()->addWeek()->toDateString()])->call('save')
            ->assertNoRedirect()->assertSee(__('access::editing.values.no_expiry'))
            ->call('keepMine')->assertRedirect();

        $this->assertSame(today()->addWeek()->toDateString(), $this->ana->fresh()?->permissions->first()?->getRelationValue('pivot')->expires_on);
    }

    /** Lo que cambió por otro camino no se le achaca a quien guardó antes ese campo. */
    public function test_it_does_not_blame_who_did_not_do_it(): void
    {
        $form = $this->open();
        $this->rosaSaves(['email' => 'rosa-puso@example.com']);
        $this->ana->fresh()?->update(['email' => 'otro-camino@example.com']);

        $form->set('form.email', 'marta-puso@example.com')->call('save')
            ->assertSee('otro-camino@example.com')->assertSee(__('access::editing.someone'))->assertDontSee('Rosa Medina');
    }

    public function test_it_brings_what_is_new_without_losing_mine(): void
    {
        $form = $this->open();
        $this->rosaSaves(['email' => 'rosa-puso@example.com', 'last_name' => 'Ruiz Peña']);

        $form->set('form.first_name', 'Anabel')->set('form.email', 'marta-puso@example.com')->call('bringChanges')
            ->assertSet('form.last_name', 'Ruiz Peña')
            ->assertSet('form.first_name', 'Anabel')
            ->assertSet('form.email', 'marta-puso@example.com')
            ->call('save')->assertNoRedirect()->assertSee('rosa-puso@example.com');
    }

    /** Rosa le da a Ana algo que Marta no puede repartir: Marta ya no guarda. */
    public function test_a_change_that_puts_it_beyond_reach_stops_the_save(): void
    {
        Role::create(['name' => 'supervisor'])->givePermissionTo('access.users.view', 'access.users.update');
        $this->marta->syncRoles('supervisor');
        $form = $this->open();
        $this->rosaSaves(['permissions' => ['platform.settings.manage' => null]]);

        $form->set('form.first_name', 'Anabel')->call('save')->assertNoRedirect()->assertSee(__('access::users.form.beyond'));
        $this->assertSame('Ana', $this->ana->fresh()?->profile?->first_name);
    }

    /** Lo que da el rol no lleva vencimiento: a Marta se le dice que su fecha no va. */
    public function test_an_end_date_the_new_role_leaves_out_is_said_before_saving(): void
    {
        Role::create(['name' => 'ventas', 'display_name' => 'Ventas'])->givePermissionTo('access.users.view');
        $this->rosaSaves(['permissions' => ['access.users.view' => null]]);
        $form = $this->open();
        $this->rosaSaves(['role' => 'ventas', 'permissions' => ['access.users.view' => null]]);

        $form->set('expirations.access:users:view', today()->addWeek()->toDateString())->call('save')
            ->assertNoRedirect()->assertSet('clash', null)->assertSet('section', 'access')->assertSet('form.role', 'ventas')
            ->assertDispatched('ts-ui:toast', fn (string $event, array $params): bool => str_contains(
                (string) json_encode($params, JSON_UNESCAPED_UNICODE), PermissionCatalog::label('access.users.view'),
            ))
            ->call('save')->assertRedirect();
    }

    /** Aquí no cambió la ficha, sino el rol que tiene, y además Rosa guardó otra cosa. */
    public function test_a_permission_the_role_starts_giving_is_said_before_saving(): void
    {
        $role = Role::create(['name' => 'ventas', 'display_name' => 'Ventas']);
        $this->rosaSaves(['role' => 'ventas']);
        $form = $this->open()->set('permissionList', ['access.users.view', 'access.roles.view']);
        $role->givePermissionTo('access.users.view');
        $this->rosaSaves(['role' => 'ventas', 'last_name' => 'Ruiz Peña']);

        $form->call('save')->assertNoRedirect()->assertSet('section', 'access')->call('save')->assertRedirect();

        $this->assertSame(['access.roles.view'], $this->ana->fresh()?->permissions->pluck('name')->all());
    }

    /** Elegir uno mismo ese rol ya lo dice en la ficha: no se pregunta otra vez. */
    public function test_choosing_the_role_oneself_saves_at_once(): void
    {
        Role::create(['name' => 'ventas', 'display_name' => 'Ventas'])->givePermissionTo('access.users.view');

        $this->open()->set('permissionList', ['access.users.view'])->set('form.role', 'ventas')->call('save')->assertRedirect();
    }

    public function test_a_role_joins_what_each_one_changed(): void
    {
        $role = Role::create(['name' => 'ventas', 'display_name' => 'Ventas'])->givePermissionTo('access.users.view');
        $form = Livewire::actingAs($this->marta)->test(RoleForm::class, ['record' => $role]);
        app(SaveRole::class)->handle($this->rosa, new RoleData('ventas', 'Ventas', ['access.users.view', 'access.roles.view']), $role->fresh());

        $form->set('display_name', 'Ventas y cobranza')->call('save')->assertRedirect();

        $this->assertSame('Ventas y cobranza', $role->fresh()?->display_name);
        $this->assertTrue($role->fresh()?->hasPermissionTo('access.roles.view'));
    }

    public function test_the_name_of_a_role_is_asked(): void
    {
        $role = Role::create(['name' => 'ventas', 'display_name' => 'Ventas']);
        $form = Livewire::actingAs($this->marta)->test(RoleForm::class, ['record' => $role]);
        app(SaveRole::class)->handle($this->rosa, new RoleData('ventas', 'Ventas MX', []), $role->fresh());

        $form->set('display_name', 'Comercial')->call('save')->assertNoRedirect()->assertSee('Ventas MX')
            ->call('keepMine')->assertRedirect();
        $this->assertSame('Comercial', $role->fresh()?->display_name);
    }

    /** Entre comparar y escribir cabe otro guardado: la acción lo vuelve a mirar. */
    public function test_the_action_refuses_to_write_over_something_it_did_not_see(): void
    {
        $seen = RecordSnapshot::of($this->ana);
        $this->rosaSaves(['email' => 'rosa-puso@example.com']);
        $data = new UserData('ana_ruiz', 'marta-puso@example.com', 'Ana', 'Ruiz', true, null, null, []);

        $this->assertThrows(fn () => app(SaveUser::class)->handle($this->marta, $data, $this->ana->fresh(), $seen), RecordChangedException::class);
        $this->assertSame('rosa-puso@example.com', $this->ana->fresh()?->email);
    }

    private function open(): Testable
    {
        return Livewire::actingAs($this->marta)->test(UserForm::class, ['record' => $this->ana->fresh()]);
    }

    /** Con la pregunta abierta: ambas cambiaron el correo, y Marta también el nombre. */
    private function clash(): Testable
    {
        $form = $this->open();
        $this->rosaSaves(['email' => 'rosa-puso@example.com']);

        return $form->set('form.first_name', 'Anabel')->set('form.email', 'marta-puso@example.com')->call('save')->assertNotSet('clash', null);
    }

    /** @param  array<string, mixed>  $changes */
    private function rosaSaves(array $changes): void
    {
        app(SaveUser::class)->handle($this->rosa, new UserData(...[
            'username' => 'ana_ruiz', 'email' => 'ana@example.com', 'first_name' => 'Ana', 'last_name' => 'Ruiz',
            'is_active' => true, 'password' => null, 'role' => null, 'permissions' => [], ...$changes,
        ]), $this->ana->fresh());
    }
}
