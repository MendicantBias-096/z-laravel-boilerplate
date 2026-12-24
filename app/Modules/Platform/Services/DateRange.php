<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

/** El filtro «desde / hasta» de una columna de fecha, para `Filter::using()`. */
final class DateRange
{
    /**
     * Las fechas llegan del navegador: lo que no es una fecha no filtra. Sin
     * comprobarlo, Postgres responde con un error y MySQL no encuentra nada.
     */
    public static function on(string $column): Closure
    {
        return function (Builder $query, mixed $range) use ($column): void {
            foreach (['from' => '>=', 'to' => '<='] as $side => $operator) {
                $day = data_get($range, $side);

                if (Validator::make(['day' => $day], ['day' => ['required', 'date_format:Y-m-d']])->passes()) {
                    $query->where($column, $operator, $day);
                }
            }
        };
    }
}
