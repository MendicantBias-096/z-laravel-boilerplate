<?php

namespace App\Modules\Access\Livewire\Users;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserDeletedNotification;
use App\Modules\Access\Notifications\UsersChangedNotification;
use App\Modules\Access\Rules\GrantableRole;
use App\Modules\Platform\Services\NotificationsService;
use App\Modules\Platform\Traits\Livewire\HasSoftDeletes;
use Closure;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;
use TallStackUi\Traits\Interactions;
use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasExport;
use Zygma\Tables\Concerns\HasPinnedRow;
use Zygma\Tables\Concerns\HasSelection;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;

class Table extends Component
{
    use HasExport, HasPinnedRow, HasSelection, HasSoftDeletes, HasTable, Interactions;

    protected string $deletePermission = 'access.users.delete';

    protected string $restorePermission = 'access.users.restore';

    protected string $modelLabel = 'platform::table.users.model';

    /** El argumento de «cambiar rol»: llega del navegador y se valida al usarlo. */
    public string $bulkRole = '';

    public string $filterEmail = '';

    public string $filterRole = '';

    public string $filterActive = '';

    /** @return list<Column> */
    protected function columns(): array
    {
        return [
            // Todas declaran ancho: sin él, el motor no sabe dónde acaba una
            // columna y no deja fijarla ni estirarla.
            Column::make(__('platform::table.users.headers.username'), 'username')->sortable()->searchable()
                ->cell()->width('11rem')->pinned()
                ->exportUsing(fn (User $user): string => $this->plainText($user->username)),
            // El nombre vive en el perfil, otra tabla: por eso la búsqueda se
            // escribe aquí y la columna no se puede ordenar.
            Column::make(__('platform::table.users.headers.name'), 'name')->width('9.5rem')->searchable(
                fn (Builder $query, string $term) => $query->orWhereHas('profile', fn (Builder $profile) => $profile
                    ->whereLike('first_name', "%{$term}%")
                    ->orWhereLike('last_name', "%{$term}%")
                ),
            )->exportUsing(fn (User $user): string => $this->plainText($user->name)),
            Column::make(__('platform::table.users.headers.email'), 'email')->sortable()->searchable()->width('15rem')
                ->exportUsing(fn (User $user): string => $this->plainText($user->email)),
            Column::make(__('platform::table.users.headers.role'), 'role')->cell()->width('8rem')
                ->exportUsing(fn (User $user): string => $this->plainText($this->roleLabel($user->roles->first()))),
            // `permissions_count` y no `permissions`: con ese nombre el conteo
            // taparía la relación que lee Spatie.
            Column::make(__('platform::table.users.headers.permissions'), 'permissions_count')->counts('permissions')
                ->cell()->width('8.25rem'),
            Column::make(__('platform::table.users.headers.status'), 'status')->cell()->width('7.75rem')
                ->exportUsing(fn (User $user): string => $this->statusLabel($user)),
            Column::action(__('platform::table.users.headers.actions'))->width('6.25rem'),
        ];
    }

    /** @return list<Filter> */
    protected function filters(): array
    {
        return [
            Filter::make(__('platform::table.users.filter_email'), 'email')
                ->using(fn (Builder $query, string $email) => $query->whereLike('email', "%{$email}%")),
            Filter::make(__('platform::table.users.headers.role'), 'role')
                ->select($this->roleOptions(...), __('platform::table.users.filter_role_all'))
                ->using(fn (Builder $query, string $role) => $query->whereRelation('roles', 'name', $role)),
            // Palabras y no `1`/`0`: un número vuelve del navegador como número
            // y la propiedad es `string`.
            Filter::make(__('platform::table.users.headers.status'), 'active')
                ->select([
                    'activo' => __('platform::table.users.status_active'),
                    'inactivo' => __('platform::table.users.status_inactive'),
                ], __('platform::table.users.filter_status_all'))
                ->using(fn (Builder $query, string $value) => $query->where('is_active', $value === 'activo')),
        ];
    }

    /** @return array<string, string> nombre => rótulo */
    protected function roleOptions(): array
    {
        return Role::query()->orderBy('display_name')->get()
            ->mapWithKeys(fn (Role $role): array => [$role->name => $this->roleLabel($role)])->all();
    }

    /** El rótulo es opcional: un rol creado por comando o por un seeder no lo trae. */
    public function roleLabel(?Model $role): string
    {
        return $role?->getAttribute('display_name') ?? $role?->getAttribute('name') ?? '';
    }

    /** @return array{column: string, direction: string} */
    protected function defaultSort(): array
    {
        return ['column' => 'username', 'direction' => 'asc'];
    }

    /** El buscador deja elegir en qué columnas mira. */
    protected function scopedSearch(): bool
    {
        return true;
    }

    /** El paquete lo saca del nombre de la clase, y aquí todas se llaman `Table`. */
    public function pageName(): string
    {
        return 'users-page';
    }

    /**
     * Ni tu propia cuenta ni las protegidas: no se listan y no se tocan.
     *
     * @return Builder<User>
     */
    protected function baseQuery(): Builder
    {
        return User::query()
            ->whereKeyNot(auth()->id())
            ->where('is_protected', false);
    }

    protected function afterSoftDelete(Model $model): void
    {
        assert($model instanceof User);

        NotificationsService::fire('user_deleted', new UserDeletedNotification($model->name));
    }

