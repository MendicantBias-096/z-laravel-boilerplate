<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Data\RoleData;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\RoleCreatedNotification;
use App\Modules\Access\Notifications\RoleUpdatedNotification;
use App\Modules\Access\Services\RecordEdits;
use App\Modules\Access\Services\RecordSnapshot;
use App\Modules\Platform\Services\NotificationsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/**
 * Alta y edición de un rol con sus permisos.
 *
 * Qué permisos puede repartir el actor lo valida quien arma los datos, con
 * `GrantablePermission`.
 */
final class SaveRole
{
    public function __construct(private readonly PermissionRegistrar $permissions) {}

    /** @param  array<string, string|bool>|null  $seen  Cómo estaba para quien guarda: si ya no, no se escribe. */
    public function handle(User $actor, RoleData $data, ?Role $record = null, ?array $seen = null): Role
    {
        Gate::forUser($actor)->authorize($record === null ? 'create' : 'update', $record ?? Role::class);
        throw_if($record !== null && $actor->beyondReach($record) !== [], AuthorizationException::class);

        return DB::transaction(function () use ($actor, $data, $record, $seen): Role {
            $before = $record === null ? null : RecordSnapshot::lock($record, $seen);
            $role = $record ?? new Role;

            $role->fill([
                // El código pregunta por él: se fija al crear y no se vuelve a tocar.
                'name' => $record->name ?? $data->name,
                'display_name' => $data->display_name,
                'guard_name' => 'web',
            ])->save();

            $role->syncPermissions($data->permissions);

            if ($before !== null) {
                RecordEdits::saved($role, $actor, $before);
            }

            DB::afterCommit(function () use ($record, $data): void {
                // Spatie vacía su caché dentro de la transacción: otra petición puede
                // rellenarla con lo de antes mientras esto no se confirma.
                $this->permissions->forgetCachedPermissions();

                $record === null
                    ? NotificationsService::fire('role_created', new RoleCreatedNotification($data->display_name))
                    : NotificationsService::fire('role_updated', new RoleUpdatedNotification($data->display_name));
            });

            return $role;
        });
    }
}
