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
        $prefixes = config('arch.module_prefixes', []);

        if ($only === null || $only === 'R27') {
            $this->checkCascades($fks);
        }

        if ($only === null || $only === 'R32') {
            $this->checkCrossModuleKeys($fks, $exempt, $prefixes);
        }

        if ($only === null || $only === 'R30') {
            $this->checkKeyTypes($keys, array_values(array_map(strval(...), array_merge($exempt, config('arch.integer_key_tables', [])))));
        }

        if ($only === null || $only === 'R59') {
            $this->checkGuards();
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

        foreach (array_slice($cascades, 0, 6) as $cascade) {
            $this->cmd->line('      '.$cascade);
        }
    }

    /**
     * @param  list<array{table_name: string, referenced: string, on_delete: string}>  $fks
     * @param  list<string>  $exempt
     * @param  list<string>  $prefixes
     */
    private function checkCrossModuleKeys(array $fks, array $exempt, array $prefixes): void
    {
        $crossings = [];

        foreach ($fks as $fk) {
            $source = $this->module($fk['table_name'], $prefixes);
            $target = $this->module($fk['referenced'], $prefixes);

            if ($source === null || $target === null || $source === $target) {
                continue;
            }

            // Apuntar a una tabla de plataforma o de paquete está permitido:
            // lo que R32 prohíbe es atar dos módulos de negocio.
            if (in_array($fk['referenced'], $exempt, true)) {
                continue;
            }

            $crossings[] = "{$fk['table_name']} → {$fk['referenced']}";
        }

        if ($crossings === []) {
            $this->cmd->line('<fg=green>✓ R32</>  ninguna FK cruza la frontera de un módulo');

            return;
        }

        $this->failed = true;
        $this->cmd->line(sprintf('<fg=red>✗ R32</>  %d FK cruzan módulos:', count($crossings)));

        foreach ($crossings as $crossing) {
            $this->cmd->line('      '.$crossing);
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

    /** @param  list<string>  $prefixes */
    private function module(string $table, array $prefixes): ?string
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($table, $prefix.'_')) {
                return $prefix;
            }
        }

        return null;
    }
}
