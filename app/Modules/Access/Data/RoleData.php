<?php

declare(strict_types=1);

namespace App\Modules\Access\Data;

/** Un rol con sus permisos, ya validado. */
final readonly class RoleData
{
    /** @param  list<string>  $permissions  Por nombre. */
    public function __construct(
        public string $name,
        public string $display_name,
        public array $permissions,
    ) {}
}
