<?php

declare(strict_types=1);

namespace App\Modules\Platform\Tests\Unit;

use App\Modules\Access\Models\User;
use App\Modules\Platform\Services\DateRange;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DateRangeTest extends TestCase
{
    /** @return array<string, array{mixed, list<string>}> */
    public static function ranges(): array
    {
        return [
            'los dos lados' => [['from' => '2026-01-10', 'to' => '2026-01-20'], ['2026-01-10', '2026-01-20']],
            'un solo lado' => [['to' => '2026-01-20'], ['2026-01-20']],
            'texto que no es una fecha' => [['from' => 'abc', 'to' => '2026-01-20'], ['2026-01-20']],
            'día que no existe' => [['from' => '2026-02-31'], []],
            'una lista donde va una fecha' => [['from' => ['2026-01-10']], []],
            'ni siquiera un rango' => ['2026-01-10', []],
        ];
    }

    /** @param  list<string>  $expected */
    #[DataProvider('ranges')]
    public function test_only_real_dates_reach_the_query(mixed $range, array $expected): void
    {
        $query = User::query()->withoutGlobalScopes();

        DateRange::on('created_at')($query, $range);

        $this->assertSame($expected, $query->getBindings());
    }
}
