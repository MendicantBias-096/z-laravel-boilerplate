<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Data\UserData;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserCreatedNotification;
use App\Modules\Access\Notifications\UserUpdatedNotification;
use App\Modules\Platform\Services\NotificationsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Alta y edición de un usuario: cinco tablas que se guardan juntas o ninguna.
 *
 * Qué permisos y qué rol puede repartir el actor lo valida quien arma los datos,
 * con `GrantablePermission` y `GrantableRole`.
 */
final class SaveUser
{
    public function handle(User $actor, UserData $data, ?User $record = null): User
    {
        Gate::forUser($actor)->authorize($record === null ? 'create' : 'update', $record ?? User::class);

        return DB::transaction(function () use ($data, $record): User {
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
            $user->syncPermissions($data->permissions);

            // Al final: el archivo no se deshace con la base, y al cambiar una foto
            // se borra la anterior. Después de ella ya no queda nada que falle.
            if ($data->photo !== null) {
                $profile->addMedia($data->photo->getRealPath())
                    ->usingFileName($data->photo->getClientOriginalName())
                    ->toMediaCollection('photo');
            }

            DB::afterCommit(fn () => $record === null
                ? NotificationsService::fire('user_created', new UserCreatedNotification($user))
                : NotificationsService::fire('user_updated', new UserUpdatedNotification($user)));

            return $user;
        });
    }
}
