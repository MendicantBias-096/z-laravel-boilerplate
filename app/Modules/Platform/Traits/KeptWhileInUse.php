<?php

declare(strict_types=1);

namespace App\Modules\Platform\Traits;

use App\Modules\Platform\Services\RecordUsage;
use Illuminate\Database\Eloquent\Model;

/**
 * La fila que otro registro usa no sale de la base (R59): lanza `RecordInUseException`.
 * Lo que tiene archivo lleva `Archivable`, que ya la incluye.
 *
 * En `booting` y no en un `boot…` del trait: Spatie suelta roles y permisos en
 * `deleting`, y entre traits el turno depende de cómo se ordenó el `use`. Si la guarda
 * llega después, el registro se queda y sus roles ya no están.
 */
trait KeptWhileInUse
{
    protected static function booting(): void
    {
        parent::booting();

        static::deleting(function (Model $record): void {
            // Marcarla como eliminada la deja en su sitio para quien la usa.
            if (! method_exists($record, 'isForceDeleting') || $record->isForceDeleting()) {
                app(RecordUsage::class)->ensureUnused($record);
            }
        });
    }
}
