<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Platform\Exceptions\RecordInUseException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Un rol que alguien tiene no se borra, ni en la pantalla ni desde código (R59). */
class RolEnUsoTest extends TestCase
{
    use RefreshDatabase;

    /** Spatie se lo quita a sus usuarios en `deleting`: la guarda va antes. */
    public function test_code_cannot_delete_it_and_nobody_loses_it(): void
    {
        $role = Role::create(['name' => 'ventas']);
        $user = User::factory()->create()->assignRole($role);

        $this->assertThrows(fn () => $role->delete(), RecordInUseException::class);

        $this->assertModelExists($role);
        $this->assertSame(['ventas'], $user->fresh()?->getRoleNames()->all());
    }

    public function test_a_user_in_the_trash_still_uses_it(): void
    {
        $role = Role::create(['name' => 'ventas']);
        User::factory()->create()->assignRole($role)->delete();

        $this->assertThrows(fn () => $role->delete(), RecordInUseException::class);
    }

    /** Lo que se salta Eloquent lo detiene la llave foránea. */
    public function test_the_database_refuses_too(): void
    {
        $role = Role::create(['name' => 'ventas']);
        User::factory()->create()->assignRole($role);

        $this->assertThrows(
            fn () => DB::transaction(fn () => Role::query()->whereKey($role->id)->toBase()->delete()),
            QueryException::class,
        );
    }

    /** Sus permisos son parte de él: se van con él y no lo detienen. */
    public function test_without_users_it_goes_with_its_permissions(): void
    {
        $this->seedRoles();
        $role = Role::create(['name' => 'ventas'])->givePermissionTo('access.users.view');

        $role->delete();

        $this->assertModelMissing($role);
        $this->assertDatabaseMissing('role_has_permissions', ['role_id' => $role->id]);
    }
}
