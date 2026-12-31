<?php

declare(strict_types=1);

namespace App\Modules\Platform\Traits;

use App\Modules\Platform\Exceptions\RecordInUseException;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

/**
 * Los tres niveles para retirar un registro (R59).
 *
 * `archive()` lo saca de los vigentes, y `unarchive()` lo devuelve. `delete()` no tiene
 * vuelta: borra la fila si nadie la usa, y si alguien la usa la deja marcada en
 * `deleted_at`, donde ninguna consulta la ve.
 *
 * La tabla lleva `archived_at` y `softDeletes()`.
 *
 * @property Carbon|null $archived_at
 * @property Carbon|null $deleted_at
 */
trait Archivable
{
    use KeptWhileInUse, SoftDeletes;

    public function initializeArchivable(): void
    {
        $this->mergeCasts(['archived_at' => 'datetime']);
    }

    public function archive(): bool
    {
        return $this->forceFill(['archived_at' => now()])->save();
    }

    public function unarchive(): bool
    {
        return $this->forceFill(['archived_at' => null])->save();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Los que no están archivados: lo que ofrece un selector.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('archived_at'));
    }

    /** Con lo que corre al eliminar, como auditarla: se guarda todo o nada. */
    public function delete(): ?bool
    {
        return $this->getConnection()->transaction(
            // `forceDelete()` llega aquí con su marca puesta.
            fn (): ?bool => $this->isForceDeleting() ? parent::delete() : $this->eraseOrMark(),
        );
    }

    private function eraseOrMark(): ?bool
    {
        try {
            return $this->getConnection()->transaction(fn (): ?bool => $this->forceDelete());
        } catch (RecordInUseException) {
            // Se queda marcada.
        } catch (QueryException $refused) {
            // 23: la llave lo detuvo, alguien lo usó después de preguntar.
            throw_unless(str_starts_with((string) $refused->getCode(), '23'), $refused);
        }

        $this->forceDeleting = false;

        return parent::delete();
    }
}
