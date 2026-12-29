<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Form;

/**
 * Un campo tal como se pide: `nombre:tipo?=Rótulo`.
 *
 * El `?` lo hace opcional y el rótulo es el español; el inglés sale del nombre.
 * Un enum lista sus valores: `estado:enum(draft=Borrador/paid=Pagada)`.
 */
final readonly class CrudField
{
    public const TYPES = [
        'string' => 'Texto corto',
        'text' => 'Texto largo',
        'email' => 'Correo',
        'integer' => 'Número entero',
        'decimal' => 'Número con decimales',
        'money' => 'Dinero, guardado en centavos',
        'date' => 'Fecha',
        'boolean' => 'Sí o no',
        'enum' => 'Lista cerrada de valores',
    ];

    /** Los pone el modelo, y `action` es la columna de los botones de la tabla. */
    private const TAKEN = ['id', 'created_at', 'updated_at', 'archived_at', 'deleted_at', 'action'];

    /** @param  array<string, string>  $options  valor => rótulo en español */
    public function __construct(
        public string $name,
        public string $type,
        public bool $required = true,
        public string $label = '',
        public array $options = [],
    ) {
        self::check(preg_match('/^[a-z][a-z_]*[a-z]$/', $name) === 1, "«{$name}» no sirve como campo: usa minúsculas y guion bajo.");
        self::check(isset(self::TYPES[$type]), "«{$type}» no es un tipo de campo. Hay: ".implode(', ', array_keys(self::TYPES)).'.');
        self::check(! $this->collides(), "«{$name}» ya significa otra cosa en el modelo o en el formulario. Usa otro nombre.");
        self::check($required || $type !== 'boolean', "«{$name}» es un sí o no: no puede ser opcional.");
        self::check($type === 'enum' ? $options !== [] : $options === [], $type === 'enum'
            ? "«{$name}» necesita sus valores: {$name}:enum(uno=Uno/dos=Dos)."
            : "Solo un enum lleva valores, y «{$name}» es {$type}.");

        foreach (array_keys($options) as $value) {
            self::check(preg_match('/^[a-z][a-z_]*$/', (string) $value) === 1 && $value !== 'class', "«{$value}» no sirve como valor de «{$name}»: usa minúsculas y guion bajo.");
        }
    }

    /** @return list<self> */
    public static function parseList(string $list): array
    {
        // Las comas de dentro de un paréntesis separan valores, no campos.
        $parts = preg_split('/,(?![^(]*\))/', $list) ?: [];
        $fields = array_map(self::parse(...), array_values(array_filter(array_map(trim(...), $parts))));

        self::checkList($fields);

        return $fields;
    }

    /** @param  list<self>  $fields */
    public static function checkList(array $fields): void
    {
        $names = array_map(fn (self $field): string => $field->name, $fields);
        $repeated = array_diff_key($names, array_unique($names));

        self::check($repeated === [], 'Está repetido: '.implode(', ', $repeated).'.');
        self::check(
            $fields !== [] && $fields[0]->required && in_array($fields[0]->type, ['string', 'email'], true),
            'El primer campo identifica al registro en la tabla y en el rastro: tiene que ser string o email, y obligatorio.',
        );
    }

    public static function parse(string $text): self
    {
        $matched = preg_match('/^([^:=()?]+):([^:=()?]+)(?:\(([^()]*)\))?(\?)?(?:\s*=(.+))?$/u', $text, $match);

        self::check($matched === 1, "No entiendo «{$text}». La forma es nombre:tipo?=Rótulo.");

        return new self(
            trim($match[1] ?? ''),
            trim($match[2] ?? ''),
            ($match[4] ?? '') === '',
            trim($match[5] ?? ''),
            self::parseOptions($match[3] ?? ''),
        );
    }

    /** @return array<string, string> */
    public static function parseOptions(string $text): array
    {
        $options = [];

        foreach (array_filter(array_map(trim(...), preg_split('~[/,]~', $text) ?: [])) as $option) {
            [$value, $label] = array_map(trim(...), array_pad(explode('=', $option, 2), 2, ''));
            $options[$value] = $label ?: self::humanize($value);
        }

        return $options;
    }

    public function spanish(): string
    {
        return $this->label ?: $this->english();
    }

    public function english(): string
    {
        return self::humanize($this->name);
    }

    /** `issued_at` => «Issued at». */
    public static function humanize(string $name): string
    {
        return Str::ucfirst(str_replace('_', ' ', $name));
    }

    /** Una columna llamada como algo de Eloquent no se lee: gana lo de Eloquent. */
    private function collides(): bool
    {
        return in_array($this->name, self::TAKEN, true)
            || property_exists(Model::class, $this->name)
            || method_exists(Model::class, Str::camel($this->name))
            || property_exists(Form::class, $this->name);
    }

    private static function check(bool $passes, string $message): void
    {
        if (! $passes) {
            throw new InvalidArgumentException($message);
        }
    }
}
