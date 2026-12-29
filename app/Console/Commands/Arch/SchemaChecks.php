<?php

declare(strict_types=1);

namespace App\Console\Commands\Arch;

use App\Console\Commands\ArchCheck;
use App\Modules\Platform\Services\RecordUsage;
use App\Modules\Platform\Traits\KeptWhileInUse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Las reglas que solo sabe el esquema ya migrado: R27, R30, R32 y R59.
 *
 * Viven fuera del comando por dos razones. Comparten la consulta —preguntar
 * tres veces por separado triplica el coste de abrir la conexión— y son las
 * únicas que no se pueden comprobar sin base de datos, así que separarlas hace
 * evidente qué se pierde cuando no la hay.
 */
class SchemaChecks
{
    /** Como llama cada motor al tipo de una clave que no se adivina contando. */
    private const array NOT_ENUMERABLE = ['uuid', 'char', 'bpchar', 'varchar', 'text'];

    private bool $failed = false;

    public function __construct(private readonly ArchCheck $cmd) {}

    /**
     * R27, R30, R32 y R59 · lo que solo sabe el esquema ya migrado.
     *
     * Van juntas porque comparten la consulta: preguntar tres veces por
     * separado triplica el coste de arrancar la conexión.
     */
    public function run(?string $only): bool
    {
        try {
            [$fks, $keys] = $this->schema();
        } catch (\Throwable $failure) {
            $this->cmd->line('<fg=yellow>! R27 R30 R32 R59</>  sin base de datos: '.$failure->getMessage());

            return false;
        }

        $exempt = config('arch.exempt_tables', []);
        $modules = new ModuleDependencies($fks);

        if ($only === null || $only === 'R27') {
            $this->report(
                $modules->problems(),
                '✓ R27</>  todo módulo que depende de otro lo declara, en un solo sentido',
                '✗ R27</>  dependencias entre módulos por corregir:',
            );
            $this->checkCascades($fks);
        }

        if ($only === null || $only === 'R32') {
            $this->report(
                $modules->pivots(array_column($keys, 'table_name')),
                '✓ R32</>  ninguna pivote une dos módulos',
                '✗ R32</>  una pivote une dos módulos; hazla una entidad de uno de los dos:',
            );
        }

        if ($only === null || $only === 'R30') {
            $this->checkKeyTypes($keys, array_values(array_map(strval(...), array_merge($exempt, config('arch.integer_key_tables', [])))));
        }

        if ($only === null || $only === 'R59') {
            $this->checkGuards();
            $this->checkUndeclaredIds($modules);
        }

        return $this->failed;
    }

    /**
     * Las FK y el tipo de cada clave `id`, leídos con el `Schema` de Laravel y
     * no con `information_schema`: cada motor lo escribe a su manera, y con la
     * consulta de Postgres los demás se saltaban las tres reglas (ZBLP-30).
     *
     * @return array{list<array{table_name: string, referenced: string, on_delete: string}>, list<array{table_name: string, data_type: string}>}
     */
    private function schema(): array
    {
        $fks = [];
        $keys = [];

        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $fk) {
                $fks[] = ['table_name' => $table, 'referenced' => $fk['foreign_table'], 'on_delete' => strtoupper((string) $fk['on_delete'])];
            }

