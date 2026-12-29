<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Users;

use App\Modules\Access\Actions\SaveUser;
use App\Modules\Access\Livewire\Concerns\InteractsWithCurrentUser;
use App\Modules\Access\Livewire\Forms\UserForm;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Rules\GrantablePermission;
use App\Modules\Access\Rules\GrantableRole;
use App\Modules\Access\Traits\Livewire\WithPermissionMatrix;
use App\Modules\Platform\Traits\Livewire\HasFormSections;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Spatie\Permission\Models\Permission;
use TallStackUi\Traits\Interactions;

/**
 * @property-read Role|null $chosenRole
 */
class Form extends Component
{
    use HasFormSections;
    use Interactions, WithFileUploads;
    use InteractsWithCurrentUser;
    use WithPermissionMatrix;

    #[Locked]
    public ?User $record = null;

    public UserForm $form;

    /** @var TemporaryUploadedFile|null */
    public $photo;

    /** @var array<int, string> Los que tiene aparte de su rol. */
    public array $permissionList = [];

    /**
     * Hasta qué día vale cada uno; vacío es sin vencimiento. Con `:` en vez de `.`,
     * que para `wire:model` separa niveles.
     *
     * @var array<string, string|null>
     */
    public array $expirations = [];

    /** @var array<string, string|null> Los que tenía al abrir la ficha: nombre => último día. */
    #[Locked]
    public array $originalPermissions = [];

    /** El rol del que se le prestan permisos sin dárselo, y hasta cuándo. */
    public ?string $lendRole = null;

    public ?string $lendUntil = null;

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
     * Se compara contra el registro y no contra una copia de los valores
     * iniciales: una propiedad privada no sobrevive a la siguiente petición de
     * Livewire, así que esa copia estaría vacía justo cuando hace falta.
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

        $profile = $this->record->profile;

        return [
            'identity' => $this->photo !== null
                || $this->form->first_name !== ($profile->first_name ?? '')
                || $this->form->last_name !== ($profile->last_name ?? '')
                || $this->form->username !== $this->record->username,
            'account' => $this->form->email !== $this->record->email
                || $this->form->password !== ''
                || $this->form->is_active !== $this->record->is_active,
            'access' => $this->extrasChanged()
                || $this->form->role !== $this->record->getRoleNames()->first(),
        ];
    }

    public function mount(): void
    {
        $this->section = $this->section ?: $this->firstSectionKey();

        if ($this->record instanceof User) {
            $this->record->load('roles');

            $this->form->fill([
                'id' => $this->record->id,
                'username' => $this->record->username,
                'email' => $this->record->email,
                'first_name' => $this->record->profile?->first_name ?? '',
                'last_name' => $this->record->profile?->last_name ?? '',
                'role' => $this->record->roles->first()?->name,
                'is_active' => $this->record->is_active,
            ]);

            $this->originalPermissions = $this->record->permissions
                ->mapWithKeys(fn (Permission $own): array => [$own->name => $own->getRelationValue('pivot')->expires_on])->all();
            $this->restorePermissions();
        }
    }

    /** Deja los adicionales como estaban al abrir la ficha. */
    public function restorePermissions(): void
    {
        $this->permissionList = array_keys($this->originalPermissions);
        $this->expirations = [];

        foreach ($this->originalPermissions as $name => $until) {
            $this->expirations[$this->expiryKey($name)] = $until;
        }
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

        foreach (array_diff($this->permissionList, array_diff($fromRole, array_keys($this->originalPermissions))) as $name) {
            $extras[$name] = in_array($name, $fromRole, true)
                ? $this->originalPermissions[$name]
                : (($this->expirations[$this->expiryKey($name)] ?? null) ?: null);
        }

        return $extras;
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
        return $this->extras() != $this->originalPermissions;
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

    public function save(SaveUser $save): void
    {
        // La ruta ya decidió quién entra, pero la petición de Livewire no pasa
        // por ella: va a /livewire/update. La puerta tiene que estar también
        // aquí, y sobre el registro, no solo sobre el permiso (R58).
        $isEdit = $this->record instanceof User;
        $this->authorize($isEdit ? 'update' : 'create', $this->record ?? User::class);

        unset($this->chosenRole, $this->lockedPermissions);

        // Solo las fechas que se ven: la de uno ya desmarcado detendría el guardado
        // sin decir por qué.
        $dates = array_map(
            fn (string $name): string => "expirations.{$this->expiryKey($name)}",
            array_diff(array_keys($this->extras()), $this->lockedPermissions),
        );

        $this->saveShowingErrors(function () use ($dates): void {
            $this->validate(['photo' => ['nullable', 'image', 'max:2048']]);
            $this->form->validate();
            $this->validate([
                'permissionList' => ['array'],
                'permissionList.*' => ['string', new GrantablePermission($this->currentUser())],
                ...array_fill_keys($dates, ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']),
                'form.role' => ['nullable', 'exists:roles,name', new GrantableRole($this->currentUser())],
            ], attributes: array_fill_keys($dates, __('access::users.form.until')));
        });

        $save->handle($this->currentUser(), $this->form->toData($this->extras(), $this->photo), $this->record);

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
