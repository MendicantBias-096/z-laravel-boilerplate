<?php

declare(strict_types=1);

namespace App\Console\Commands\Arch;

/**
 * Qué módulo depende de cuál: lo que dice la lista `arch.module_dependencies` contra las
 * llaves foráneas que hay de verdad (R27 y R32).
 */
final class ModuleDependencies
{
    /** Van en todos los productos (R5): cualquiera les apunta, y no al revés (R9). */
    private const array BASE = ['Access', 'Platform'];

    /** @var array<string, string> Prefijo de tabla => módulo. */
    private array $modules = [];

    /**
     * Las llaves que salen de un módulo hacia la tabla de otro.
     *
     * @var list<array{pair: string, table: string, source: string, target: string, cascades: bool}>
     */
    private array $crossings = [];

    /** @var array<string, list<string>> */
    private array $requires;

    /** @param  list<array{table_name: string, referenced: string, on_delete: string}>  $fks */
    public function __construct(array $fks)
    {
        $this->requires = config('arch.module_dependencies', []);

        foreach ([...array_keys($this->requires), ...array_merge(...array_values($this->requires))] as $module) {
            $this->modules[strtolower($module)] = $module;
        }

        foreach ($fks as $fk) {
            [$source, $target] = [$this->owner($fk['table_name']), $this->owner($fk['referenced'])];

            // Las tablas de paquete no son de ningún módulo.
            if ($source === null || $target === null || $source === $target || in_array($fk['referenced'], config('arch.exempt_tables', []), true)) {
                continue;
            }

            $this->crossings[] = [
                'pair' => "{$fk['table_name']} → {$fk['referenced']}",
                'table' => $fk['table_name'],
                'source' => $source,
                'target' => $target,
                'cascades' => $fk['on_delete'] === 'CASCADE',
            ];
        }
    }

    /** De qué módulo es una tabla, o `null` si es de un paquete. */
    public function owner(string $table): ?string
    {
        foreach (config('arch.module_prefixes', []) as $prefix) {
            if (str_starts_with($table, $prefix.'_')) {
                return $this->modules[$prefix] ?? ucfirst($prefix);
            }
        }

        return null;
    }

    /** @return list<string> */
    public function problems(): array
    {
        $found = [];

        foreach ($this->crossings as $fk) {
            $inBase = in_array($fk['source'], self::BASE, true);

            if ($fk['cascades']) {
                $found[] = "{$fk['pair']}: borra en cascada lo de otro módulo";
            } elseif ($inBase && [$fk['source'], $fk['target']] !== self::BASE) {
                $found[] = "{$fk['pair']}: {$fk['source']} es la base y no depende de {$fk['target']} (R9)";
            } elseif (! in_array($fk['target'], [...self::BASE, ...$this->requires[$fk['source']] ?? []], true)) {
                $found[] = "{$fk['pair']}: {$fk['source']} no declara que depende de {$fk['target']}";
            }
        }

        foreach (array_intersect(self::BASE, array_keys($this->requires)) as $module) {
            $found[] = "{$module}: es la base y no va en la lista (R9)";
        }

        $circle = array_filter(array_keys($this->requires), $this->needsItself(...));

        if ($circle !== []) {
            $found[] = implode(', ', $circle).': se necesitan entre sí, así que son un solo módulo';
        }

        foreach ($this->modules as $prefix => $module) {
            if (! in_array($prefix, config('arch.module_prefixes', []), true)) {
                $found[] = "{$module}: está en la lista y no en `app/Modules`";
            }
        }

        return $found;
    }

    /**
     * Una tabla sin clave propia que apunta a otro módulo es una pivote cruzada.
     *
     * @param  list<string>  $entities  Las tablas con clave `id`.
     * @return list<string>
     */
    public function pivots(array $entities): array
    {
        $pivots = array_filter($this->crossings, fn (array $fk): bool => ! in_array($fk['table'], $entities, true));

        return array_column($pivots, 'pair');
    }

    private function needsItself(string $module): bool
    {
        $pending = $this->requires[$module] ?? [];
        $seen = [];

        while (($next = array_pop($pending)) !== null) {
            if ($next === $module) {
                return true;
            }

            if (! in_array($next, $seen, true)) {
                $seen[] = $next;
                $pending = [...$pending, ...$this->requires[$next] ?? []];
            }
        }

        return false;
    }
}