            foreach (Schema::getIndexes($table) as $index) {
                if ($index['primary'] && in_array('id', $index['columns'], true)) {
                    $keys[] = ['table_name' => $table, 'data_type' => Schema::getColumnType($table, 'id')];
                }
            }
        }

        return [$fks, $keys];
    }

    /** @param  list<array{table_name: string, referenced: string, on_delete: string}>  $fks */
    private function checkCascades(array $fks): void
    {
        $cascades = [];

        foreach ($fks as $fk) {
            if ($fk['on_delete'] === 'CASCADE') {
                $cascades[] = "{$fk['table_name']} → {$fk['referenced']}";
            }
        }

        if ($cascades === []) {
            $this->cmd->line('<fg=green>✓ R27</>  ninguna FK borra en cascada');

            return;
        }

        // Aviso y no error: `access_profiles` cascadea a propósito, y la regla
        // habla de las FK entre módulos de negocio. Con el primero se decide.
        $this->cmd->line(sprintf('<fg=yellow>! R27</>  %d FK en cascada, revisar que el ciclo de vida sea el querido:', count($cascades)));

        foreach ($cascades as $cascade) {
            $this->cmd->line('      '.$cascade);
        }
    }

    /** @param  list<string>  $found */
    private function report(array $found, string $passes, string $fails): void
    {
        if ($found === []) {
            $this->cmd->line("<fg=green>{$passes}");

            return;
        }

        $this->failed = true;
        $this->cmd->line("<fg=red>{$fails}");

        foreach ($found as $line) {
            $this->cmd->line('      '.$line);
        }
    }

    /**
     * @param  list<array{table_name: string, data_type: string}>  $keys
     * @param  list<string>  $exempt
     */
    private function checkKeyTypes(array $keys, array $exempt): void
    {
        $integerKeys = [];

        foreach ($keys as $key) {
            if (in_array($key['table_name'], $exempt, true)) {
                continue;
            }

            if (! in_array($key['data_type'], self::NOT_ENUMERABLE, true)) {
                $integerKeys[] = "{$key['table_name']} ({$key['data_type']})";
            }
        }

        if ($integerKeys === []) {
            $this->cmd->line('<fg=green>✓ R30</>  toda tabla de dominio tiene clave no enumerable');

            return;
        }

        $this->failed = true;
        $this->cmd->line(sprintf('<fg=red>✗ R30</>  %d tablas con clave entera fuera de la lista exenta:', count($integerKeys)));

        foreach ($integerKeys as $integerKey) {
            $this->cmd->line('      '.$integerKey);
        }
    }

    /** La llave detiene un `DELETE`; archivar es un `UPDATE`, y lo cuida el modelo. */
    private function checkGuards(): void
    {
        $unguarded = [];
        $references = app(RecordUsage::class)->references();

        foreach (glob(app_path('Modules/*/Models/*.php')) ?: [] as $path) {
            $class = 'App\\'.str_replace('/', '\\', substr($path, strlen(app_path()) + 1, -4));

            if (! is_subclass_of($class, Model::class) || in_array(KeptWhileInUse::class, class_uses_recursive($class), true)) {
                continue;
            }

            $users = array_keys($references[(new $class)->getTable()] ?? []);

            if ($users !== []) {
                $unguarded[] = "{$class} ← ".implode(', ', $users);
            }
        }

        if ($unguarded === []) {
            $this->cmd->line('<fg=green>✓ R59</>  todo modelo que otra tabla usa lleva `KeptWhileInUse`');

            return;
        }

        $this->failed = true;
        $this->cmd->line(sprintf('<fg=red>✗ R59</>  %d modelos en uso sin `KeptWhileInUse`:', count($unguarded)));

        foreach ($unguarded as $model) {
            $this->cmd->line('      '.$model);
        }
    }

    /**
     * R59 · un `customer_id` sin llave que nadie declaró en un `usage.php`: su cliente
     * se borraría sin avisar. Aviso y no error: puede ser el id de un sistema externo.
     */
    private function checkUndeclaredIds(ModuleDependencies $modules): void
    {
        $declared = [];

        foreach (app(RecordUsage::class)->references() as $users) {
            foreach ($users as $table => $columns) {
                $declared[$table] = [...$declared[$table] ?? [], ...array_keys($columns)];
            }
        }

        $loose = [];

        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            if ($modules->owner($table) === null) {
                continue;
            }

            $columns = Schema::getColumnListing($table);
            $known = array_merge($declared[$table] ?? [], ...array_column(Schema::getForeignKeys($table), 'columns'));

            foreach (array_diff($columns, $known) as $column) {
                if (str_ends_with($column, '_id') && ! in_array(substr($column, 0, -3).'_type', $columns, true)) {
                    $loose[] = "{$table}.{$column}";
                }
            }
        }

        if ($loose !== []) {
            $this->cmd->line(sprintf('<fg=yellow>! R59</>  %d columnas sin llave ni `usage.php`. Si apuntan a otro registro, declararlas:', count($loose)));

            foreach ($loose as $column) {
                $this->cmd->line('      '.$column);
            }
        }
    }
}
