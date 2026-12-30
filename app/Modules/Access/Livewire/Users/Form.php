<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Users;

use App\Modules\Access\Actions\SaveUser;
use App\Modules\Access\Exceptions\RecordChangedException;
use App\Modules\Access\Livewire\Concerns\InteractsWithCurrentUser;
use App\Modules\Access\Livewire\Forms\UserForm;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Rules\GrantablePermission;
use App\Modules\Access\Rules\GrantableRole;
use App\Modules\Access\Services\FieldMerge;
use App\Modules\Access\Services\RecordSnapshot;
use App\Modules\Access\Traits\Livewire\HasSharedEditing;
use App\Modules\Access\Traits\Livewire\WithExtraPermissions;
use App\Modules\Access\Traits\Livewire\WithPermissionMatrix;
use App\Modules\Platform\Traits\Livewire\HasFormSections;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use TallStackUi\Traits\Interactions;

/**
 * @property-read Role|null $chosenRole
 */
class Form extends Component
{
    use HasFormSections;
    use HasSharedEditing;
    use Interactions, WithFileUploads;
    use InteractsWithCurrentUser;
    use WithExtraPermissions;
    use WithPermissionMatrix;

    #[Locked]
    public ?User $record = null;

    public UserForm $form;

    /** @var TemporaryUploadedFile|null */
    public $photo;

    /** @var array<int, string> Los que tiene aparte de su rol. */
    public array $permissionList = [];

    /**
     * Las secciones del formulario, en orden.
     *
     * El badge de accesos cuenta permisos concedidos sobre concedibles: es el
     * dato que un formulario partido esconde, porque los permisos viven en una
     * pestaña que puede no estar abierta.
     *
     * @return list<array{key: string, icon: string, label: string, badge?: string}>
     */
    protected function formSections(): array
    {
        return [
            ['key' => 'identity', 'icon' => 'lucide-user-round', 'label' => __('access::users.form.section_identity')],
            ['key' => 'account', 'icon' => 'lucide-key-round', 'label' => __('access::users.form.section_account')],
            [
                'key' => 'access',
                'icon' => 'lucide-shield',
                'label' => __('access::users.form.section_access'),
                // Sobre lo que el actor puede repartir, no sobre el catálogo
                // entero: un supervisor con diez permisos vería «3/84» y
                // pensaría que le faltan setenta y cuatro por marcar.
                'badge' => count($this->grantedPermissions()).'/'.$this->grantable(),
            ],
        ];
    }

    /** Cuántos permisos puede repartir quien está mirando la ficha. */
    private function grantable(): int
    {
        return auth()->user()?->getAllPermissions()->count() ?? 0;
    }

    /**
     * @return array<string, string>
     */
    protected function sectionFields(): array
    {
        return [
            'photo' => 'identity',
            'form.first_name' => 'identity',
            'form.last_name' => 'identity',
            'form.username' => 'identity',
            'form.email' => 'account',
            'form.password' => 'account',
            'form.password_confirmation' => 'account',
            'form.is_active' => 'account',
            'form.role' => 'access',
            'permissionList' => 'access',
            'expirations' => 'access',
            'lendRole' => 'access',
            'lendUntil' => 'access',
        ];
    }

    /**
     * Qué secciones tienen cambios sin guardar, para que el rail lo señale y
     * nadie se vaya creyendo que ya guardó lo que no se ve.
     *
     * En un alta no hay con qué comparar, y marcar todo como sucio desde el
     * primer carácter convierte el aviso en ruido.
     *
     * @return array<string, bool>
     */
    #[Computed]
    public function dirtySections(): array
    {
        if (! $this->record instanceof User) {
            return [];
        }

        $changed = FieldMerge::changed($this->opened, $this->typed());
        $has = fn (string ...$fields): bool => array_intersect($changed, $fields) !== [];

        return [
            'identity' => $this->photo !== null || $has('first_name', 'last_name', 'username'),
            'account' => $this->form->password !== '' || $has('email', 'is_active'),
            'access' => $this->extrasChanged() || $has('role'),
        ];
    }

