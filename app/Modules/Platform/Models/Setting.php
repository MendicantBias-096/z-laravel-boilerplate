<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Setting extends Model
{
    protected $table = 'platform_settings';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $cached = cache()->rememberForever("setting:{$key}", fn () => static::where('key', $key)->value('value'));

        return $cached ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);

        // Tras confirmar: dentro de una transacción, otra petición volvería a guardar
        // en caché el valor de antes.
        DB::afterCommit(fn () => cache()->forget("setting:{$key}"));
    }
}
