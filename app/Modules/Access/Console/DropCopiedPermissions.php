<?php

declare(strict_types=1);

namespace App\Modules\Access\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Quita los permisos sueltos que repiten lo que ya da el rol.
 *
 * Guardar un usuario le copiaba los permisos de su rol. Al correrlo nadie gana ni
 * pierde, porque el rol se los sigue dando; pero una copia que se quede pasa a ser un
 * adicional el día que esa persona cambie de rol.
 *
 * Lo que se dio desde la ficha lleva fecha (`granted_at`) y no es copia: se queda.
 *
 * Se corre una vez, al traer los permisos adicionales a un producto que ya tenía
 * usuarios. Va en un comando y no en la migración porque transforma datos (R38).
 */
class DropCopiedPermissions extends Command
{
    protected $signature = 'access:drop-copied-permissions {--dry-run : Solo informar}';

    protected $description = 'Quita a cada usuario los permisos sueltos que ya le da su rol';

    public function handle(PermissionRegistrar $registrar): int
    {
        $copies = DB::table('model_has_permissions')->whereNull('granted_at')->whereExists(fn (Builder $role): Builder => $role
            ->from('role_has_permissions')
            ->join('model_has_roles', 'model_has_roles.role_id', '=', 'role_has_permissions.role_id')
            ->whereColumn('role_has_permissions.permission_id', 'model_has_permissions.permission_id')
            ->whereColumn('model_has_roles.model_id', 'model_has_permissions.model_id')
            ->whereColumn('model_has_roles.model_type', 'model_has_permissions.model_type'));

        if ($this->option('dry-run')) {
            $this->info("{$copies->count()} permisos repetidos se quitarían.");

            return self::SUCCESS;
        }

        $this->info("{$copies->delete()} permisos repetidos quitados.");
        $registrar->forgetCachedPermissions();

        return self::SUCCESS;
    }
}
