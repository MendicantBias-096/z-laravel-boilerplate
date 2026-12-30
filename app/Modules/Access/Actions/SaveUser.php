<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Data\UserData;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserCreatedNotification;
use App\Modules\Access\Notifications\UserUpdatedNotification;
use App\Modules\Access\Services\RecordEdits;
use App\Modules\Access\Services\RecordSnapshot;
use App\Modules\Platform\Services\NotificationsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Models\Permission;

/**
 * Alta y edición de un usuario: cinco tablas que se guardan juntas o ninguna.
 *
 * Qué permisos y qué rol puede repartir el actor lo valida quien arma los datos,
 * con `GrantablePermission` y `GrantableRole`.
 */
final class SaveUser
{
    /** @param  array<string, string|bool>|null  $seen  Cómo estaba para quien guarda: si ya no, no se escribe. */
    public function handle(User $actor, UserData $data, ?User $record = null, ?array $seen = null): User
    {
        Gate::forUser($actor)->authorize($record === null ? 'create' : 'update', $record ?? User::class);
        throw_if($record !== null && $actor->beyondReach($record) !== [], AuthorizationException::class);

        return DB::transaction(function () use ($actor, $data, $record, $seen): User {
            $before = $record === null ? null : RecordSnapshot::lock($record, $seen);
            $user = $record ?? new User;

            $user->fill([
                'username' => $data->username,
                'email' => $data->email,
                'is_active' => $data->is_active,
                ...($data->password === null ? [] : ['password' => $data->password]),
            ])->save();

            $profile = $user->profile()->updateOrCreate(
                ['user_id' => $user->id],
                ['first_name' => $data->first_name, 'last_name' => $data->last_name],
            );

            $user->syncRoles($data->role === null ? [] : [$data->role]);
            $this->saveExtraPermissions($actor, $user, $data->permissions);

            // Al final: el archivo no se deshace con la base, y al cambiar una foto
            // se borra la anterior. Después de ella ya no queda nada que falle.
            if ($data->photo !== null) {
                $profile->addMedia($data->photo->getRealPath())
                    ->usingFileName($data->photo->getClientOriginalName())
                    ->toMediaCollection('photo');
            }

            if ($before !== null) {
                RecordEdits::saved($user, $actor, $before);
            }

            DB::afterCommit(fn () => $record === null
                ? NotificationsService::fire('user_created', new UserCreatedNotification($user))
                : NotificationsService::fire('user_updated', new UserUpdatedNotification($user)));

            return $user;
        });
    }

    /**
     * Lo que da el rol no se agrega aparte, pero lo que ya era suyo se queda: el rol
     * puede perderlo mañana, y mientras lo dé no cambia de vencimiento. `sync` y no el de
     * Spatie: ese quita todo y lo vuelve a poner, y se perdería quién dio cada uno y
     * hasta cuándo.
     *
     * @param  array<string, string|null>  $permissions  Los suyos; el que falte se le quita.
     */
    private function saveExtraPermissions(User $actor, User $user, array $permissions): void
    {
        $current = $user->permissions()->get()->keyBy('name');
        $fromRole = $user->getPermissionsViaRoles()->keyBy('name');
        $permissions = array_diff_key($permissions, $fromRole->diffKeys($current)->all());
        $rows = [];

        foreach (Permission::query()->whereIn('name', array_keys($permissions))->pluck('id', 'name') as $name => $id) {
            $before = $current->get($name)?->getRelationValue('pivot');
            $until = $permissions[$name];

            $rows[$id] = $before !== null && ($before->expires_on === $until || $fromRole->has($name))
                ? $before->only(['expires_on', 'granted_by', 'granted_at'])
                : ['expires_on' => $until, 'granted_by' => $actor->id, 'granted_at' => now()];
        }

        $changes = $user->forgetExpiredPermissions()->permissions()->sync($rows);
        $user->unsetRelation('permissions');

        // Los mismos avisos que da Spatie: por ellos se entera la trazabilidad.
        if (config('permission.events_enabled')) {
            if ($changes['detached'] !== []) {
                event(new PermissionDetachedEvent($user, array_values($changes['detached'])));
            }

            if ($changes['attached'] !== []) {
                event(new PermissionAttachedEvent($user, array_values($changes['attached'])));
            }
        }
    }
}
