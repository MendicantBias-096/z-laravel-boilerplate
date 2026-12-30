<?php

declare(strict_types=1);

namespace App\Modules\Access\Traits\Livewire;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Access\Services\RecordSnapshot;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Spatie\Permission\Models\Permission;

/**
 * Lo que una persona tiene aparte de su rol: marcarlo, ponerle vencimiento, tomarlo de
 * otro rol y quitarlo. Va junto a `WithPermissionMatrix` y `HasSharedEditing`, en la
 * ficha de un usuario.
 */
trait WithExtraPermissions
{
    /**
     * Hasta qué día vale cada uno; vacío es sin vencimiento. Con `:` en vez de `.`,
     * que para `wire:model` separa niveles.
     *
     * @var array<string, string|null>
     */
    public array $expirations = [];

    /** El rol del que se le prestan permisos sin dárselo, y hasta cuándo. */
    public ?string $lendRole = null;

    public ?string $lendUntil = null;

    /** @var list<string> Lo que daba el rol la última vez que se vio la ficha. */
    #[Locked]
    public array $seenFromRole = [];

    public function dehydrateWithExtraPermissions(): void
    {
        // Con la pregunta abierta la ficha queda detrás: eso no es haberlo visto.
        if ($this->clash === null) {
            $this->seenFromRole = $this->lockedPermissions;
        }
    }

    /** Deja los adicionales como estaban al abrir la ficha. */
    public function restorePermissions(): void
    {
        $this->fillPermissions($this->originalPermissions());
    }

    /** @param  array<string, string|null>  $permissions  Nombre => último día. */
    protected function fillPermissions(array $permissions): void
    {
        $this->permissionList = array_keys($permissions);
        $this->expirations = [];

        foreach ($permissions as $name => $until) {
            $this->expirations[$this->expiryKey($name)] = $until;
        }
    }

    /** @return array<string, string|null> Los que tenía al abrir la ficha: nombre => último día. */
    public function originalPermissions(): array
    {
        return RecordSnapshot::permissions($this->opened);
    }

    /**
     * Lo asignado a la persona: nombre => último día. Lo que da su rol no se agrega, pero
     * lo que ya era suyo sigue siéndolo aunque el rol también lo dé. Mientras lo dé no se
     * le cambia el vencimiento: quitárselo un día no le quitaría nada.
     *
     * Sin `#[Computed]`: una petición puede traer varias llamadas, y se guardaría lo
     * memorizado antes de que cambiara la lista que se valida.
     *
     * @return array<string, string|null>
     */
    public function extras(): array
    {
        $extras = [];
        $fromRole = $this->lockedPermissions;
        $original = $this->originalPermissions();

        foreach (array_diff($this->permissionList, array_diff($fromRole, array_keys($original))) as $name) {
            $extras[$name] = in_array($name, $fromRole, true)
                ? $original[$name]
                : (($this->expirations[$this->expiryKey($name)] ?? null) ?: null);
        }

        return $extras;
    }

    /** @return array<string, string|null> Lo asignado sin guardar: nombre => último día. */
    protected function assignedNow(): array
    {
        $original = $this->originalPermissions();
        $assigned = [];

        foreach ($this->permissionList as $name) {
            $until = ($this->expirations[$this->expiryKey($name)] ?? null) ?: null;

            if (! array_key_exists($name, $original) || $original[$name] !== $until) {
                $assigned[$name] = $until;
            }
        }

        return $assigned;
    }

    /**
     * Con la ficha abierta, el rol empezó a dar algo que se acaba de asignar: no se
     * guarda aparte ni con su fecha. Se dice una vez; al volver a guardar ya se vio.
     *
     * @param  array<string, string|null>  $assigned  De `assignedNow()`, antes de juntar.
     */
    protected function roleTookOver(array $assigned): bool
    {
        $extras = $this->extras();
        $lost = array_filter(
            array_diff(array_intersect(array_keys($assigned), $this->lockedPermissions), $this->seenFromRole),
            fn (string $name): bool => ! array_key_exists($name, $extras) || $extras[$name] !== $assigned[$name],
        );

        if ($lost === []) {
            return false;
        }

        $this->section = 'access';
        $this->toast()->warning(__('access::users.form.role_took_over'), trans_choice('access::users.form.role_took_over_desc', count($lost), [
            'permissions' => PermissionCatalog::summary(array_values($lost)),
        ]))->send();

        return true;
    }

    /** @return array<string, string> Quién dio cada uno y cuándo, de los que ya estaban. */
    #[Computed]
    public function grantedNotes(): array
    {
        if (! $this->record instanceof User) {
            return [];
        }

        $granted = $this->record->permissions->mapWithKeys(fn (Permission $own): array => [$own->name => $own->getRelationValue('pivot')]);
        $granters = User::withTrashed()->with('profile')->findMany($granted->pluck('granted_by')->filter()->unique())->keyBy('id');

        // De los de antes de esta función no se sabe quién fue.
        return $granted->map(fn (Pivot $own): string => $own->getAttribute('granted_by') === null
            ? __('access::users.form.granted_before')
            : __('access::users.form.granted_by', [
                'name' => $granters[$own->getAttribute('granted_by')]->name ?? '',
                'date' => Carbon::parse($own->getAttribute('granted_at'))->isoFormat('LL'),
            ]))->all();
    }

    public function extrasChanged(): bool
    {
        // Con `!=`: marcar uno y volver a quitarlo cambia el orden y nada más.
        return $this->extras() != $this->originalPermissions();
    }

    public function expiryKey(string $permission): string
    {
        return str_replace('.', ':', $permission);
    }

    /** Marca los permisos de otro rol sin dárselo. Se guardan con la ficha. */
    public function lendFromRole(): void
    {
        $this->validate([
            'lendRole' => ['required', 'string', 'exists:roles,name'],
            'lendUntil' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], attributes: ['lendRole' => __('access::users.form.role'), 'lendUntil' => __('access::users.form.until')]);

        $missing = Role::findByName((string) $this->lendRole)->permissions->pluck('name')->diff($this->grantedPermissions());
        $lent = $missing->filter(fn (string $name): bool => $this->currentUser()->canGrant($name));

        foreach ($lent as $name) {
            $this->permissionList[] = $name;
            $this->expirations[$this->expiryKey($name)] = $this->lendUntil ?: null;
        }

        $notice = trans_choice('access::users.form.lent', $lent->count());
        $notice .= $missing->count() > $lent->count() ? ' '.trans_choice('access::users.form.lent_skipped', $missing->count() - $lent->count()) : '';
        $this->toast()->info(__('access::users.form.extras'), $notice)->send();

        $this->reset('lendRole', 'lendUntil');
    }

    public function removeExtra(string $permission): void
    {
        $this->permissionList = array_values(array_diff($this->permissionList, [$permission]));
        unset($this->expirations[$this->expiryKey($permission)]);
    }

    /**
     * Solo las fechas que se ven: la de uno ya desmarcado detendría el guardado sin
     * decir por qué.
     *
     * @return array<string, list<string>>
     */
    protected function expiryRules(): array
    {
        $rules = [];

        foreach (array_diff(array_keys($this->extras()), $this->lockedPermissions) as $name) {
            $rules["expirations.{$this->expiryKey($name)}"] = ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'];
        }

        return $rules;
    }
}
