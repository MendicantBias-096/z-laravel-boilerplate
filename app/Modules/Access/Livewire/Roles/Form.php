<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Roles;

use App\Modules\Access\Actions\SaveRole;
use App\Modules\Access\Data\RoleData;
use App\Modules\Access\Exceptions\RecordChangedException;
use App\Modules\Access\Livewire\Concerns\InteractsWithCurrentUser;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Rules\GrantablePermission;
use App\Modules\Access\Services\RecordSnapshot;
use App\Modules\Access\Traits\Livewire\HasSharedEditing;
use App\Modules\Access\Traits\Livewire\WithPermissionMatrix;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

class Form extends Component
{
    use HasSharedEditing;
    use Interactions;
    use InteractsWithCurrentUser;
    use WithPermissionMatrix;

    #[Locked]
    public ?Role $record = null;

    public string $display_name = '';

    public string $name = '';   // slug — identificador, se fija al crear

    /** @var array<int, string> */
    public array $permissionList = [];

    public function mount(): void
    {
        if ($this->record instanceof Role) {
            $this->name = $this->record->name;
            $this->startEditing();
        }
    }

    protected function typed(): array
    {
        return ['display_name' => $this->display_name, ...RecordSnapshot::fromPermissions(array_fill_keys($this->permissionList, null))];
    }

    protected function fillWith(array $fields): void
    {
        $this->display_name = (string) $fields['display_name'];
        $this->permissionList = array_keys(RecordSnapshot::permissions($fields));
    }

    /**
     * El slug se calcula al crear y ya no se vuelve a tocar.
     *
     * `name` es con lo que el código pregunta por el rol —`Roles::ADMIN`, el
     * seeder, un middleware— y `model_has_roles` guarda `role_id`, así que
     * renombrar no desasigna a nadie: rompe el otro lado. Renombrar
     * «Administrador» dejaría a `Gate::before` buscando un `admin` que ya no
     * existe, y todos los administradores perderían sus privilegios sin un
     * error. La etiqueta se edita libremente; el identificador no.
     */
    public function updatedDisplayName(string $value): void
    {
        if ($this->record instanceof Role) {
            return;
        }

        $this->name = Str::slug($value);
    }

    /** Un rol de plataforma se muestra, pero no se edita. */
    #[Computed]
    public function isProtected(): bool
    {
        return $this->record?->is_protected === true;
    }

    public function save(SaveRole $save, bool $confirmed = false): void
    {
        // Antes que la Policy, que también lo niega: aquí se explica por qué.
        if ($this->isProtected()) {
            $this->toast()
                ->error(__('access::roles.form.protected_error'), __('access::roles.form.protected_desc'))
                ->send();

            return;
        }

        // La ruta no interviene en una petición de Livewire, así que la puerta
        // se comprueba aquí (R58).
        $isEdit = $this->record instanceof Role;
        $this->authorize($isEdit ? 'update' : 'create', $this->record ?? Role::class);

        if ($this->beyondReach !== []) {
            $this->toast()->error(__('access::roles.form.beyond'))->send();

            return;
        }

        // Antes de validar: lo que se revisa y se guarda ya trae lo de la otra persona.
        if (! $this->joinsChanges()) {
            return;
        }

        $this->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($this->record?->id)],
            'permissionList' => ['array'],
            'permissionList.*' => ['string', new GrantablePermission($this->currentUser())],
        ]);

        if (! $confirmed && $this->asksBeforeTakingAway()) {
            return;
        }

        $gained = $isEdit ? $this->countPeopleWithout(array_diff($this->permissionList, $this->record->permissions->pluck('name')->all())) : 0;

        try {
            $save->handle(
                $this->currentUser(),
                new RoleData($this->name, $this->display_name, array_values($this->permissionList)),
                $this->record,
                $this->opened,
            );
        } catch (RecordChangedException) {
            $this->saveAgain();

            return;
        }

        $this->toast()
            ->success(__('platform::app.success'), match (true) {
                $gained > 0 => __('access::roles.form.updated_desc').' '.trans_choice('access::roles.form.reached', $gained),
                $isEdit => __('access::roles.form.updated_desc'),
                default => __('access::roles.form.created_desc'),
            })
            ->flash()
            ->send();

        $this->redirect(route('access.roles.index'), navigate: true);
    }

    /** Lo que el rol pierde lo pierde quien lo tiene, menos lo que le dieron aparte. */
    private function asksBeforeTakingAway(): bool
    {
        if (! $this->record instanceof Role) {
            return false;
        }

        $removed = array_diff($this->record->permissions->pluck('name')->all(), $this->permissionList);

        $losing = $this->countPeopleWithout($removed);

        if ($losing === 0) {
            return false;
        }

        $keeping = $this->people()->whereHas('permissions', fn (Builder $own): Builder => $own->whereIn('permissions.name', $removed))->count();
        $notice = trans_choice('access::roles.form.losing', $losing);
        $notice .= $keeping > 0 ? ' '.trans_choice('access::roles.form.keeping', $keeping) : '';

        $this->dialog()
            ->question(trans_choice('access::roles.form.taking_away', count($removed)), $notice)
            ->confirm(__('access::roles.form.take_away'), 'save', 1)
            ->cancel(__('platform::table.dialog.cancel'))
            ->send();

        return true;
    }

    /**
     * A cuántos de este rol les falta alguno entre los que se les dieron aparte: a esos
     * les cambia algo cuando el rol lo gana o lo pierde.
     *
     * @param  array<int, string>  $names
     */
    private function countPeopleWithout(array $names): int
    {
        return $names === [] ? 0 : $this->people()
            ->whereHas('permissions', fn (Builder $own): Builder => $own->whereIn('permissions.name', $names), '<', count($names))
            ->count();
    }

    /** @return Builder<User> Quienes tienen este rol. */
    private function people(): Builder
    {
        return User::query()->whereRelation('roles', 'roles.id', $this->record?->id);
    }

    public function render(): Factory|View
    {
        return view('access::roles._form');
    }
}
