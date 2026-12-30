<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Users;

use App\Modules\Access\Livewire\Concerns\InteractsWithCurrentUser;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserDeletedNotification;
use App\Modules\Access\Notifications\UsersChangedNotification;
use App\Modules\Access\Rules\GrantableRole;
use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Platform\Services\NotificationsService;
use App\Modules\Platform\Traits\Livewire\ExportsPlainText;
use App\Modules\Platform\Traits\Livewire\HasArchive;
use App\Modules\Platform\Traits\Livewire\HasBulkActions;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use TallStackUi\Traits\Interactions;
use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasExport;
use Zygma\Tables\Concerns\HasPinnedRow;
use Zygma\Tables\Concerns\HasSelection;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;

class Table extends Component
{
    use ExportsPlainText, HasArchive, HasBulkActions, HasExport, HasPinnedRow, HasSelection, HasTable, Interactions, InteractsWithCurrentUser;

    protected string $viewPermission = 'access.users.view';

    protected string $archivePermission = 'access.users.archive';

    protected string $deletePermission = 'access.users.delete';

    protected string $modelLabel = 'access::users.table.model';

    protected string $entityLabel = 'access::users.table.entity';

    /** El argumento de «cambiar rol»: llega del navegador y se valida al usarlo. */
    public string $bulkRole = '';

    public string $filterEmail = '';

    public string $filterRole = '';

    public string $filterActive = '';

    public string $filterExtras = '';

    /** @return list<Column> */
    protected function columns(): array
    {
        return [
            // Todas declaran ancho: sin él, el motor no sabe dónde acaba una
            // columna y no deja fijarla ni estirarla.
            Column::make(__('access::users.table.headers.username'), 'username')->sortable()->searchable()
                ->cell()->width('11rem')->pinned()
                ->exportUsing(fn (User $user): string => $this->plainText($user->username)),
            // El nombre vive en el perfil, otra tabla: por eso la búsqueda se
            // escribe aquí y la columna no se puede ordenar.
            Column::make(__('access::users.table.headers.name'), 'name')->width('9.5rem')->searchable(
                fn (Builder $query, string $term) => $query->orWhereHas('profile', fn (Builder $profile) => $profile
                    ->whereLike('first_name', "%{$term}%")
                    ->orWhereLike('last_name', "%{$term}%")
                ),
            )->exportUsing(fn (User $user): string => $this->plainText($user->name)),
            Column::make(__('access::users.table.headers.email'), 'email')->sortable()->searchable()->width('15rem')
                ->exportUsing(fn (User $user): string => $this->plainText($user->email)),
            Column::make(__('access::users.table.headers.role'), 'role')->cell()->width('8rem')
                ->exportUsing(fn (User $user): string => $this->plainText($this->roleLabel($user->roles->first()))),
            // Lo que tiene aparte de su rol: quien no debería tenerlo salta a la vista.
            Column::make(__('access::users.table.headers.extras'), 'extra_permissions_count')->counts('extraPermissions')
                ->sortable()->cell()->width('10.5rem'),
            Column::make(__('access::users.table.headers.status'), 'status')->cell()->width('7.75rem')
                ->exportUsing(fn (User $user): string => $this->statusLabel($user)),
            Column::action(__('access::users.table.headers.actions'))->width('6.25rem'),
        ];
    }

