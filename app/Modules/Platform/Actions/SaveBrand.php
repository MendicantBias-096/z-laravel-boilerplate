<?php

declare(strict_types=1);

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Data\BrandData;
use App\Modules\Platform\Models\Setting;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Guarda el nombre, el logo y el icono de la aplicación.
 *
 * Cada archivo estrena nombre: con uno fijo la dirección no cambia y el navegador
 * sigue enseñando el anterior. La extensión sale del contenido y no del nombre
 * original, o un `logo.html` quedaría publicado como página.
 */
final class SaveBrand
{
    private const DISK = 'public';

    public function handle(Authenticatable $actor, BrandData $data): void
    {
        Gate::forUser($actor)->authorize('platform.settings.manage');

        DB::transaction(function () use ($data): void {
            Setting::set('app_name', $data->app_name);
            Setting::set('app_short_name', $data->app_short_name);

            foreach (array_filter(['logo_path' => $data->logo, 'favicon_path' => $data->favicon]) as $key => $file) {
                $replaced = Setting::get($key);
                $path = $this->store($file);
                DB::afterRollBack(fn () => Storage::disk(self::DISK)->delete($path));

                Setting::set($key, $path);

                if ($replaced !== null) {
                    DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($replaced));
                }
            }
        });
    }

    private function store(UploadedFile $file): string
    {
        $path = $file->store('logo', self::DISK);

        // El archivo temporal de Livewire da la ruta aunque el disco lo haya rechazado.
        if ($path === false || ! Storage::disk(self::DISK)->exists($path)) {
            throw new RuntimeException('No se pudo guardar el archivo de la marca.');
        }

        return $path;
    }
}
