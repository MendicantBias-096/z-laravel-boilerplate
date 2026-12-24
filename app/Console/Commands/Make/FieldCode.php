<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

use Illuminate\Support\Str;

/**
 * Lo que un campo escribe en cada archivo del CRUD.
 *
 * Los decimales y el dinero viajan como número y se guardan sin perder
 * centavos; los topes de `rules()` son los de su columna, para que un valor
 * fuera de rango sea un aviso en el campo y no un error de la base.
 */
final readonly class FieldCode
{
    public function __construct(
        public CrudField $field,
        private string $model,
        private string $texts,
        private bool $first,
    ) {}

    public function enumClass(): string
    {
        return $this->model.Str::studly($this->field->name);
    }

    public function migration(): string
    {
        $column = match ($this->field->type) {
            'text' => "text('{$this->field->name}')",
            'integer' => "integer('{$this->field->name}')",
            'decimal' => "decimal('{$this->field->name}', 12, 2)",
            'money' => "bigInteger('{$this->field->name}')",
            'date' => "date('{$this->field->name}')",
            'boolean' => "boolean('{$this->field->name}')->default(false)",
            default => "string('{$this->field->name}')",
        };

        return "\$table->{$column}".($this->field->required ? ';' : '->nullable();')
            .($this->field->type === 'money' ? ' // en centavos' : '');
    }

    public function cast(): string
    {
        $cast = match ($this->field->type) {
            'integer', 'money' => "'integer'",
            'decimal' => "'decimal:2'",
            'date' => "'date:Y-m-d'",
            'boolean' => "'boolean'",
            'enum' => "{$this->enumClass()}::class",
            default => '',
        };

        return $cast === '' ? '' : "'{$this->field->name}' => {$cast},";
    }

    /** El tipo que ve PHPStan al leer el modelo. */
    public function phpDoc(): string
    {
        $type = match ($this->field->type) {
            'integer', 'money' => 'int',
            'date' => 'Carbon',
            'boolean' => 'bool',
            'enum' => $this->enumClass(),
            default => 'string',
        };

        return " * @property {$type}".($this->field->required ? '' : '|null')." \${$this->field->name}";
    }

    public function property(): string
    {
        return match ($this->field->type) {
            'integer', 'money' => "public ?int \${$this->field->name} = null;",
            'decimal' => "public ?float \${$this->field->name} = null;",
            'boolean' => "public bool \${$this->field->name} = false;",
            'date' => "public ?string \${$this->field->name} = null;",
            default => $this->field->required
                ? "public string \${$this->field->name} = '';"
                : "public ?string \${$this->field->name} = null;",
        };
    }

    public function rules(): string
    {
        $rules = match ($this->field->type) {
            'string' => "'string', 'max:255'",
            'text' => "'string', 'max:5000'",
            'email' => "'email', 'max:255'",
            'integer' => "'integer', 'between:-2147483648,2147483647'",
            'decimal' => "'numeric', 'between:-9999999999.99,9999999999.99'",
            'money' => "'integer', 'between:0,999999999999'",
            'date' => "'date_format:Y-m-d'",
            'boolean' => "'boolean'",
            default => "Rule::enum({$this->enumClass()}::class)",
        };

        return "'{$this->field->name}' => [".($this->field->required ? "'required', " : "'nullable', ").$rules.'],';
    }

    public function input(): string
    {
        $common = ($this->field->required && $this->field->type !== 'boolean' ? 'required ' : '')
            .":label=\"{$this->label()}\" wire:model=\"form.{$this->field->name}\"";

        return match ($this->field->type) {
            'text' => "<div class=\"sm:col-span-2\">\n    <x-zygma-input rows=\"4\" {$common} />\n</div>",
            'email' => "<x-zygma-input type=\"email\" {$common} />",
            'integer' => "<x-zygma-number {$common} />",
            'decimal' => "<x-zygma-number kind=\"decimal\" {$common} />",
            'money' => "<x-zygma-input money prefix=\"$\" {$common} />",
            'date' => "<x-zygma-date {$common} />",
            'boolean' => "<x-zygma-checkbox {$common} />",
            'enum' => "<x-zygma-select {$common} :options=\"{$this->enumClass()}::asOptions()\" />",
            default => "<x-zygma-input {$common} />",
        };
    }

    public function column(): string
    {
        $width = match ($this->field->type) {
            'integer', 'boolean' => 8,
            'decimal', 'date' => 9,
            'money', 'enum' => 10,
            'text' => 18,
            default => 14,
        };

        // El encabezado lleva además el icono de ordenar: sin sitio se corta.
        $width = max($width, min(18, (int) ceil(mb_strlen($this->field->label) * 0.7) + 4));

        return "Column::make({$this->label()}, '{$this->field->name}')"
            .($this->field->type === 'text' ? '' : '->sortable()')
            .($this->isText() ? '->searchable()' : '')
            .($this->isNumber() ? "->align('right')" : '')
            .($this->first || $this->cell() !== '' ? '->cell()' : '')
            ."->width('{$width}rem')"
            .($this->first ? '->pinned()' : '')
            .($this->export() === '' ? ',' : "\n->exportUsing(fn ({$this->model} \$row): string => {$this->export()}),");
    }

    /** Cómo se pinta en la tabla lo que no se lee tal como está guardado. */
    public function cell(): string
    {
        $value = "\$row->{$this->field->name}";
        $optional = ! $this->field->required;

        $content = match ($this->field->type) {
            // En una línea: un párrafo entero estiraría la fila.
            'text' => "<div class=\"flex min-w-0\"><span class=\"truncate\" title=\"{{ {$value} }}\">{{ {$value} }}</span></div>",
            'money' => $optional
                ? "{{ {$value} === null ? '—' : '$'.number_format({$value} / 100, 2) }}"
                : "{{ '$'.number_format({$value} / 100, 2) }}",
            'date' => $optional ? "{{ {$value}?->isoFormat('L') ?? '—' }}" : "{{ {$value}->isoFormat('L') }}",
            'boolean' => "<x-zygma-badge :tone=\"{$value} ? 'success' : 'neutral'\">{{ {$this->yesOrNo($value)} }}</x-zygma-badge>",
            'enum' => $optional
                ? "{{ {$value}?->description() ?? '—' }}"
                : "<x-zygma-badge>{{ {$value}->description() }}</x-zygma-badge>",
            default => '',
        };

        return $content === '' ? '' : "@cell('{$this->field->name}', \$row)\n    {$content}\n@endcell";
    }

    public function hasFilter(): bool
    {
        return in_array($this->field->type, ['boolean', 'enum', 'date'], true);
    }

    public function filterProperty(): string
    {
        $property = 'filter'.Str::studly($this->field->name);

        return $this->field->type === 'date'
            ? "/** @var array<string, mixed> `from` y `to` en ISO, cualquiera puede faltar */\npublic array \${$property} = [];"
            : "public string \${$property} = '';";
    }

    public function filter(): string
    {
        $make = "Filter::make({$this->label()}, '{$this->field->name}')";
        $any = "__('platform::table.any')";

        return match ($this->field->type) {
            'boolean' => "{$make}\n->select(['si' => __('platform::table.yes'), 'no' => __('platform::table.no')], {$any})\n"
                ."->using(fn (Builder \$query, string \$value) => \$query->where('{$this->field->name}', \$value === 'si')),",
            'enum' => "{$make}\n->select({$this->enumClass()}::asOptions(), {$any})\n"
                ."->using(fn (Builder \$query, string \$value) => \$query->where('{$this->field->name}', \$value)),",
            default => "{$make}->using(DateRange::on('{$this->field->name}')),",
        };
    }

    /** Los demás filtros los pinta la tabla con lo que declaran. */
    public function filterInput(): string
    {
        if ($this->field->type !== 'date') {
            return '';
        }

        // El botón de poner la fecha dice «Fecha» aunque reciba `label`: con dos
        // campos de fecha, el nombre encima es lo que los distingue.
        return "<div class=\"space-y-2\">\n"
            ."    <span class=\"block text-xs font-medium text-content-muted\">{{ {$this->label()} }}</span>\n"
            ."    <x-zygma-date-filter :label=\"{$this->label()}\" wire:model.live=\"filter".Str::studly($this->field->name)."\" />\n"
            .'</div>';
    }

    /**
     * El filtro puesto como en `sample()`, y el valor de una fila que no lo cumple.
     *
     * @return array{string, string}
     */
    public function filterCase(): array
    {
        $property = "'filter".Str::studly($this->field->name)."' => ";
        $values = array_keys($this->field->options);

        [$case, $other] = match (true) {
            $this->field->type === 'boolean' => ["'si'", 'false'],
            $this->field->type === 'date' => ["['from' => '2026-01-10', 'to' => '2026-01-20']", "'2025-06-01'"],
            count($values) > 1 => ["'{$values[0]}'", "'{$values[1]}'"],
            default => ['', ''],
        };

        return $case === '' ? ['', ''] : ["{$property}{$case},", "'{$this->field->name}' => {$other},"];
    }

    public function fake(): string
    {
        return "'{$this->field->name}' => ".match ($this->field->type) {
            'text' => 'fake()->paragraph()',
            'email' => 'fake()->unique()->safeEmail()',
            'integer' => 'fake()->numberBetween(1, 500)',
            'decimal' => 'fake()->randomFloat(2, 1, 999)',
            'money' => 'fake()->numberBetween(10_000, 5_000_000)',
            'date' => "fake()->dateTimeBetween('-1 year')->format('Y-m-d')",
            'boolean' => 'fake()->boolean()',
            'enum' => "fake()->randomElement({$this->enumClass()}::cases())",
            default => "rtrim(fake()->unique()->sentence(3), '.')",
        }.',';
    }

    /** Un valor válido escrito a mano, el que usa la prueba generada. */
    public function sample(): string
    {
        return "'{$this->field->name}' => {$this->sampleValue()},";
    }

    /** El mismo valor, como lo recibe el DTO. */
    public function dataSample(): string
    {
        $value = $this->sampleValue();

        return "{$this->field->name}: ".($this->field->type === 'enum' ? "{$this->enumClass()}::from({$value})" : $value).',';
    }

    private function sampleValue(): string
    {
        return match ($this->field->type) {
            'text' => "'Una nota.'",
            'email' => "'muestra@example.com'",
            'integer' => '7',
            'decimal' => '12.5',
            'money' => '12550',
            'date' => "'2026-01-15'",
            'boolean' => 'true',
            'enum' => "'".array_key_first($this->field->options)."'",
            default => "'Muestra'",
        };
    }

    public function dataProperty(): string
    {
        $type = match ($this->field->type) {
            'integer', 'money' => 'int',
            'decimal' => 'float',
            'boolean' => 'bool',
            'enum' => $this->enumClass(),
            default => 'string',
        };

        return 'public '.($this->field->required ? '' : '?')."{$type} \${$this->field->name},";
    }

    /** Del formulario, donde un campo a medio llenar vale `null`, al DTO. */
    public function formData(): string
    {
        $value = "\$this->{$this->field->name}";

        $data = match ($this->field->type) {
            'integer', 'money' => $this->field->required ? "(int) {$value}" : $value,
            'decimal' => $this->field->required ? "(float) {$value}" : $value,
            'boolean' => $value,
            'date' => $this->field->required ? "(string) {$value}" : "{$value} ?: null",
            'enum' => "{$this->enumClass()}::".($this->field->required ? "from({$value})" : "tryFrom((string) {$value})"),
            default => $this->field->required ? $value : "{$value} === '' ? null : {$value}",
        };

        return "{$this->field->name}: {$data},";
    }

    private function label(): string
    {
        return "__('{$this->texts}.fields.{$this->field->name}')";
    }

    private function isText(): bool
    {
        return in_array($this->field->type, ['string', 'text', 'email'], true);
    }

    private function isNumber(): bool
    {
        return in_array($this->field->type, ['integer', 'decimal', 'money'], true);
    }

    private function export(): string
    {
        $value = "\$row->{$this->field->name}";

        return match ($this->field->type) {
            'string', 'text', 'email' => '$this->plainText('.($this->field->required ? $value : "(string) {$value}").')',
            'money' => $this->field->required
                ? "number_format({$value} / 100, 2, '.', '')"
                : "{$value} === null ? '' : number_format({$value} / 100, 2, '.', '')",
            'date' => $this->field->required ? "{$value}->toDateString()" : "(string) {$value}?->toDateString()",
            'boolean' => $this->yesOrNo($value),
            'enum' => $this->field->required ? "{$value}->description()" : "(string) {$value}?->description()",
            default => '',
        };
    }

    private function yesOrNo(string $value): string
    {
        return "__({$value} ? 'platform::table.yes' : 'platform::table.no')";
    }
}
