<?php

declare(strict_types=1);

namespace App\Modules\Access\Data;

use Illuminate\Http\UploadedFile;

/** Un usuario con todo lo que lleva, ya validado. */
final readonly class UserData
{
    /**
     * @param  string|null  $password  `null` deja la que tenía.
     * @param  list<string>  $permissions  Los directos, por nombre.
     */
    public function __construct(
        public string $username,
        public string $email,
        public string $first_name,
        public string $last_name,
        public bool $is_active,
        public ?string $password,
        public ?string $role,
        public array $permissions,
        public ?UploadedFile $photo = null,
    ) {}
}