    public function mount(): void
    {
        $this->section = $this->section ?: $this->firstSectionKey();

        if ($this->record instanceof User) {
            $this->form->fill(['id' => $this->record->id]);
            $this->startEditing();
        }
    }

    protected function typed(): array
    {
        return [
            'username' => $this->form->username,
            'email' => $this->form->email,
            'first_name' => $this->form->first_name,
            'last_name' => $this->form->last_name,
            'is_active' => $this->form->is_active,
            'role' => $this->form->role ?? '',
            ...RecordSnapshot::fromPermissions($this->extras()),
        ];
    }

    protected function fillWith(array $fields): void
    {
        $this->form->fill([
            ...array_intersect_key($fields, array_flip(['username', 'email', 'first_name', 'last_name', 'is_active'])),
            'role' => ($fields['role'] ?? '') ?: null,
        ]);
        $this->fillPermissions(RecordSnapshot::permissions($fields));
        unset($this->chosenRole, $this->lockedPermissions);
    }

    /** La foto y la contraseña no se comparan: se queda la última que se guarde. */
    protected function hasMoreToSave(): bool
    {
        return $this->photo !== null || $this->form->password !== '';
    }

    #[Computed]
    public function chosenRole(): ?Role
    {
        return Role::query()->where('name', $this->form->role)->with('permissions')->first();
    }

    /**
     * Nadie tiene menos que su rol: lo que da se ve, y para quitarlo se cambia el rol.
     *
     * @return list<string>
     */
    #[Computed]
    public function lockedPermissions(): array
    {
        return array_values($this->chosenRole?->permissions->pluck('name')->all() ?? []);
    }

    public function lockedReason(): string
    {
        return __('access::roles.matrix.from_role', ['role' => $this->chosenRole->display_name ?? $this->chosenRole->name ?? '']);
    }

    public function save(SaveUser $save): void
    {
        // La ruta ya decidió quién entra, pero la petición de Livewire no pasa
        // por ella: va a /livewire/update. La puerta tiene que estar también
        // aquí, y sobre el registro, no solo sobre el permiso (R58).
        $isEdit = $this->record instanceof User;
        $this->authorize($isEdit ? 'update' : 'create', $this->record ?? User::class);

        // La acción también lo niega: aquí se explica por qué.
        if (! $this->canChange) {
            $this->toast()->error(__('access::users.form.beyond'))->send();

            return;
        }

        $assigned = $this->assignedNow();

        // Antes de validar: lo que se revisa y se guarda ya trae lo de la otra persona.
        if (! $this->joinsChanges()) {
            return;
        }

        unset($this->chosenRole, $this->lockedPermissions);

        if ($this->roleTookOver($assigned)) {
            return;
        }

        $this->saveShowingErrors(function (): void {
            $this->validate(['photo' => ['nullable', 'image', 'max:2048']]);
            $this->form->validate();
            $this->validate([
                'permissionList' => ['array'],
                'permissionList.*' => ['string', new GrantablePermission($this->currentUser())],
                ...$this->expiryRules(),
                'form.role' => ['nullable', 'exists:roles,name', new GrantableRole($this->currentUser())],
            ], attributes: array_fill_keys(array_keys($this->expiryRules()), __('access::users.form.until')));
        });

        try {
            $save->handle($this->currentUser(), $this->form->toData($this->extras(), $this->photo), $this->record, $this->opened);
        } catch (RecordChangedException) {
            $this->saveAgain();

            return;
        }

        $this->toast()
            ->success(__('platform::app.success'), $isEdit
                ? __('access::users.form.updated_desc')
                : __('access::users.form.created_desc')
            )
            ->flash()
            ->send();

        $this->redirect(route('access.users.index'), navigate: true);
    }

    public function render(): Factory|View
    {
        return view('access::users._form', [
            'roles' => Role::orderBy('display_name')->get()->map(fn ($role): array => [
                'label' => $role->display_name ?? ucfirst((string) $role->name),
                'value' => $role->name,
            ])->toArray(),
        ]);
    }
}
