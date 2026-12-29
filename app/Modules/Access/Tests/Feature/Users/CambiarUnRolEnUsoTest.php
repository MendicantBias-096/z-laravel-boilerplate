<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Roles\Form;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Lo que se le quita a un rol lo pierde quien lo tiene: se avisa antes (ZBLP-77). */
class CambiarUnRolEnUsoTest extends TestCase
{
    use RefreshDatabase;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRoles();
        $this->role = Role::create(['name' => 'asesor', 'display_name' => 'Asesor'])
            ->givePermissionTo('access.users.view', 'access.users.create');
    }

    public function test_it_asks_first_and_says_how_many_people_lose_something(): void
    {
        $loses = User::factory()->create()->assignRole('asesor');
        // También se lo dieron aparte: no pierde nada.
        User::factory()->create()->assignRole('asesor')->givePermissionTo('access.users.create');

        $dialog = [];
        $form = $this->form()->set('permissionList', ['access.users.view'])->call('save')
            ->assertDispatched('ts-ui:dialog', function (string $event, array $params) use (&$dialog): bool {
                $dialog = $params;

                return $params['description'] === trans_choice('access::roles.form.losing', 1).' '.trans_choice('access::roles.form.keeping', 1);
            });
        $this->assertTrue($loses->fresh()?->can('access.users.create'));

        // Como lo llama el navegador: lo que traiga `params` va entero, en un argumento.
        ['method' => $method, 'params' => $argument] = $dialog['options']['confirm'];
        $form->call($method, $argument)->assertHasNoErrors()->assertRedirect(route('access.roles.index'));
        $this->assertFalse($loses->fresh()?->can('access.users.create'));
    }

    /** Preguntar cuando nadie pierde nada enseña a decir que sí sin leer. */
    public function test_it_does_not_ask_when_nobody_loses_anything(): void
    {
        $this->form()->set('permissionList', ['access.users.view'])->call('save')->assertRedirect(route('access.roles.index'));

        User::factory()->create()->assignRole('asesor');
        $this->form()->set('permissionList', ['access.users.view', 'access.roles.view'])->call('save')->assertRedirect(route('access.roles.index'));
    }

    /** Agregar no se pregunta, pero se dice a cuántas personas les llegó. */
    public function test_it_says_how_many_people_got_something_new(): void
    {
        User::factory()->count(2)->create()->each->assignRole('asesor');
        // Ya se lo habían dado aparte: a esta no le llega nada nuevo.
        User::factory()->create()->assignRole('asesor')->givePermissionTo('access.roles.view');

        $this->form()->set('permissionList', ['access.users.view', 'access.users.create', 'access.roles.view'])->call('save');

        $this->assertStringContainsString(trans_choice('access::roles.form.reached', 2), json_encode(session()->all(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** El código pregunta por él: cambiarlo rompería cada «si es asesor». */
    public function test_the_identifier_cannot_be_changed_with_an_altered_request(): void
    {
        $this->form()->set('name', 'admin-falso')->set('display_name', 'Asesor senior')->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('roles', ['id' => $this->role->id, 'name' => 'asesor', 'display_name' => 'Asesor senior']);
    }

    private function form(): Testable
    {
        return Livewire::actingAs($this->createAdmin())->test(Form::class, ['record' => $this->role->fresh()]);
    }
}
