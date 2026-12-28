<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Actions\SaveRole;
use App\Modules\Access\Actions\SaveUser;
use App\Modules\Access\Data\RoleData;
use App\Modules\Access\Data\UserData;
use App\Modules\Access\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Tests\TestCase;

/**
 * Un rol vive en una tabla sin modelo, así que su cambio solo se conoce por el
 * evento. De él sale el registro de quién le dio qué rol a quién.
 */
class AvisosDeCambioDeRolTest extends TestCase
{
    use RefreshDatabase;

    public function test_cambiarle_el_rol_a_alguien_avisa_cual_salio_y_cual_entro(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createUser();
        [$antes, $despues] = [Role::findByName('user')->id, Role::findByName('admin')->id];
        Event::fake([RoleAttachedEvent::class, RoleDetachedEvent::class]);

        app(SaveUser::class)->handle($admin, new UserData(
            username: $user->username,
            email: $user->email,
            first_name: 'Luis',
            last_name: 'Pérez',
            is_active: true,
            password: null,
            role: 'admin',
            permissions: [],
        ), $user);

        Event::assertDispatched(RoleDetachedEvent::class, fn (RoleDetachedEvent $e): bool => $user->is($e->model) && $e->rolesOrIds === [$antes]);
        Event::assertDispatched(RoleAttachedEvent::class, fn (RoleAttachedEvent $e): bool => $user->is($e->model) && $e->rolesOrIds === [$despues]);
    }

    public function test_cambiar_los_permisos_de_un_rol_avisa(): void
    {
        $admin = $this->createAdmin();
        $role = Role::create(['name' => 'bodega', 'display_name' => 'Bodega'])->givePermissionTo('access.users.view');
        Event::fake([PermissionAttachedEvent::class, PermissionDetachedEvent::class]);

        app(SaveRole::class)->handle($admin, new RoleData(name: 'bodega', display_name: 'Bodega', permissions: ['access.users.create']), $role);

        Event::assertDispatched(PermissionDetachedEvent::class, fn (PermissionDetachedEvent $e): bool => $role->is($e->model));
        Event::assertDispatched(PermissionAttachedEvent::class, fn (PermissionAttachedEvent $e): bool => $role->is($e->model));
    }
}
