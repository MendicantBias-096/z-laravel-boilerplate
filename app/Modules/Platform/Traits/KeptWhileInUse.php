<?php

declare(strict_types=1);

namespace App\Modules\Platform\Traits;

use App\Modules\Platform\Services\RecordUsage;
use Illuminate\Database\Eloquent\Model;

/**
 * Un registro que otro usa no se elimina ni se archiva (R59): lanza
 * `RecordInUseException`.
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
            app(RecordUsage::class)->ensureUnused($record);
        });
    }
}
