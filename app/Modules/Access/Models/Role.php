<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Platform\Traits\KeptWhileInUse;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property string|null $display_name
 * @property bool $is_protected
 */
class Role extends SpatieRole implements AuditableContract
{
    use Auditable, KeptWhileInUse;

    /**
     * Un rol protegido es el que declara `Access/Config/permissions.php`.
     *
     * El seeder lo devuelve a lo que dice el config en cada `db:seed`, así que
     * la interfaz no debe ofrecer cambios que se van a deshacer solos.
     */
    protected function casts(): array
    {
        return ['is_protected' => 'boolean'];
    }

    /** Un comando puede crearlo sin rótulo, y la tabla busca y ordena por él. */
    protected static function booted(): void
    {
        static::creating(function (Role $role): void {
            $role->display_name ??= $role->name;
        });
    }

    /**
     * Con los de «Eliminados»: borrar el rol también se lo quita a ellos, y al
     * restaurarlos volverían sin él.
     *
     * @return BelongsToMany<User, $this>
     */
    public function assignedUsers(): BelongsToMany
    {
        return $this->users()->withoutGlobalScope(SoftDeletingScope::class);
    }
}
