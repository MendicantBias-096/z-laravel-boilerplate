<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;

/** Quién escribe un rol. Uno concentra permisos: crearlo o editarlo es repartirlos. */
class RolePolicy
{
    public function create(User $actor): bool
    {
        return $actor->can('access.roles.create');
    }

    /** Un rol protegido lo devuelve el seeder a su config: se muestra, no se edita. */
    public function update(User $actor, Role $role): bool
    {
        return ! $role->is_protected && $actor->can('access.roles.update');
    }

    /** Guardarlo. `update` lo abre, y ahí se explica por qué no se puede. */
    public function change(User $actor, Role $role): bool
    {
        return $this->update($actor, $role) && $actor->beyondReach($role) === [];
    }
}
