<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Access\Database\Factories\UserFactory;
use App\Modules\Platform\Models\DatabaseNotification;
use App\Modules\Platform\Traits\Archivable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;

/**
 * PHPStan no conoce las columnas de Eloquent: sin esto, cada lectura desde una
 * Policy o una vista es un error de propiedad indefinida.
 *
 * @property int $id
 * @property string $username
 * @property string $email
 * @property string $password
 * @property bool $is_active
 * @property bool $is_protected
 * @property Carbon|null $email_verified_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Profile|null $profile
 */
class User extends Authenticatable implements AuditableContract, MustVerifyEmail, PasskeyUser
{
    /**
     * El resolver de factories de Eloquent busca `Database\Factories\…` a
     * partir de `App\`, así que para un modelo de módulo apunta a una clase
     * que no existe. `Factory::guessFactoryNamesUsing()` es un static global y
     * no admite una versión por módulo, así que cada modelo lo declara (R6).
     */
    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    use Archivable {
        delete as private remove;
    }

    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    use HasRoles {
        permissions as private directPermissions;
        givePermissionTo as private giveDirectPermissionTo;
    }

    protected $fillable = [
        'username',
        'email',
        'password',
        'is_active',
        'is_protected',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'alive',
    ];

    /**
     * owen-it no mira `$hidden` fuera del modo estricto: sin esta lista, cada
     * login recordado y cada paso del 2FA dejan el secreto en `audits`. El
     * rastro sigue: `audit.empty_values` guarda la fila aunque quede vacía, y
     * `two_factor_confirmed_at`, que no es secreto, marca el alta y la baja.
     *
     * @var list<string>
     */
    protected $auditExclude = [
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_protected' => 'boolean',
        ];
    }

    /** Lo suyo que ninguna llave foránea se lleva, y lo que ya no debe servir. */
    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            $user->loadMissing('profile'); // Quien avise la nombra cuando ya no está.

            if ($user->isForceDeleting()) {
                $photos = $user->profile?->media()->get();
                // Un archivo borrado no vuelve si la transacción se deshace.
                DB::afterCommit(fn () => $photos?->each->delete());
            }
        });

        static::deleted(function (User $user): void {
            $user->tokens()->delete();
            $user->passkeys()->delete();

            if ($user->isForceDeleting()) {
                $user->notifications()->forceDelete();

                return;
            }

            // Nadie la ve: sin esto, su rol quedaría en uso para siempre. En una acción
            // masiva, Spatie vuelve a leer los permisos de cada quien.
            $user->preventsLazyLoading = false;
            $user->syncRoles([]);
            $user->syncPermissions([]);
        });
    }

    /** Una cuenta protegida no se elimina. */
    #[\Override]
    public function delete(): ?bool
    {
        return $this->is_protected ? false : $this->remove();
    }

    /**
     * Lo que tiene aparte de su rol, mientras no venza. Spatie pregunta siempre por
     * aquí, así que un permiso vencido deja de contar solo, sin tarea que lo quite.
     *
     * Con `where` y no con `wherePivot`: ese también filtraría lo que se borra, y la fila
     * vencida se quedaría para chocar con la nueva.
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        /** @var BelongsToMany<Permission, $this> $permissions */
        $permissions = $this->directPermissions();

        return $permissions->withPivot(['expires_on', 'granted_by', 'granted_at'])
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('model_has_permissions.expires_on')
                ->orWhere('model_has_permissions.expires_on', '>=', today()->toDateString()));
    }

    /**
     * De lo suyo, lo que su rol no le da: lo que se ve en su ficha y en el listado.
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function extraPermissions(): BelongsToMany
    {
        return $this->permissions()->whereNotExists(fn (QueryBuilder $role): QueryBuilder => $role
            ->from('role_has_permissions')
            ->join('model_has_roles', 'model_has_roles.role_id', '=', 'role_has_permissions.role_id')
            ->whereColumn('role_has_permissions.permission_id', 'permissions.id')
            ->whereColumn('model_has_roles.model_id', 'model_has_permissions.model_id')
            ->whereColumn('model_has_roles.model_type', 'model_has_permissions.model_type'));
    }

    /** @param  mixed  ...$permissions */
    public function givePermissionTo(...$permissions): static
    {
        return $this->forgetExpiredPermissions()->giveDirectPermissionTo(...$permissions);
    }

    /** Una fila vencida ya no cuenta, pero su llave chocaría al darlo de nuevo. */
    public function forgetExpiredPermissions(): static
    {
        $this->permissions()->newPivotQuery()->where('expires_on', '<', today()->toDateString())->delete();

        return $this;
    }

    /**
     * Si puede repartirlo. Lo prestado no se reparte: quien lo tiene por una semana se
     * lo daría a otro para siempre.
     */
    public function canGrant(string $permission): bool
    {
        return $this->getPermissionsViaRoles()->contains('name', $permission)
            || $this->permissions->contains(fn (Permission $own): bool => $own->name === $permission
                && $own->getRelationValue('pivot')->expires_on === null);
    }

    /**
     * De lo que tiene esa persona o ese rol, lo que este usuario no puede asignar ni
     * quitar. Con uno solo, no la edita: cambiarle el correo sería entrar con su cuenta.
     *
     * @return list<string>
     */
    public function beyondReach(self|Role $holder): array
    {
        return array_values($holder->getAllPermissions()->pluck('name')->reject($this->canGrant(...))->all());
    }

    /** @return HasOne<Profile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /** @return MorphMany<DatabaseNotification, $this> */
    public function notifications(): MorphMany
    {
        return $this->morphMany(DatabaseNotification::class, 'notifiable')->latest();
    }

    /**
     * Accessor para compatibilidad con partes del sistema que usan $user->name.
     */
    public function getNameAttribute(): string
    {
        return trim(($this->profile?->first_name ?? '').' '.($this->profile?->last_name ?? ''))
            ?: $this->username;
    }
}
