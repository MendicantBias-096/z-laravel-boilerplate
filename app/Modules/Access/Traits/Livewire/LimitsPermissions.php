<?php

declare(strict_types=1);

namespace App\Modules\Access\Traits\Livewire;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use Livewire\Attributes\Computed;

/**
 * Nadie asigna ni quita un permiso que no puede repartir (`User::canGrant()`): qué
 * casillas quedan fijas, y si lo que se edita se puede guardar.
 *
 * El componente declara `public User|Role|null $record`.
 *
 * @property-read list<string> $beyondReach
 * @property-read bool $canChange
 * @property-read list<string> $deniedPermissions
 */
trait LimitsPermissions
{
    abstract protected function currentUser(): User;

    /** Lo decide la Policy. En un alta no hay a quién preguntar. */
    #[Computed]
    public function canChange(): bool
    {
        return $this->record === null || $this->currentUser()->can('change', $this->record);
    }

    /** @return list<string> Lo que ya hay y quien edita no puede tocar: el aviso los nombra. */
    #[Computed]
    public function beyondReach(): array
    {
        return $this->record instanceof User || $this->record instanceof Role
            ? $this->currentUser()->beyondReach($this->record)
            : [];
    }

    /**
     * Los que quien edita no puede asignar ni quitar: se ven como están y no se tocan.
     *
     * @return list<string>
     */
    #[Computed]
    public function deniedPermissions(): array
    {
        $all = array_merge(...array_values(config('roles.permissions', [])));

        return array_values(array_filter($all, fn (string $name): bool => ! $this->currentUser()->canGrant($name)));
    }

    /**
     * Los que una casilla de fila o de columna puede cambiar.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public function changeable(array $permissions): array
    {
        return array_values(array_diff($permissions, $this->lockedPermissions, $this->deniedPermissions));
    }
}
