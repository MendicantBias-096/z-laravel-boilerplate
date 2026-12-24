<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\Setting;
use Illuminate\Support\Facades\Storage;

/** El nombre, el logo y el icono de la aplicación, como están en Ajustes. */
final class Brand
{
    public static function name(): string
    {
        return Setting::get('app_name') ?: (string) config('app.name');
    }

    /** El de la barra lateral, donde uno largo no cabe. */
    public static function shortName(): string
    {
        return Setting::get('app_short_name') ?: self::name();
    }

    /** `null` si nadie ha subido uno: ahí se pinta el rayo. */
    public static function logoUrl(): ?string
    {
        return self::url(Setting::get('logo_path'));
    }

    /** El de la pestaña del navegador: el suyo, el logo o el que trae el proyecto. */
    public static function iconUrl(): string
    {
        return self::url(Setting::get('favicon_path')) ?? self::logoUrl() ?? asset('favicon.ico');
    }

    private static function url(?string $path): ?string
    {
        return $path === null ? null : Storage::disk('public')->url($path);
    }
}
