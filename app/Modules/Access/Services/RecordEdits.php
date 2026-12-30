<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Events\RecordSaved;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Quién guardó qué de un usuario o de un rol: se lo dice en vivo a quien lo tiene
 * abierto y lo recuerda un día, para nombrarlo si alguien más cambió lo mismo.
 *
 * @phpstan-import-type Fields from FieldMerge
 *
 * @phpstan-type Person array{id: int, name: string, photo: string|null}
 */
final class RecordEdits
{
    /** @param  Fields  $before  Cómo estaba, de `RecordSnapshot::lock()`. */
    public static function saved(User|Role $record, User $actor, array $before): void
    {
        $fresh = $record->fresh();
        assert($fresh instanceof User || $fresh instanceof Role);
        $after = RecordSnapshot::of($fresh);
        $fields = FieldMerge::changed($before, $after);

        if ($fields === []) {
            return;
        }

        DB::afterCommit(function () use ($record, $actor, $after, $fields): void {
            $edit = fn (string $field): array => ['by' => $actor->id, 'at' => now()->toIso8601String(), 'value' => self::fingerprint($after[$field] ?? false)];
            Cache::put(
                self::channel($record),
                [...Cache::get(self::channel($record), []), ...array_combine($fields, array_map($edit, $fields))],
                now()->addDay(),
            );

            $permissions = $record instanceof User ? 'extras' : 'permissions';
            $names = array_map(fn (string $field): string => RecordSnapshot::permissionOf($field) === null ? $field : $permissions, $fields);
            broadcast(new RecordSaved(self::channel($record), self::person($actor), array_values(array_unique($names))))->toOthers();
        });
    }

    /**
     * Quién dejó ese valor en ese campo. Si el que hay es otro, cambió por otro camino
     * y no se sabe quién fue.
     *
     * @return array{user: User, at: Carbon}|null
     */
    public static function lastOn(User|Role $record, string $field, string|bool $value): ?array
    {
        $edit = Cache::get(self::channel($record), [])[$field] ?? null;

        if ($edit === null || $edit['value'] !== self::fingerprint($value)) {
            return null;
        }

        $user = User::withTrashed()->with('profile')->whereKey($edit['by'])->first();

        return $user === null ? null : ['user' => $user, 'at' => Carbon::parse($edit['at'])];
    }

    /**
     * Entra al canal quien puede editarlo, y los demás ven su nombre y su foto.
     *
     * @return Person|false
     */
    public static function join(User $user, User|Role $record): array|false
    {
        return $user->can('change', $record) ? self::person($user) : false;
    }

    public static function channel(User|Role $record): string
    {
        return ($record instanceof User ? 'access.user.' : 'access.role.').$record->getKey();
    }

    /** @return Person */
    private static function person(User $user): array
    {
        $user->loadMissing('profile');

        return ['id' => $user->id, 'name' => $user->name, 'photo' => $user->profile?->photo_url];
    }

    /** El valor no se guarda en la caché: puede ser un correo. */
    private static function fingerprint(string|bool $value): string
    {
        return hash('sha256', serialize($value));
    }
}