    /**
     * Lo que se está viendo: universo, búsqueda, filtros y orden. De aquí salen
     * las filas y también lo que una acción masiva puede tocar.
     *
     * @return Builder<User>
     */
    private function listedQuery(): Builder
    {
        return $this->applyTable($this->applyStatus($this->baseQuery()))->with(['roles', 'profile.media']);
    }

    /** Baja lo seleccionado. «Todo» es seleccionar las que coinciden. */
    public function exportSelected(): StreamedResponse
    {
        $this->authorize('access.users.view');

        return $this->exportCsv($this->selectedQuery($this->listedQuery()), __('platform::table.users.entity'));
    }

    /**
     * Excel ejecuta como fórmula lo que empieza así, y el nombre lo escribe
     * cualquiera que se registre.
     *
     * ponytail: se quita cuando lo haga `zygma/tables` para todas (LDT-153).
     */
    private function plainText(string $value): string
    {
        return preg_match('/^\s*[=+\-@]/', $value) === 1 ? "'{$value}" : $value;
    }

    public function activateSelected(): void
    {
        $this->setActiveSelected(true);
    }

    public function deactivateSelected(): void
    {
        $this->setActiveSelected(false);
    }

    private function setActiveSelected(bool $active): void
    {
        $this->authorize('access.users.update');

        $this->applyToSelected(
            fn (User $user): bool => $user->update(['is_active' => $active]),
            $active ? 'activated' : 'deactivated',
            'user_updated',
        );
    }

    /**
     * Quedan con los permisos del rol y nada más, igual que al cambiarlo en la
     * ficha: guardar un usuario le copia los de su rol. Dejar los de antes sería
     * cambiarle el nombre al rol y no lo que puede hacer.
     */
    public function changeRoleSelected(): void
    {
        $this->authorize('access.users.update');

        $this->validate(
            ['bulkRole' => ['required', 'string', 'exists:roles,name', new GrantableRole(auth()->user())]],
            attributes: ['bulkRole' => __('platform::table.users.headers.role')],
        );

        $role = Role::findByName($this->bulkRole);

        $this->applyToSelected(
            fn (User $user): User => $user->syncRoles([$role])->syncPermissions($role->permissions),
            'role_changed',
            'user_updated',
        );

        $this->bulkRole = '';
    }

    public function confirmDeleteSelected(): void
    {
        $this->authorize($this->deletePermission);

        $this->dialog()
            ->question(
                trans_choice('platform::table.users.bulk.delete_title', $this->currentSelectedCount()),
                $this->deleteWarning(),
            )
            ->confirm(__('platform::table.dialog.delete.confirm'), 'deleteSelected')
            ->cancel(__('platform::table.dialog.cancel'))
            ->send();
    }

    /** En «Todos» también se puede marcar a un eliminado, y ese no cambia. */
    private function currentSelectedCount(): int
    {
        return $this->hasSelection()
            ? $this->selectedQuery($this->listedQuery())->whereNull('users.deleted_at')->count()
            : 0;
    }

    public function deleteSelected(): void
    {
        $this->authorize($this->deletePermission);

        $this->applyToSelected(fn (User $user): ?bool => $user->delete(), 'deleted', 'user_deleted');
    }

    public function restoreSelected(): void
    {
        $this->authorize($this->restorePermission);

        $this->applyToSelected(fn (User $user): bool => $user->restore(), 'restored', trashed: true);
    }

    /**
     * De uno en uno y no con un `update` sobre la consulta: así cada cambio
     * deja su rastro en `audits` y respeta lo que impida el modelo.
     *
     * ponytail: corre dentro de la petición. Con miles de usuarios, a una cola.
     *
     * @param  Closure(User): mixed  $change
     * @param  string  $done  Clave de `platform::table.users.bulk`.
     * @param  'user_updated'|'user_deleted'|null  $event
     */
    private function applyToSelected(Closure $change, string $done, ?string $event = null, bool $trashed = false): void
    {
        $users = $this->selectedModels($this->listedQuery())
            ->filter(fn (Model $user): bool => $user instanceof User && $user->trashed() === $trashed);

        DB::transaction(fn () => $users->each(function (User $user) use ($change): void {
            $change($user);
        }));

        $this->clearSelection();
        $this->resetPage($this->pageName());
        $this->dispatch('bulk-done');

        if ($users->isEmpty()) {
            $this->toast()->warning(__('platform::app.error'), __('platform::table.users.bulk.nothing'))->send();

            return;
        }

        if ($event !== null) {
            NotificationsService::fire($event, new UsersChangedNotification($event, $users->count()));
        }

        $this->toast()
            ->success(__('platform::app.success'), trans_choice("platform::table.users.bulk.{$done}", $users->count()))
            ->send();
    }

    /** La insignia en pantalla y la palabra en el archivo dicen lo mismo. */
    public function statusLabel(User $user): string
    {
        return __('platform::table.users.'.match (true) {
            $user->trashed() => 'status_deleted',
            $user->is_active => 'status_active',
            default => 'status_inactive',
        });
    }

    public function render(): Factory|View
    {
        $query = $this->listedQuery();
        $users = $this->paginateTable($query);

        return view('access::users._index', [
            'headers' => $this->headers(),
            'users' => $users,
            'selectedCount' => $this->selectedCount($query),
            'currentSelectedCount' => $this->currentSelectedCount(),
            'roles' => $this->roleOptions(),
            // Sin búsqueda ni filtros: la fila fijada se queda aunque no los cumpla.
            'pinnedRow' => $this->resolvePinnedRow($this->applyStatus($this->baseQuery())),
        ]);
    }
}