    /** @return list<Filter> */
    protected function filters(): array
    {
        return [
            Filter::make(__('access::users.table.filter_email'), 'email')
                ->using(fn (Builder $query, string $email) => $query->whereLike('email', "%{$email}%")),
            Filter::make(__('access::users.table.headers.role'), 'role')
                ->select($this->roleOptions(...), __('access::users.table.filter_role_all'))
                ->using(fn (Builder $query, string $role) => $query->whereRelation('roles', 'name', $role)),
            // Palabras y no `1`/`0`: un número vuelve del navegador como número
            // y la propiedad es `string`.
            Filter::make(__('access::users.table.headers.status'), 'active')
                ->select([
                    'activo' => __('access::users.table.status_active'),
                    'inactivo' => __('access::users.table.status_inactive'),
                ], __('access::users.table.filter_status_all'))
                ->using(fn (Builder $query, string $value) => $query->where('is_active', $value === 'activo')),
            Filter::make(__('access::users.table.headers.extras'), 'extras')
                ->select([
                    'con' => __('access::users.table.extras_with'),
                    'vencen' => __('access::users.table.extras_expiring'),
                    'sin' => __('access::users.table.extras_without'),
                ], __('access::users.table.filter_extras_all'))
                ->using(fn (Builder $query, string $value) => match ($value) {
                    'sin' => $query->doesntHave('extraPermissions'),
                    'vencen' => $query->whereHas('extraPermissions', fn (Builder $extra) => $extra
                        ->where('model_has_permissions.expires_on', '<=', today()->addDays(7)->toDateString())),
                    default => $query->has('extraPermissions'),
                }),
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

    protected function archiveWarning(): string
    {
        return __('access::users.table.archive_warning');
    }

    protected function afterArchive(Model $model): void
    {
        $this->notifyRemoval($model, 'user_archived');
    }

    protected function afterDelete(Model $model): void
    {
        $this->notifyRemoval($model, 'user_deleted');
    }

    /** @param  'user_archived'|'user_deleted'  $event */
    private function notifyRemoval(Model $model, string $event): void
    {
        assert($model instanceof User);

        NotificationsService::fire($event, new UserDeletedNotification($model->name, $event));
    }

    /** @return Builder<User> */
    protected function listedQuery(): Builder
    {
        return $this->applyTable($this->applyStatus($this->baseQuery()))->with(['roles', 'profile.media', 'extraPermissions']);
    }

    protected function bulkTexts(): string
    {
        return 'access::users.table.bulk';
    }

    /** Restaurar no avisa: tampoco lo hace restaurar uno solo. */
    protected function afterBulk(string $done, int $count): void
    {
        if ($done !== 'restored') {
            $event = in_array($done, ['archived', 'deleted'], true) ? "user_{$done}" : 'user_updated';

            NotificationsService::fire($event, new UsersChangedNotification($event, $count));
        }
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

        if (($refused = $this->refusedBySelection()) !== null) {
            $this->toast()->error(__('platform::app.error'), $refused)->send();

            return;
        }

        $this->applyToSelected(
            fn (Model $user): bool => $user->update(['is_active' => $active]),
            $active ? 'activated' : 'deactivated',
        );
    }

    /** Con uno que no se puede cambiar no se cambia a ninguno: se dice quién es. */
    private function refusedBySelection(): ?string
    {
        $refused = $this->selectedModels($this->listedQuery())
            ->loadMissing(['roles.permissions', 'permissions', 'profile'])
            // A los archivados no les toca ninguna de estas acciones.
            ->reject(fn (Model $user): bool => $user->getAttribute('archived_at') !== null || $this->currentUser()->can('change', $user));

        return $refused->isEmpty() ? null : trans_choice('access::users.table.bulk.beyond', $refused->count(), [
            'names' => $refused->take(3)->pluck('name')->join(', '),
        ]);
    }

    /** Pierde lo que daba el rol anterior y conserva lo que tiene aparte. */
    public function changeRoleSelected(): void
    {
        $this->authorize('access.users.update');

        $this->validate(
            ['bulkRole' => ['required', 'string', 'exists:roles,name', new GrantableRole(auth()->user())]],
            attributes: ['bulkRole' => __('access::users.table.headers.role')],
        );

        if (($refused = $this->refusedBySelection()) !== null) {
            $this->addError('bulkRole', $refused);

            return;
        }

        $role = Role::findByName($this->bulkRole);

        $this->applyToSelected(function (Model $user) use ($role): void {
            assert($user instanceof User);
            // Spatie vuelve a leer los roles de cada quien después de quitárselos.
            $user->preventsLazyLoading = false;
            $user->syncRoles([$role]);
        }, 'role_changed');

        $this->bulkRole = '';
    }

    /** Cuáles tiene aparte de su rol, y hasta cuándo. */
    public function extrasSummary(User $user): string
    {
        return $user->extraPermissions->map(function (Permission $own): string {
            $until = $own->getRelationValue('pivot')->expires_on;

            return PermissionCatalog::label($own->name).($until === null ? '' : ' ('.$this->untilLabel($until).')');
        })->implode(', ');
    }

    public function untilLabel(string $day): string
    {
        return __('access::users.table.extras_until', ['date' => Carbon::parse($day)->isoFormat('D MMM YYYY')]);
    }

    /** La insignia en pantalla y la palabra en el archivo dicen lo mismo. */
    public function statusLabel(User $user): string
    {
        return __('access::users.table.'.match (true) {
            $user->isArchived() => 'status_archived',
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
