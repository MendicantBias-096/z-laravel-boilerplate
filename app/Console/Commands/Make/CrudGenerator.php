<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Un CRUD entero dentro de un módulo que ya está en el borrador o en disco.
 *
 * El molde es Usuarios (`app/Modules/Access/Livewire/Users`): lo que cambie
 * allí para todas las tablas cambia también en `stubs/crud`.
 */
final class CrudGenerator
{
    /** Los que usa el código generado y no se leen en los `use` de las plantillas. */
    private const TAKEN = [
        'ActivityCatalog', 'Auditable', 'AuditableContract', 'Breadcrumbs', 'BreadcrumbTrail', 'Form', 'Route', 'Rule',
        'SoftDeletesWithItsAudit', 'Table',
    ];

    private readonly string $resource;

    /** @var array<string, string> */
    private readonly array $values;

    /** @var list<FieldCode> */
    private readonly array $code;

    /**
     * @param  list<CrudField>  $fields
     * @param  bool  $recorded  Si trazabilidad registra sus cambios.
     * @param  string|null  $untraced  Por qué no los registra. Sin trazabilidad no hay nada que decidir.
     */
    public function __construct(
        private readonly ModuleGenerator $module,
        private readonly string $model,
        private readonly string $singular,
        private readonly string $plural,
        private readonly array $fields,
        private readonly string $icon,
        private readonly bool $recorded = false,
        private readonly ?string $untraced = null,
    ) {
        self::checkModel($model);
        ModuleGenerator::checkIcon($icon);
        CrudField::checkList($fields);

        $this->resource = Str::kebab(Str::pluralStudly($model));
        $texts = "{$module->context}::{$this->resource}";
        $this->code = array_map(
            fn (CrudField $field, int $index): FieldCode => new FieldCode($field, $model, $texts, $index === 0),
            $fields,
            array_keys($fields),
        );
        $this->values = $this->values($texts);
    }

    public static function checkModel(string $model): void
    {
        ModuleGenerator::checkClassName($model, 'modelo');

        if (in_array(strtolower($model), array_map(strtolower(...), [...self::TAKEN, ...self::imported()]), true)) {
            throw new InvalidArgumentException("«{$model}» choca con una clase que el CRUD usa. Llámalo de otra forma.");
        }
    }

    /**
     * Lo que las plantillas importan: un modelo con el mismo nombre no compila.
     * Se lee de ellas para que un `use` nuevo no haya que apuntarlo aquí.
     *
     * @return list<string>
     */
    private static function imported(): array
    {
        $stubs = implode('', array_map(file_get_contents(...), glob(base_path('stubs/crud/*.stub')) ?: []));
        preg_match_all('/^use [\w\\\\\[\]]*?(\w+);/m', $stubs, $matches);

        return $matches[1];
    }

    /** @return array{string, string} */
    public static function parseNames(string $names): array
    {
        [$singular, $plural] = array_map(trim(...), array_pad(explode('/', $names, 2), 2, ''));

        if ($singular === '' || $plural === '') {
            throw new InvalidArgumentException('Falta el nombre en español, como singular/plural: factura/facturas.');
        }

        return [$singular, $plural];
    }

    public function generate(Draft $draft): void
    {
        $folder = $this->module->folder;
        $plural = $this->values['Models'];

        foreach ([
            "Models/{$this->model}.php" => 'model',
            "Policies/{$this->model}Policy.php" => 'policy',
            "Data/{$this->model}Data.php" => 'data',
            "Actions/Save{$this->model}.php" => 'action',
            "Database/Factories/{$this->model}Factory.php" => 'factory',
            "Database/Seeders/{$plural}TableSeeder.php" => 'seeder',
            'Database/Migrations/'.now()->format('Y_m_d_His')."_create_{$this->values['table']}_table.php" => 'migration',
            "Livewire/Forms/{$this->model}Form.php" => 'form-object',
            "Livewire/{$plural}/Form.php" => 'form',
            "Livewire/{$plural}/Table.php" => 'table',
            "Resources/views/{$this->resource}/index.blade.php" => 'view-index',
            "Resources/views/{$this->resource}/create.blade.php" => 'view-create',
            "Resources/views/{$this->resource}/edit.blade.php" => 'view-edit',
            "Resources/views/{$this->resource}/_index.blade.php" => 'view-table',
            "Resources/views/{$this->resource}/_form.blade.php" => 'view-form',
            "Tests/Feature/{$plural}/{$this->model}CrudTest.php" => 'test',
            "Tests/Unit/Save{$this->model}Test.php" => 'test-action',
        ] as $file => $stub) {
            $draft->create("{$folder}/{$file}", "crud/{$stub}", $this->values);
        }

        $this->enums($draft);
        $this->texts($draft);
        $this->join($draft);
    }

