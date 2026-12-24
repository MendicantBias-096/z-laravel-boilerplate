<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

use InvalidArgumentException;
use LogicException;

/**
 * Los archivos de una generación, en memoria hasta que todos estén listos.
 *
 * Si algo falla —un archivo que ya existe, uno compartido con otra forma— no se
 * ha escrito nada, y no queda un módulo a medias que nadie sabe deshacer.
 */
class Draft
{
    /** @var array<string, string> ruta relativa => contenido */
    private array $files = [];

    public function __construct(private readonly ?string $root = null) {}

    public function has(string $file): bool
    {
        return isset($this->files[$file]) || is_file($this->path($file));
    }

    /** @param  array<string, string>  $values */
    public function create(string $file, string $stub, array $values): void
    {
        $this->refuseExisting($file);
        $this->files[$file] = self::render($stub, $values);
    }

    public function refuseExisting(string $file): void
    {
        if ($this->has($file)) {
            throw new InvalidArgumentException("Ya existe {$file}. No se ha escrito nada.");
        }
    }

    /** @param  array<string, string>  $values */
    public function append(string $file, string $stub, array $values): void
    {
        $this->files[$file] = rtrim($this->read($file))."\n\n".self::render($stub, $values);
    }

    /** Un `use` más, si no estaba. El orden lo pone Pint. */
    public function import(string $file, string $class): void
    {
        $content = $this->read($file);

        if (str_contains($content, "\nuse {$class};")) {
            return;
        }

        // Antes del primero o, si no hay ninguno, tras el `declare`. Sin nada de
        // eso no se adivina: `insert()` se niega.
        $declare = "\ndeclare(strict_types=1);\n";
        $declared = strpos($content, $declare);
        $position = strpos($content, "\nuse ") ?: ($declared === false ? 0 : $declared + strlen($declare));

        $this->files[$file] = $this->insert($file, $content, $position, "\nuse {$class};");
    }

    /**
     * Una entrada al final de una lista de PHP que ya está escrita.
     *
     * La lista se reconoce por cómo abre y cierra. Cada paso de `$path` se busca
     * después del anterior y dentro de su mismo bloque: más allá es otra lista,
     * y la entrada acabaría donde no toca sin que nadie lo viera.
     *
     * @param  list<string>  $path  Lo que hay que encontrar, en orden, hasta llegar a la lista.
     * @param  string  $closing  La línea que la cierra, con su sangría.
     */
    public function addToList(string $file, array $path, string $closing, string $entry): void
    {
        $content = $this->read($file);
        $position = 0;
        $limit = strlen($content);

        foreach ([...$path, "\n{$closing}"] as $step) {
            $found = strpos($content, $step, $position);

            if ($found === false || $found >= $limit) {
                $found = 0;
                break;
            }

            $position = $found + strlen($step);
            $limit = min($limit, $this->blockEnd($content, $found));
        }

        $this->files[$file] = $this->insert($file, $content, $found, "\n{$entry}");
    }

    /** Donde empieza la primera línea con menos sangría que la de `$position`. */
    private function blockEnd(string $content, int $position): int
    {
        $line = (int) strrpos(substr($content, 0, $position), "\n") + 1;
        $indent = strspn($content, ' ', $line);

        return $indent > 0 && preg_match('/^ {0,'.($indent - 1).'}\S/m', $content, $match, PREG_OFFSET_CAPTURE, $position) === 1
            ? $match[0][1]
            : strlen($content);
    }

    /** @return list<string> Lo escrito, en el orden en que se pidió. */
    public function save(): array
    {
        foreach ($this->files as $file => $content) {
            $path = $this->path($file);

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), recursive: true);
            }

            file_put_contents($path, $content);
        }

        return array_keys($this->files);
    }

    public function path(string $file): string
    {
        return ($this->root ?? base_path()).'/'.$file;
    }

    public function read(string $file): string
    {
        return $this->files[$file] ?? (is_file($this->path($file)) ? (string) file_get_contents($this->path($file)) : '');
    }

    private function insert(string $file, string $content, int $position, string $text): string
    {
        if ($position === 0) {
            throw new InvalidArgumentException("No sé dónde añadir en {$file}: cambió de forma. No se ha escrito nada.");
        }

        return substr_replace($content, $text, $position, 0);
    }

    /** @param  array<string, string>  $values */
    public static function render(string $stub, array $values): string
    {
        $tokens = array_combine(array_map(fn (string $key): string => "[[{$key}]]", array_keys($values)), $values);
        $content = strtr((string) file_get_contents(base_path("stubs/{$stub}.stub")), $tokens);

        if (preg_match('/\[\[[a-zA-Z]+\]\]/', $content, $missing) === 1) {
            throw new LogicException("Al stub {$stub} le falta {$missing[0]}.");
        }

        return $content;
    }
}
