<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Unit;

use App\Modules\Access\Actions\SaveRole;
use App\Modules\Access\Data\RoleData;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Notifications\RoleCreatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Tests\TestCase;

class SaveRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_it_creates_a_role_and_edits_another(): void
    {
        $actor = $this->createAdmin();
        $existing = Role::create(['name' => 'almacen', 'display_name' => 'Almacén']);

        $created = app(SaveRole::class)->handle($actor, new RoleData('ventas', 'Ventas', ['access.users.view']));
        app(SaveRole::class)->handle($actor, new RoleData('almacen', 'Bodega', []), $existing);

        $this->assertTrue($created->fresh()->hasPermissionTo('access.users.view'));
        $this->assertSame('Bodega', $existing->fresh()->display_name);
        Notification::assertSentTo($actor, RoleCreatedNotification::class);
    }

    public function test_a_permission_that_fails_leaves_no_empty_role(): void
    {
        $actor = $this->createAdmin();

        $this->assertThrows(
            fn () => app(SaveRole::class)->handle($actor, new RoleData('ventas', 'Ventas', ['no.existe'])),
            PermissionDoesNotExist::class,
        );

        $this->assertDatabaseMissing('roles', ['name' => 'ventas']);
        Notification::assertNothingSent();
    }

    public function test_it_refuses_an_actor_without_permission_and_a_protected_role(): void
    {
        $data = new RoleData('admin', 'Otro nombre', []);

        $this->assertThrows(fn () => app(SaveRole::class)->handle($this->createUser(), $data), AuthorizationException::class);
        $this->assertThrows(
            fn () => app(SaveRole::class)->handle($this->createAdmin(), $data, Role::findByName('admin')),
            AuthorizationException::class,
        );

        $this->assertDatabaseHas('roles', ['name' => 'admin', 'display_name' => 'Administrador']);
    }
}
