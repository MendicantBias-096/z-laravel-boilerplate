<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Exceptions\RecordInUseException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quién usa un registro. Mientras alguien lo use, su fila no sale de la base (R59).
 *
 * Lo dice la llave foránea: sin cascada, la otra tabla lo usa; con cascada, es parte
 * suya; con `nullOnDelete`, puede quedarse sin él. Entre dos módulos sueltos no hay
 * llave (R27): el que usa lo declara en su `Config/usage.php`.
 */
// arch-accepted: R29 · cuenta usos en cualquier módulo · @MendicantBias-096
#[Singleton]
final class RecordUsage
{
    /** @var array<string, array<string, array<string, string>>>|null */
    private ?array $references = null;

    /** @return array<string, int> Tabla que lo usa => cuántas filas, también las archivadas y las eliminadas. */
    public function of(Model $record): array
    {
        $uses = [];

        foreach ($this->references()[$record->getTable()] ?? [] as $table => $columns) {
            $rows = DB::table($table)->where(function (Builder $query) use ($columns, $record): void {
                foreach ($columns as $column => $target) {
                    $query->orWhereIn($column, $this->values(new Collection([$record]), $target));
                }
            })->count();

            if ($rows > 0) {
                $uses[$table] = $rows;
            }
        }

        return $uses;
    }

    /**
     * De varios del mismo modelo, los que alguien usa. Pregunta por todos a la vez.
     *
     * @param  Collection<int, covariant Model>  $records
     * @return Collection<int, covariant Model>
     */
    public function among(Collection $records): Collection
    {
        if ($records->isEmpty()) {
            return $records;
        }

        $used = [];

        foreach ($this->references()[$records->firstOrFail()->getTable()] ?? [] as $table => $columns) {
            foreach ($columns as $column => $target) {
                $found = DB::table($table)->whereIn($column, $this->values($records, $target))->distinct()->pluck($column);
                $used[$target] = [...$used[$target] ?? [], ...$found->map($this->comparable(...))];
            }
        }

        return $records->filter(fn (Model $record): bool => array_any(
            $used,
            fn (array $values, string $target): bool => in_array($this->comparable($record->getRawOriginal($target)), $values, true),
        ));
    }

    /**
     * Bloquea la fila antes de contar. Donde hay llave basta con ella; lo que declara un
     * `usage.php` no la tiene, y solo espera quien lee la fila con `sharedLock()` (R59).
     */
    public function ensureUnused(Model $record): void
    {
        DB::table($record->getTable())->where($record->getKeyName(), $record->getKey())->lockForUpdate()->value($record->getKeyName());

        $uses = $this->of($record);

        if ($uses !== []) {
            throw new RecordInUseException(__('platform::table.in_use.description', ['uses' => $this->describe($uses)]));
        }
    }

    /**
     * «facturas (3), otros registros (1)». El nombre es el `entity` de los textos del
     * módulo: `billing_credit_notes` lo tiene en `billing::credit-notes`.
     *
     * @param  array<string, int>  $uses
     */
    public function describe(array $uses): string
    {
        $named = [];

        foreach ($uses as $table => $rows) {
            [$module, $resource] = [...explode('_', $table, 2), ''];
            $name = (string) __(Arr::first(
                ["{$module}::".str_replace('_', '-', $resource).'.entity', "platform::table.in_use.{$table}"],
                fn (string $key): bool => trans()->has($key),
                'platform::table.in_use.other',
            ));
            $named[$name] = ($named[$name] ?? 0) + $rows;
        }

        return implode(', ', array_map(fn (string $name, int $rows): string => "{$name} ({$rows})", array_keys($named), $named));
    }

    /**
     * Usada => quien la usa => su columna => a cuál apunta.
     *
     * ponytail: una consulta al catálogo por tabla, la primera vez de cada petición
     * (50 ms con 21 tablas). Si se nota con cientos, a la caché, y vaciarla al migrar.
     *
     * @return array<string, array<string, array<string, string>>>
     */
    public function references(): array
    {
        if ($this->references !== null) {
            return $this->references;
        }

        $references = [];

        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if (! in_array(strtolower((string) $key['on_delete']), ['cascade', 'set null'], true)) {
                    // En una llave compuesta, con la columna de la clave basta.
                    $position = array_search('id', $key['foreign_columns'], true) ?: 0;
                    $references[$key['foreign_table']][$table][$key['columns'][$position]] = $key['foreign_columns'][$position];
                }
            }
        }

        foreach (config('usage', []) as $module) {
            foreach ($module as $used => $columns) {
                foreach ($columns as $column) {
                    [$table, $name] = explode('.', $column);
                    $references[$used][$table][$name] = 'id';
                }
            }
        }

        return $this->references = $references;
    }

    /** Buscando `ab-1`, MySQL y MariaDB también encuentran `AB-1`. */
    private function comparable(mixed $value): string
    {
        return mb_strtolower((string) $value);
    }

    /**
     * @param  Collection<int, covariant Model>  $records
     * @return list<mixed>
     */
    private function values(Collection $records, string $target): array
    {
        return array_values(array_filter(
            $records->map(fn (Model $record): mixed => $record->getRawOriginal($target))->all(),
            fn (mixed $value): bool => $value !== null,
        ));
    }
}
