<?php

declare(strict_types=1);

namespace App\Console\Commands\Arch;

use App\Console\Commands\ArchCheck;
use Illuminate\Support\Facades\DB;

/**
 * Las reglas que solo sabe el esquema ya migrado: R27, R30 y R32.
 *
 * Viven fuera del comando por dos razones. Comparten la consulta —preguntar
 * tres veces por separado triplica el coste de abrir la conexión— y son las
 * únicas que no se pueden comprobar sin base de datos, así que separarlas hace
 * evidente qué se pierde cuando no la hay.
 */
class SchemaChecks
{
    private bool $failed = false;

    public function __construct(private readonly ArchCheck $cmd) {}

    /**
     * R27, R30 y R32 · lo que solo sabe el esquema ya migrado.
     *
     * Van juntas porque comparten la consulta: preguntar tres veces por
     * separado triplica el coste de arrancar la conexión.
     */
    public function run(?string $only): bool
    {
        try {
            /** @var list<array{table_name: string, referenced: string, on_delete: string}> $fks */
            $fks = $this->rows("
                select tc.table_name,
                       ccu.table_name as referenced,
                       rc.delete_rule as on_delete
                from information_schema.table_constraints tc
                join information_schema.constraint_column_usage ccu
                    on ccu.constraint_name = tc.constraint_name
                join information_schema.referential_constraints rc
                    on rc.constraint_name = tc.constraint_name
                where tc.constraint_type = 'FOREIGN KEY'
                  and tc.table_schema = current_schema()
            ");
            /** @var list<array{table_name: string, data_type: string}> $keys */
            $keys = $this->rows("
                select c.table_name, c.data_type
                from information_schema.columns c
                join information_schema.table_constraints tc
                    on tc.table_name = c.table_name and tc.constraint_type = 'PRIMARY KEY'
                join information_schema.key_column_usage k
                    on k.constraint_name = tc.constraint_name and k.column_name = c.column_name
                where c.table_schema = current_schema() and c.column_name = 'id'
            ");
        } catch (\Throwable $failure) {
            $this->cmd->line('<fg=yellow>! R27 R30 R32</>  sin base de datos: '.$failure->getMessage());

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

        return $this->failed;
    }

    /**
     * `DB::select` devuelve stdClass y level 8 no puede tipar sus propiedades;
     * como array con forma declarada sí.
     *
     * @return list<array<string, string>>
     */
    private function rows(string $sql): array
    {
        return array_values(array_map(
            /** @return array<string, string> */
            fn (object $row): array => array_map(strval(...), (array) $row),
            DB::select($sql)
        ));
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

            if (! in_array($key['data_type'], ['uuid', 'character', 'character varying', 'text'], true)) {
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
