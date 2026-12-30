<?php

declare(strict_types=1);

namespace App\Modules\Access\Policies;

use App\Modules\Access\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Quién escribe un usuario, y las dos guardas que vivían como `abort_if` en la ruta.
 *
 * Estaban ahí porque `Gate::before` devolvía true para el rol admin y cortaba
 * antes de cualquier Policy, así que una Policy no habría corrido justo para
 * el actor al que estas dos reglas atan. Quitado el atajo, vuelven a su sitio
 * (R39) y pasan a ser reutilizables desde el componente y testeables sin HTTP.
 *
 * Se descubre sola: `Gate::guessPolicyName()` sustituye `\Models\` por
 * `\Policies\`, que es la única pieza de un módulo que Laravel sigue
 * encontrando por convención.
 */
class UserPolicy
{
    public function create(User $actor): bool
    {
        return $actor->can('access.users.create');
    }

    /**
     * Editar a otro usuario desde la pantalla de administración.
     *
     * El propio perfil se edita en `/settings`, que es otra pantalla con otras
     * reglas: aquí es un 403, no un descuido.
     */
    public function update(User $actor, User $user): Response
    {
        if (! $actor->can('access.users.update')) {
            return Response::deny();
        }

        if ($actor->id === $user->id) {
            return Response::deny(__('access::users.no_self_edit'));
        }

        // 404 y no 403: existir es justo lo que un usuario protegido no
        // reconoce ante quien no debería alcanzarlo.
        if ($user->is_protected) {
            return Response::denyAsNotFound();
        }

        if ($user->isArchived()) {
            return Response::deny(__('access::users.no_archived_edit'));
        }

        return Response::allow();
    }

    /**
     * Guardar su ficha, activarlo, desactivarlo o cambiarle el rol. `update` la abre, y
     * ahí se explica por qué no; esto decide si se escribe.
     */
    public function change(User $actor, User $user): Response
    {
        $update = $this->update($actor, $user);

        return $update->allowed() ? $this->withinReach($actor, $user) : $update;
    }

    /** Archivarlo y restaurarlo: fuera del sistema tampoco puede lo que podía. */
    public function archive(User $actor, User $user): Response
    {
        return $this->withdraw($actor, $user, 'access.users.archive');
    }

    public function delete(User $actor, User $user): Response
    {
        return $this->withdraw($actor, $user, 'access.users.delete');
    }

    private function withdraw(User $actor, User $user, string $permission): Response
    {
        return match (true) {
            ! $actor->can($permission), $actor->id === $user->id => Response::deny(),
            $user->is_protected => Response::denyAsNotFound(),
            default => $this->withinReach($actor, $user),
        };
    }

    /** Quitarle a alguien lo que uno no puede repartir también es repartirlo. */
    private function withinReach(User $actor, User $user): Response
    {
        return $actor->beyondReach($user) === []
            ? Response::allow()
            : Response::deny(trans_choice('access::users.table.bulk.beyond', 1, ['names' => $user->name]));
    }
}