    private function enums(Draft $draft): void
    {
        foreach ($this->code as $code) {
            if ($code->field->type !== 'enum') {
                continue;
            }

            $cases = array_map(fn (string $value): string => '    case '.Str::studly($value)." = '{$value}';", array_keys($code->field->options));

            $draft->create("{$this->module->folder}/Enums/{$code->enumClass()}.php", 'crud/enum', [
                ...$this->values,
                'enum' => $code->enumClass(),
                'cases' => implode("\n", $cases),
                'field' => $code->field->name,
            ]);
        }
    }

    private function texts(Draft $draft): void
    {
        $english = Str::lower(Str::headline($this->model));

        $locales = [
            'es' => [$this->singular, $this->plural, "Añadir {$this->singular}", 'Datos', fn (CrudField $field): string => $field->spanish()],
            'en' => [$english, Str::plural($english), "Add {$english}", 'Details', fn (CrudField $field): string => $field->english()],
        ];

        foreach ($locales as $locale => [$model, $entity, $create, $details, $label]) {
            $values = [];

            foreach ($this->fields as $field) {
                if ($field->options !== []) {
                    $values[$field->name] = $locale === 'es'
                        ? $field->options
                        : array_map(CrudField::humanize(...), array_combine(array_keys($field->options), array_keys($field->options)));
                }
            }

            $lines = array_filter([
                'model' => $model,
                'entity' => $entity,
                'create' => $create,
                'details' => $details,
                'fields' => array_combine(
                    array_map(fn (CrudField $field): string => $field->name, $this->fields),
                    array_map($label, $this->fields),
                ),
                'values' => $values,
            ]);

            $draft->create("{$this->module->folder}/Resources/lang/{$locale}/{$this->resource}.php", 'crud/lang', [
                'lines' => self::export($lines),
            ]);

            $draft->addToList(
                "{$this->module->folder}/Resources/lang/{$locale}/permissions.php",
                ["'resources' => ["],
                '    ],',
                "        '{$this->resource}' => ".var_export(Str::ucfirst($entity), true).',',
            );
        }
    }

    /** Lo que se suma a archivos que ya existen: los del módulo y el menú. */
    private function join(Draft $draft): void
    {
        $folder = $this->module->folder;
        $class = "App\\Modules\\{$this->module->name}\\Models\\{$this->model}";

        $draft->addToList("{$folder}/Config/permissions.php", ["'resources' => ["], '    ],', "        '{$this->resource}',");
        $draft->addToList(
            "{$folder}/{$this->module->name}ServiceProvider.php",
            ['Relation::morphMap(['],
            '        ]);',
            "            '{$this->module->context}_".Str::snake($this->model)."' => Models\\{$this->model}::class,",
        );

        if ($this->untraced !== null) {
            $this->leaveOutOfTrace($draft, $this->untraced);
        }

        $draft->append("{$folder}/Routes/breadcrumbs.php", 'crud/breadcrumbs', $this->values);
        $draft->import("{$folder}/Routes/breadcrumbs.php", $class);
        $draft->append("{$folder}/Routes/web.php", 'crud/routes', $this->values);

        foreach ([$class, Factory::class, View::class, Route::class] as $import) {
            $draft->import("{$folder}/Routes/web.php", $import);
        }

        $menu = 'config/menu.php';
        $group = "'active_route' => '{$this->module->context}.*'";

        if (! str_contains($draft->read($menu), $group)) {
            $draft->addToList($menu, ["'menu' => ["], '    ],', rtrim(Draft::render('crud/menu-group', $this->values)));
        }

        $draft->addToList($menu, [$group, "'items' => ["], '            ],', rtrim(Draft::render('crud/menu-item', $this->values)));
    }

    /** En el provider del módulo: es él quien sabe por qué sus cambios no importan. */
    private function leaveOutOfTrace(Draft $draft, string $reason): void
    {
        $provider = "{$this->module->folder}/{$this->module->name}ServiceProvider.php";
        $list = 'ActivityCatalog::exclude([';

        if (! str_contains($draft->read($provider), $list)) {
            $draft->import($provider, 'Zygma\Trace\ActivityCatalog');
            $draft->addToList($provider, ['public function boot(): void'], '        Relation::morphMap([', "        {$list}\n        ]);\n");
        }

        $draft->addToList($provider, [$list], '        ]);', "            Models\\{$this->model}::class => ".var_export($reason, true).',');
    }

