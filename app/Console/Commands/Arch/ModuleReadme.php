<?php

declare(strict_types=1);

namespace App\Console\Commands\Arch;

use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * La zona del README de un módulo que se lee del código (R4).
 *
 * Lo que va fuera de las marcas —para qué es el módulo y por qué es así— lo
 * escribe una persona y no se toca.
 */
final class ModuleReadme
{
    private const START = '<!-- arch:auto:start -->';

    private const END = '<!-- arch:auto:end -->';

    /** @param  string  $module  La carpeta del módulo, con su ruta completa. */
    public function __construct(private readonly string $module) {}

    public function isCurrent(): bool
    {
        return $this->read() === $this->updated();
    }

    public function write(): void
    {
        file_put_contents("{$this->module}/README.md", $this->updated());
    }

    private function read(): string
    {
        $file = "{$this->module}/README.md";

        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    private function updated(): string
    {
        $current = $this->read();
        $start = strpos($current, self::START);
        $end = strpos($current, self::END);

        if ($start === false || $end === false) {
            $text = str_replace([self::START, self::END], '', $current);

            return ltrim(rtrim($text)."\n\n{$this->zone()}\n");
        }

        return substr($current, 0, $start).$this->zone().substr($current, $end + strlen(self::END));
    }

    private function zone(): string
    {
        $events = array_filter([
            'Emite' => $this->names($this->classesIn('Events')),
            'Escucha' => $this->names($this->heard()),
        ]);

        return implode("\n", [
            self::START,
            '<!-- La escribe `php artisan module:sync-docs`. A mano no dura. -->',
            '## Contrato público',
            '',
            $this->contracts() ?: 'Ninguno.',
            '',
            '## Eventos',
            '',
            implode("\n\n", array_map(fn (string $verb, string $names): string => "{$verb}: {$names}", array_keys($events), $events)) ?: 'Ninguno.',
            '',
            '## Tablas',
            '',
            $this->names($this->tables()) ?: 'Ninguna.',
            '',
            '## Depende de',
            '',
            $this->names(array_diff($this->modules(), [basename($this->module)])) ?: 'Nada.',
            self::END,
        ]);
    }

    /** Cada uno con la primera frase de su docblock, que dice para qué es. */
    private function contracts(): string
    {
        $lines = [];

        foreach ($this->classesIn('Contracts') as $file => $name) {
            // El de la clase, no el de su primer método.
            $declaration = '\s*(?:#\[.*\]\s*)*(?:\w+\s+)*?(?:interface|class|enum)\s';
            preg_match("~/\*\*([^*]*(?:\*(?!/)[^*]*)*)\*/{$declaration}~", (string) file_get_contents($file), $doc);
            $paragraph = preg_split('/\n\s*\*\s*\n/', $doc[1] ?? '')[0] ?? '';
            $summary = trim((string) preg_replace('/\s*\n?\s*\*\s+|\s+/', ' ', $paragraph));
            $lines[] = "- `{$name}`".($summary === '' ? '' : ": {$summary}");
        }

        return implode("\n", $lines);
    }

    /**
     * Las tablas que quedan después de todas las migraciones del módulo.
     *
     * Se leen del texto para no pedir una base. ponytail: ve nombres escritos, los
     * de `$tableNames[...]` y los de una variable con un texto de reserva; un nombre
     * armado con piezas no sale.
     *
     * @return list<string>
     */
    public function tables(): array
    {
        $tables = [];
        $name = '(?:\$\w+\[)?[\'"](\w+)[\'"]\]?';

        foreach (glob("{$this->module}/Database/Migrations/*.php") ?: [] as $file) {
            $up = $this->withNames(explode('function down(', (string) file_get_contents($file))[0]);
            $step = '/Schema::(?:connection\(.*?\)->)?(create|rename|drop|dropIfExists)\(\s*';
            preg_match_all("{$step}{$name}(?:\s*,\s*{$name})?/", $up, $steps, PREG_SET_ORDER);

            foreach ($steps as $step) {
                if ($step[1] !== 'create') {
                    unset($tables[$step[2]]);
                }

                $kept = ['create' => $step[2], 'rename' => $step[3] ?? null][$step[1]] ?? null;

                if ($kept !== null) {
                    $tables[$kept] = true;
                }
            }
        }

        return array_keys($tables);
    }

    /** `create($table, …)` con el texto de `$table = config('…', 'audits')`. */
    private function withNames(string $code): string
    {
        return (string) preg_replace_callback('/\b(create|drop|dropIfExists)\(\s*\$(\w+)(?=\s*[,)])/', function (array $call) use ($code): string {
            preg_match("/\\\${$call[2]}\s*=[^;]*['\"](\w+)['\"]\)*;/", $code, $value);

            return isset($value[1]) ? "{$call[1]}('{$value[1]}'" : $call[0];
        }, $code);
    }

    /** @return array<string, string> Ruta => nombre de la clase. */
    private function classesIn(string $folder): array
    {
        $classes = [];

        foreach ($this->files($folder) as $file) {
            $classes[$file->getPathname()] = $file->getBasename('.php');
        }

        return $classes;
    }

    /** @return list<string> Los eventos que importan sus listeners. */
    private function heard(): array
    {
        $events = [];

        foreach ($this->files('Listeners') as $file) {
            preg_match_all('/(App\\\\Modules\\\\\w+\\\\Events\\\\)(?:\{([^}]*)\}|([\w\\\\]+))/', php_strip_whitespace($file->getPathname()), $uses, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

            foreach ($uses as $use) {
                foreach (explode(',', (string) ($use[3] ?? $use[2])) as $name) {
                    $events[] = $use[1].trim(explode(' as ', $name)[0]);
                }
            }
        }

        return $events;
    }

    /** @return list<string> Los que nombra su código, en un `use` o con la ruta entera. */
    private function modules(): array
    {
        $modules = [];

        foreach ($this->files() as $file) {
            preg_match_all('/\bApp\\\\Modules\\\\(\w+)\\\\/', php_strip_whitespace($file->getPathname()), $names);
            $modules = [...$modules, ...$names[1]];
        }

        return $modules;
    }

    /** @return iterable<SplFileInfo> Los de una carpeta del módulo, sin las pruebas. */
    private function files(string $folder = ''): iterable
    {
        return is_dir("{$this->module}/{$folder}")
            ? Finder::create()->files()->in("{$this->module}/{$folder}")->exclude('Tests')->name('*.php')->sortByName()
            : [];
    }

    /** @param  array<array-key, string>  $names */
    private function names(array $names): string
    {
        $names = array_unique($names);
        sort($names);

        return implode(', ', array_map(fn (string $name): string => "`{$name}`", $names));
    }
}
