<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Unit;

use App\Modules\Access\Services\FieldMerge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FieldMergeTest extends TestCase
{
    /**
     * @param  array<string, string|bool>  $opened
     * @param  array<string, string|bool>  $stored
     * @param  array<string, string|bool>  $mine
     * @param  array<string, string|bool>  $values
     * @param  list<string>  $clashes
     */
    #[DataProvider('cases')]
    public function test_it_joins_what_two_people_changed(array $opened, array $stored, array $mine, array $values, array $clashes): void
    {
        $merged = FieldMerge::merge($opened, $stored, $mine);

        $this->assertSame($clashes, $merged['clashes']);
        // Uno que no está y uno en `false` son lo mismo: no lo tiene.
        $this->assertSame([], FieldMerge::changed($values, $merged['values']));
    }

    /** @return array<string, list<mixed>> */
    public static function cases(): array
    {
        return [
            'nobody else changed it' => [['a' => '1'], ['a' => '1'], ['a' => '2'], ['a' => '2'], []],
            'only the other one did' => [['a' => '1'], ['a' => '3'], ['a' => '1'], ['a' => '3'], []],
            'each one a different field' => [['a' => '1', 'b' => '1'], ['a' => '3', 'b' => '1'], ['a' => '1', 'b' => '2'], ['a' => '3', 'b' => '2'], []],
            'both left the same' => [['a' => '1'], ['a' => '2'], ['a' => '2'], ['a' => '2'], []],
            'both, and different' => [['a' => '1'], ['a' => '3'], ['a' => '2'], ['a' => '2'], ['a']],
            'each one added its own' => [[], ['x' => true], ['y' => true], ['x' => true, 'y' => true], []],
            'they removed what I left alone' => [['x' => true], [], ['x' => true], [], []],
            'they removed what I dated' => [['x' => true], [], ['x' => '2027-01-31'], ['x' => '2027-01-31'], ['x']],
            'a date is not the same as no date' => [[], ['x' => true], ['x' => '2027-01-31'], ['x' => '2027-01-31'], ['x']],
        ];
    }
}
