<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Enums\Roles;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Suma los permisos que declara cada módulo a los de `config('roles')` (R41).
 *
 * El módulo registra su `Config/permissions.php` como `permissions.{contexto}`
 * y no importa nada de Access. Lo demás —seeder, `roles:sync`, matriz, tool
 * MCP— sigue leyendo `config('roles')` sin saber de dónde salió cada permiso.
 */
class PermissionCatalog
{
    /**
     * Lo que recibe un recurso que no lista los suyos.
     *
     * `archive` archiva y restaura; `delete` elimina para siempre (R59). Un modelo sin
     * archivo lista los suyos y deja `archive` fuera.
     */
    public const BASIC_VERBS = ['view', 'create', 'update', 'archive', 'delete'];

    /**
     * Repetirla no cambia nada: con la configuración en caché ya viene sumada.
     *
     * @param  array<string, mixed>  $roles
     * @param  array<string, array{icon?: string, resources: array<int|string, string|list<string>>}>  $declared
     * @return array<string, mixed>
     */
    public static function merge(array $roles, array $declared): array
    {
        foreach ($declared as $context => $module) {
            if (isset($module['icon'])) {
                $roles['group_icons'][$context] = $module['icon'];
            }

            foreach ($module['resources'] as $key => $value) {
                $resource = is_string($value) ? $value : (string) $key;
                $verbs = is_string($value) ? self::BASIC_VERBS : $value;
                $row = "{$context}_{$resource}";

                $roles['permissions'][$row] = array_map(
                    fn (string $verb): string => "{$context}.{$resource}.{$verb}",
                    $verbs,
                );
                $roles['module_groups'][$context] = self::with($roles['module_groups'][$context] ?? [], $row);

                // El admin no tiene atajo que lo deje pasar (R39): si el permiso
                // no se le asigna, tampoco entra él.
                $admin = Roles::ADMIN->value;
                $roles['roles_modules'][$admin] = self::with($roles['roles_modules'][$admin] ?? [], $row);
            }
        }

        return $roles;
    }

    public static function groupName(string $group): string
    {
        return self::translate(["access::roles.groups.{$group}", "{$group}::permissions.group"], $group);
    }

    public static function moduleName(string $module): string
    {
        [$context, $resource] = array_pad(explode('.', (string) config("roles.permissions.{$module}.0")), 2, '');

        return self::translate(
            ["access::roles.modules.{$module}", "{$context}::permissions.resources.{$resource}"],
            $resource ?: $module,
        );
    }

    /** Un verbo que no es de los comunes lo nombra el módulo que lo inventó. */
    public static function permissionName(string $permission): string
    {
        $context = Str::before($permission, '.');
        $verb = Str::afterLast($permission, '.');

        return self::listed('permissions', $permission)
            ?? self::translate(["{$context}::permissions.verbs.{$verb}", "access::roles.verbs.{$verb}"], $verb);
    }

    /** El permiso con su módulo, para cuando va suelto: «Usuarios › Crear». */
    public static function label(string $permission): string
    {
        $module = array_find_key(config('roles.permissions', []), fn (array $own): bool => in_array($permission, $own, true));

        return ($module === null ? '' : self::moduleName((string) $module).' › ').self::permissionName($permission);
    }

    /**
     * Varios, para una frase: los primeros y cuántos más.
     *
     * @param  list<string>  $permissions
     */
    public static function summary(array $permissions, int $shown = 3): string
    {
        $labels = array_map(self::label(...), array_slice($permissions, 0, $shown));
        $more = count($permissions) - count($labels);

        return implode(', ', $labels).($more > 0 ? ' '.trans_choice('access::roles.matrix.and_more', $more) : '');
    }

    public static function permissionDescription(string $permission): string
    {
        $context = Str::before($permission, '.');

        return self::listed('descriptions', $permission)
            ?? self::translate(["{$context}::permissions.descriptions.".Str::after($permission, '.')], '');
    }

    /**
     * El primer texto que exista. Sin ninguno, la palabra legible: una clave
     * cruda en pantalla no le dice nada a quien reparte permisos.
     *
     * @param  list<string>  $keys
     */
    private static function translate(array $keys, string $fallback): string
    {
        foreach ($keys as $key) {
            $line = Lang::has($key) ? Lang::get($key) : null;

            if (is_string($line)) {
                return $line;
            }
        }

        return Str::headline($fallback);
    }

    /** Los de Access van en una lista por nombre completo, y sus puntos no anidan. */
    private static function listed(string $list, string $permission): ?string
    {
        $lines = Lang::get("access::roles.{$list}");

        return is_array($lines) ? ($lines[$permission] ?? null) : null;
    }

    /**
     * @param  list<string>  $rows
     * @return list<string>
     */
    private static function with(array $rows, string $row): array
    {
        return in_array($row, $rows, true) ? $rows : [...$rows, $row];
    }
}
