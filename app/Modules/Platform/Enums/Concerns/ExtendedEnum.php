<?php

declare(strict_types=1);

namespace App\Modules\Platform\Enums\Concerns;

trait ExtendedEnum
{
    /** @return list<int|string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<array{value: int|string, label: string}> */
    public static function asOptions(): array
    {
        return array_map(fn ($case): array => [
            'value' => $case->value,
            'label' => $case->description(),
        ], self::cases());
    }

    public function description(): string
    {
        return __($this->value);
    }
}
