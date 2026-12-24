<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Roles;

use App\Modules\Access\Actions\SaveRole;
use App\Modules\Access\Data\RoleData;
use App\Modules\Access\Livewire\Concerns\InteractsWithCurrentUser;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Rules\GrantablePermission;
use App\Modules\Access\Traits\Livewire\WithPermissionMatrix;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

class Form extends Component
{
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
            $this->display_name = $this->record->display_name ?? $this->record->name;
            $this->name = $this->record->name;
            $this->permissionList = $this->record->permissions->pluck('name')->toArray();
        }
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

    public function save(SaveRole $save): void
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

        $this->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($this->record?->id)],
            'permissionList' => ['array'],
            'permissionList.*' => ['string', new GrantablePermission($this->currentUser())],
        ]);

        $save->handle(
            $this->currentUser(),
            new RoleData($this->name, $this->display_name, array_values($this->permissionList)),
            $this->record,
        );

        $this->toast()
            ->success(__('platform::app.success'), $isEdit ? __('access::roles.form.updated_desc') : __('access::roles.form.created_desc'))
            ->flash()
            ->send();

        $this->redirect(route('access.roles.index'), navigate: true);
    }

    public function render(): Factory|View
    {
        return view('access::roles._form');
    }
}
