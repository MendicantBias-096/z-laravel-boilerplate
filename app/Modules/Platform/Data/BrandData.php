<?php

declare(strict_types=1);

namespace App\Modules\Platform\Data;

use Illuminate\Http\UploadedFile;

/** La marca de la aplicación, ya validada. Un archivo en `null` deja el que había. */
final readonly class BrandData
{
    public function __construct(
        public string $app_name,
        public string $app_short_name,
        public ?UploadedFile $logo = null,
        public ?UploadedFile $favicon = null,
    ) {}
}