    /** @return array<string, string> */
    private function values(string $texts): array
    {
        $enums = array_filter($this->code, fn (FieldCode $code): bool => $code->field->type === 'enum');
        $enumImport = fn (FieldCode $code): string => "App\\Modules\\{$this->module->name}\\Enums\\{$code->enumClass()}";
        $filters = array_filter($this->code, fn (FieldCode $code): bool => $code->hasFilter());

        return [
            'module' => $this->module->name,
            'context' => $this->module->context,
            'prefix' => Str::kebab($this->module->name),
            'resource' => $this->resource,
            'table' => "{$this->module->context}_".Str::snake(Str::pluralStudly($this->model)),
            'texts' => $texts,
            'icon' => $this->icon,
            'Model' => $this->model,
            'Models' => Str::pluralStudly($this->model),
            'model' => Str::camel($this->model),
            'first' => $this->fields[0]->name,
            'firstSample' => trim(Str::after($this->code[0]->sample(), '=> '), ','),
            'migration' => $this->each(fn (FieldCode $code): string => $code->migration(), 12),
            'casts' => $this->each(fn (FieldCode $code): string => $code->cast(), 12),
            'phpDoc' => $this->each(fn (FieldCode $code): string => $code->phpDoc(), 0),
            'fillable' => $this->each(fn (FieldCode $code): string => "'{$code->field->name}',", 8),
            'dataProperties' => $this->each(fn (FieldCode $code): string => $code->dataProperty(), 8),
            'dataSamples' => $this->each(fn (FieldCode $code): string => $code->dataSample(), 12),
            'formData' => $this->each(fn (FieldCode $code): string => $code->formData(), 12),
            'properties' => $this->each(fn (FieldCode $code): string => $code->property(), 4, "\n\n"),
            'rules' => $this->each(fn (FieldCode $code): string => $code->rules(), 12),
            'inputs' => $this->each(fn (FieldCode $code): string => $code->input(), 20),
            'columns' => $this->each(fn (FieldCode $code): string => $code->column(), 12),
            'cells' => $this->each(fn (FieldCode $code): string => $code->cell(), 12, "\n\n"),
            'fakes' => $this->each(fn (FieldCode $code): string => $code->fake(), 12),
            'samples' => $this->each(fn (FieldCode $code): string => $code->sample(), 8),
            'filterProperties' => $this->each(fn (FieldCode $code): string => $code->hasFilter() ? $code->filterProperty() : '', 4, "\n\n"),
            'filters' => $this->each(fn (FieldCode $code): string => $code->hasFilter() ? $code->filter() : '', 12),
            'filtersProp' => $filters === [] ? '' : ' filters :active="$activeFilters"',
            'filtersPanel' => $filters === [] ? '' : Draft::render('crud/view-filters', [
                'inputs' => $this->each(fn (FieldCode $code): string => $code->filterInput(), 8),
            ]),
            'filtersTest' => $filters === [] ? '' : Draft::render('crud/test-filters', [
                'Model' => $this->model,
                'others' => $this->each(fn (FieldCode $code): string => $code->filterCase()[1], 12),
                'cases' => $this->each(fn (FieldCode $code): string => $code->filterCase()[0], 12),
            ]),
            'enumImports' => implode("\n", array_map(fn (FieldCode $code): string => "use {$enumImport($code)};", $enums)),
            'enumUses' => implode('', array_map(fn (FieldCode $code): string => "@use('{$enumImport($code)}')\n", $enums)),
            'traceImports' => $this->recorded ? implode("\n", [
                'use OwenIt\Auditing\Auditable;',
                'use OwenIt\Auditing\Contracts\Auditable as AuditableContract;',
                'use Zygma\Trace\Models\Concerns\SoftDeletesWithItsAudit;',
            ]) : '',
            'traceContract' => $this->recorded ? ' implements AuditableContract' : '',
            // Los dos traits traen `delete()` y `restore()`: sin elegir, PHP se detiene.
            'traits' => $this->recorded
                ? implode("\n", [
                    'Archivable, Auditable, HasFactory, HasUuids, SoftDeletesWithItsAudit {',
                    '        Archivable::delete insteadof SoftDeletesWithItsAudit;',
                    '        SoftDeletesWithItsAudit::restore insteadof Archivable;',
                    '    }',
                ])
                : 'Archivable, HasFactory, HasUuids;',
            'ruleImport' => $enums !== [] ? 'use Illuminate\Validation\Rule;' : '',
        ];
    }

    /**
     * Lo que aporta cada campo, con la sangría del hueco donde cae.
     *
     * @param  callable(FieldCode): string  $write
     */
    private function each(callable $write, int $indent, string $glue = "\n"): string
    {
        $parts = array_filter(array_map($write, $this->code));
        $lines = explode("\n", implode($glue, $parts));

        return ltrim(implode("\n", array_map(
            fn (string $line): string => $line === '' ? '' : str_repeat(' ', $indent).$line,
            $lines,
        )));
    }

    /** @param  array<array-key, mixed>  $lines */
    private static function export(array $lines, int $depth = 1): string
    {
        $text = '';

        foreach ($lines as $key => $value) {
            $text .= str_repeat('    ', $depth).var_export($key, true).' => '.(is_array($value)
                ? "[\n".self::export($value, $depth + 1).str_repeat('    ', $depth).']'
                : var_export($value, true)).",\n";
        }

        return $text;
    }
}
