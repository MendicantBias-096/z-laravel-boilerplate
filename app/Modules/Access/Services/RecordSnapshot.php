<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Exceptions\RecordChangedException;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

/**
 * Un usuario o un rol en una lista plana, para comparar cómo estaba con cómo está.
 *
 * Cada permiso es un campo, `permission:{nombre}`: `true` si no vence, o su último día.
 * La foto y la contraseña no van: no se comparan, y se queda la última que se guarde.
 *
 * @phpstan-import-type Fields from FieldMerge
 */
final class RecordSnapshot
{
    private const string PERMISSION = 'permission:';

    /** @return Fields */
    public static function of(User|Role $record): array
    {
        if ($record instanceof Role) {
            return [
                'display_name' => $record->display_name ?? $record->name,
                ...self::fromPermissions(array_fill_keys($record->loadMissing('permissions')->permissions->pluck('name')->all(), null)),
            ];
        }

        $record->loadMissing(['profile', 'roles', 'permissions']);

        return [
            'username' => $record->username,
            'email' => $record->email,
            'first_name' => $record->profile->first_name ?? '',
            'last_name' => $record->profile->last_name ?? '',
            'is_active' => $record->is_active,
            'role' => $record->roles->first()->name ?? '',
            ...self::fromPermissions($record->permissions
                ->mapWithKeys(fn (Permission $own): array => [$own->name => $own->getRelationValue('pivot')->expires_on])->all()),
        ];
    }

    /**
     * Bloquea la fila hasta que termine la transacción y devuelve cómo está. Si ya no es
     * lo que vio quien guarda, no se escribe nada.
     *
     * @param  Fields|null  $expected  `null` cuando no hay un formulario que comparar.
     * @return Fields
     */
    public static function lock(User|Role $record, ?array $expected): array
    {
        $locked = $record->newQueryWithoutScopes()->lockForUpdate()->findOrFail($record->getKey());
        assert($locked instanceof User || $locked instanceof Role);
        $stored = self::of($locked);

        throw_if($expected !== null && FieldMerge::changed($expected, $stored) !== [], RecordChangedException::class);

        return $stored;
    }

    /**
     * @param  array<string, string|null>  $permissions  Nombre => último día, o `null`.
     * @return Fields
     */
    public static function fromPermissions(array $permissions): array
    {
        $fields = [];

        foreach ($permissions as $name => $until) {
            $fields[self::PERMISSION.$name] = $until ?? true;
        }

        return $fields;
    }

    /**
     * @param  Fields  $fields
     * @return array<string, string|null> Nombre => último día, o `null`.
     */
    public static function permissions(array $fields): array
    {
        $permissions = [];

        foreach ($fields as $field => $value) {
            if ($value !== false && ($name = self::permissionOf($field)) !== null) {
                $permissions[$name] = is_string($value) ? $value : null;
            }
        }

        return $permissions;
    }

    /** El permiso del que habla un campo, o `null` si es otro dato. */
    public static function permissionOf(string $field): ?string
    {
        return str_starts_with($field, self::PERMISSION) ? Str::after($field, self::PERMISSION) : null;
    }
}
