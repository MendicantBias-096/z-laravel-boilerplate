<?php

declare(strict_types=1);

namespace App\Console\Commands\Arch;

use Symfony\Component\Finder\Finder;

/** Dos cruces entre módulos que no son una dependencia de clases: R14 y R28. */
final class Boundaries
{
    /** Una FK puede apuntar a ellos (R27), así que validar contra ellos también. */
    private const PLATFORM = ['Access', 'Platform'];

    public function __construct(private readonly string $root) {}

    /**
     * R28 · `exists:` y `unique:` contra la tabla de otro módulo de negocio.
     *
     * @return list<string>
     */
    public function foreignTables(): array
    {
        $owners = [];

        foreach (glob("{$this->root}/app/Modules/*", GLOB_ONLYDIR) ?: [] as $module) {
            $owners += array_fill_keys(new ModuleReadme($module)->tables(), basename($module));
        }

        $found = [];

        foreach ($this->files() as $file => $source) {
            preg_match_all('/\b(?:exists|unique)(?::|\((?:\s*table:)?\s*[\'"]?)([\w\\\\.]+)/', $source, $tables, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($tables as $table) {
                // `conexion.tabla`, o la clase del modelo: Laravel saca de ahí la tabla.
                $name = basename(str_replace('.', '/', $table[1][0]));
                $owner = preg_match('/App\\\\+Modules\\\\+(\w+)/', $table[1][0], $model) === 1 ? $model[1] : $owners[$name] ?? null;

                if ($owner === null || in_array($owner, self::PLATFORM, true) || str_starts_with($file, "app/Modules/{$owner}/")) {
                    continue;
                }

                $line = substr_count($source, "\n", 0, $table[0][1]) + 1;

                // Con los corchetes, `arch-lint.sh` no toma esta línea por una excepción.
                if (preg_match('/arch-accepted[:] R28/', explode("\n", $source)[max(0, $line - 2)]) !== 1) {
                    $found[] = "{$file}:{$line}  ".ltrim($name, '\\')." es de {$owner}";
                }
            }
        }

        return $found;
    }

    /**
     * R14 · quien escucha el evento de otro módulo lo hace desde la cola.
     *
     * @return list<string>
     */
    public function syncListeners(): array
    {
        $found = [];

        foreach ($this->files('/Listeners') as $file => $source) {
            $own = explode('/', $file)[2];
            $code = php_strip_whitespace("{$this->root}/{$file}");

            if (preg_match("/App\\\\Modules\\\\(?!{$own}\\\\)\w+\\\\Events\b/", $code) === 1 && preg_match('/\bimplements\b[^{]*\bShouldQueue\b/', $code) !== 1) {
                $found[] = $file;
            }
        }

        return $found;
    }

    /** @return iterable<string, string> Ruta desde la raíz => código. */
    private function files(string $folder = ''): iterable
    {
        $folders = glob("{$this->root}/app/Modules/*{$folder}", GLOB_ONLYDIR) ?: [];

        if ($folders === []) {
            return;
        }

        foreach (Finder::create()->files()->in($folders)->exclude('Tests')->name('*.php')->sortByName() as $file) {
            yield str_replace("{$this->root}/", '', $file->getPathname()) => $file->getContents();
        }
    }
}
