<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

/**
 * Junta lo que dos personas cambiaron de un mismo registro. Compara tres valores de cada
 * campo: el que había al abrir, el guardado ahora y el que se quiere guardar.
 *
 * Un campo que no está vale `false`: así se dice que alguien no tiene un permiso.
 *
 * @phpstan-type Fields array<string, string|bool>
 */
final class FieldMerge
{
    /**
     * @param  Fields  $before
     * @param  Fields  $after
     * @return list<string>
     */
    public static function changed(array $before, array $after): array
    {
        return array_values(array_filter(
            array_keys($before + $after),
            fn (string $field): bool => ($before[$field] ?? false) !== ($after[$field] ?? false),
        ));
    }

    /**
     * Lo guardado, con lo que cambié yo encima. Se cruzan los que cambiamos los dos y
     * quedaron distintos: de esos decide una persona.
     *
     * @param  Fields  $opened
     * @param  Fields  $stored
     * @param  Fields  $mine
     * @return array{values: Fields, clashes: list<string>}
     */
    public static function merge(array $opened, array $stored, array $mine): array
    {
        $own = self::changed($opened, $mine);
        $values = $stored;

        foreach ($own as $field) {
            $values[$field] = $mine[$field] ?? false;
        }

        return [
            'values' => $values,
            'clashes' => array_values(array_intersect($own, self::changed($opened, $stored), self::changed($stored, $mine))),
        ];
    }
}
