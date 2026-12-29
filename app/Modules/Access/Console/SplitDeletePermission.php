<?php

declare(strict_types=1);

namespace App\Modules\Access\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Convierte el `delete` de antes en `archive`.
 *
 * Mandaba a la papelera y `restore` lo deshacía. Las dos cosas son ahora `archive`, y
 * `delete` es para siempre (R59): quien tenía el primero se queda con lo que podía, y
 * nadie amanece con algo irreversible. Quien solo tenía `restore` lo pierde, porque
 * archivar sería darle más.
 *
 * Lo corre la migración que crea el archivo, y `roles:sync` para los recursos que lo
 * estrenen después. Repetirlo no cambia nada.
 */
class SplitDeletePermission extends Command
{
    protected $signature = 'access:split-delete';

    protected $description = 'Convierte en `archive` el `delete` que mandaba a la papelera';

    public function handle(PermissionRegistrar $registrar): int
    {
        $declared = Arr::flatten(config('roles.permissions', []));

        foreach (Permission::query()->where('name', 'like', '%.restore')->pluck('name') as $restore) {
            $resource = Str::beforeLast($restore, '.restore');

            if (in_array($restore, $declared, true) || ! in_array("{$resource}.archive", $declared, true)) {
                continue;
            }

            DB::transaction(function () use ($resource, $restore): void {
                // Si el seeder llegó antes, ya lo creó y solo lo tiene el admin.
                Permission::query()->whereIn('name', [$restore, "{$resource}.archive"])->toBase()->delete();
                Permission::query()->where('name', "{$resource}.delete")->toBase()->update(['name' => "{$resource}.archive"]);
            });

            $this->line("  <fg=yellow>→</> {$resource}.delete ahora es {$resource}.archive");
        }

        $registrar->forgetCachedPermissions();

        return self::SUCCESS;
    }
}
