<?php

declare(strict_types=1);

namespace App\Console\Commands\Arch;

use App\Console\Commands\ArchCheck;

/**
 * Las reglas sobre la forma del proyecto: R4, R14, R28, R41 y R45.
 *
 * Fuera del comando por R52 —un archivo no pasa de 350 líneas— y porque el
 * comando se lee mejor como lo que es: quién comprueba qué.
 */
class StructureChecks
{
    private bool $failed = false;

    public function __construct(private readonly ArchCheck $cmd) {}

    public function run(?string $only): bool
    {
        if ($only === null || $only === 'R4') {
            $this->checkReadmes();
        }

        if ($only === null || $only === 'R14') {
            $this->report(
                new Boundaries(base_path())->syncListeners(),
                '✓ R14</>  quien escucha el evento de otro módulo lo hace desde la cola',
                '✗ R14</>  escuchan a otro módulo sin `ShouldQueue`:',
            );
        }

        if ($only === null || $only === 'R28') {
            $this->report(
                new Boundaries(base_path())->foreignTables(),
                '✓ R28</>  nadie valida contra la tabla de otro módulo de negocio',
                '✗ R28</>  validan contra la tabla de otro módulo; pregunta por su contrato:',
            );
        }

        if ($only === null || $only === 'R45') {
            $this->checkActionsHaveTests();
        }

        if ($only === null || $only === 'R41') {
            $this->checkMenuRoutes();
            $this->checkModulesDeclarePermissions();
        }

        return $this->failed;
    }

    /** @param  list<string>  $found */
    private function report(array $found, string $pass, string $fail): void
    {
        $this->cmd->line($found === [] ? "<fg=green>{$pass}" : "<fg=red>{$fail}");

        foreach ($found as $line) {
            $this->failed = true;
            $this->cmd->line("      {$line}");
        }
    }

    /** R4 · el README de un módulo dice lo que hay en su código. */
    private function checkReadmes(): void
    {
        $old = array_filter(
            glob(base_path('app/Modules/*'), GLOB_ONLYDIR) ?: [],
            fn (string $module): bool => ! new ModuleReadme($module)->isCurrent(),
        );

        if ($old === []) {
            $this->cmd->line('<fg=green>✓ R4</>   el README de cada módulo coincide con su código');

            return;
        }

        $this->failed = true;
        $this->cmd->line('<fg=red>✗ R4</>   README que ya no coincide con el código: '.implode(', ', array_map(basename(...), $old)));
        $this->cmd->line('      php artisan module:sync-docs');
    }

    /**
     * R45 · todo Action tiene su archivo de test.
     *
     * No comprueba que el test sea bueno —eso no lo sabe una máquina— sino
     * que exista, que es lo que se olvida.
     */
    private function checkActionsHaveTests(): void
    {
        $missing = [];

        foreach (glob(base_path('app/Modules/*/Actions/*.php')) ?: [] as $action) {
            $module = basename(dirname($action, 2));
            $name = basename($action, '.php');
            $expected = base_path("app/Modules/{$module}/Tests/Unit/{$name}Test.php");

            if (! is_file($expected)) {
                $missing[] = str_replace(base_path().'/', '', $action);
            }
        }

        if ($missing === []) {
            $this->cmd->line('<fg=green>✓ R45</>  todo Action tiene su test');

            return;
        }

        $this->failed = true;
        $this->cmd->line(sprintf('<fg=red>✗ R45</>  %d Actions sin test:', count($missing)));

        foreach (array_slice($missing, 0, 8) as $name) {
            $this->cmd->line('      '.$name);
        }
    }

    /**
     * R41 · el menú es el único paso fuera del módulo, y por eso se comprueba.
     *
     * Sin entrada en `config/menu.php` el módulo existe y es invisible; con
     * una entrada que apunta a una ruta que no existe, la navegación revienta
     * en la primera carga.
     */
    private function checkMenuRoutes(): void
    {
        $broken = [];
        $names = $this->menuRoutes(config('menu.menu', []));

        // Un check que no encontró nada que mirar no pasa: informa de que no
        // pudo comprobar (R56). Se descubrió leyendo `menu.items`, que no
        // existe —la clave es `menu.menu`— y dando verde con la lista vacía.
        if ($names === []) {
            $this->failed = true;
            $this->cmd->line('<fg=red>✗ R41</>  el menú no declara ninguna ruta; ¿cambió la forma de config/menu.php?');

            return;
        }

        foreach ($names as $name) {
            if (! app('router')->has($name)) {
                $broken[] = $name;
            }
        }

        if ($broken === []) {
            $this->cmd->line('<fg=green>✓ R41</>  toda entrada del menú apunta a una ruta que existe');

            return;
        }

        $this->failed = true;
        $this->cmd->line(sprintf('<fg=red>✗ R41</>  %d entradas del menú apuntan a rutas inexistentes:', count($broken)));

        foreach ($broken as $route) {
            $this->cmd->line('      '.$route);
        }
    }

    /**
     * R41 · un módulo con pantallas tras el login declara sus permisos.
     *
     * Sin ellos no hay error: nadie entra, ni el admin, o entra cualquiera con
     * sesión. Se lee el archivo de rutas y no sus nombres, porque una ruta
     * puede no llevar el prefijo del módulo (`dashboard`, `settings`). Uno de
     * páginas públicas no menciona `auth` y no los necesita.
     */
    private function checkModulesDeclarePermissions(): void
    {
        $declared = array_merge([], ...array_values(config('roles.permissions', [])));
        $missing = [];

        foreach (glob(base_path('app/Modules/*/Routes/web.php')) ?: [] as $file) {
            $module = strtolower(basename(dirname($file, 2)));
            $behindLogin = preg_match('/[\'"]auth(:[^\'"]*)?[\'"]/', (string) file_get_contents($file)) === 1;
            $own = array_filter($declared, fn (string $permission): bool => str_starts_with($permission, "{$module}."));

            if ($behindLogin && $own === []) {
                $missing[] = $module;
            }
        }

        if ($missing === []) {
            $this->cmd->line('<fg=green>✓ R41</>  todo módulo con pantallas declara sus permisos');

            return;
        }

        $this->failed = true;
        $this->cmd->line(sprintf('<fg=red>✗ R41</>  %d módulos con pantallas y sin permisos:', count($missing)));

        foreach ($missing as $module) {
            $this->cmd->line("      {$module}: decláralos en su Config/permissions.php y regístralos en su provider");
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<string>
     */
    private function menuRoutes(array $items): array
    {
        $names = [];

        foreach ($items as $item) {
            if (is_string($item['route'] ?? null)) {
                $names[] = $item['route'];
            }

            if (is_array($item['items'] ?? null)) {
                $names = array_merge($names, $this->menuRoutes($item['items']));
            }
        }

        return $names;
    }
}
