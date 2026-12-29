<?php

declare(strict_types=1);

namespace App\Modules\Access\Console;

use App\Modules\Access\Models\Role;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class SyncRolesAndPermissions extends Command
{
    protected $signature = 'roles:sync';

    protected $description = 'Sincroniza permisos y roles desde lo que declara cada módulo. Lo que gana un rol le llega a quien lo tiene.';

    public function handle(): int
    {
        $this->call(SplitDeletePermission::class);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 0. Validar consistencia del config
        $definedModules = array_keys(config('roles.permissions', []));

        foreach (config('roles.roles_modules', []) as $role => $modules) {
            foreach ($modules as $module) {
                if (! in_array($module, $definedModules)) {
                    $this->error("Config inválida: el módulo '{$module}' asignado al rol '{$role}' no está definido en roles.permissions.");

                    return self::FAILURE;
                }
            }
        }

        // 1. Crear permisos nuevos
        $this->info('Sincronizando permisos...');

        $created = [];

        foreach (config('roles.permissions', []) as $permissions) {
            foreach ($permissions as $permission) {
                $perm = Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);

                if ($perm->wasRecentlyCreated) {
                    $created[] = $permission;
                    $this->line("  <fg=green>+</> {$permission}");
                }
            }
        }

        if ($created === []) {
            $this->line('  Sin permisos nuevos.');
        }

        // 2. Crear roles nuevos y actualizar sus permisos
        $this->info('Sincronizando roles...');

        foreach (config('roles.roles', []) as $roleName => $displayName) {
            $role = Role::firstOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                ['display_name' => $displayName],
            );

            if (! $role->wasRecentlyCreated && $role->display_name !== $displayName) {
                $role->update(['display_name' => $displayName]);
            }

            $modules = config("roles.roles_modules.{$roleName}", []);
            $rolePerms = collect($modules)
                ->flatMap(fn ($module) => config("roles.permissions.{$module}", []))
                ->all();

            $role->syncPermissions($rolePerms);

            $status = $role->wasRecentlyCreated ? '<fg=green>creado</>' : 'actualizado';
            $this->line("  {$status}: {$roleName} ({$displayName}) — ".count($rolePerms).' permisos');
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->newLine();
        $this->info('✓ Sincronización completada.');

        return self::SUCCESS;
    }
}
