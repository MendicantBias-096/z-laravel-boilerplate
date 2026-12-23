<?php

namespace App\Modules\Access\Livewire\Users;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserDeletedNotification;
use App\Modules\Platform\Services\NotificationsService;
use App\Modules\Platform\Traits\Livewire\HasSoftDeletes;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use TallStackUi\Traits\Interactions;
use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasPinnedRow;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;

class Table extends Component
{
    use HasPinnedRow, HasSoftDeletes, HasTable, Interactions;

    protected string $deletePermission = 'access.users.delete';

    protected string $restorePermission = 'access.users.restore';

    protected string $modelLabel = 'platform::table.users.model';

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
                ->cell()->width('11rem')->pinned(),
            // El nombre vive en el perfil, otra tabla: por eso la búsqueda se
            // escribe aquí y la columna no se puede ordenar.
            Column::make(__('platform::table.users.headers.name'), 'name')->width('9.5rem')->searchable(
                fn (Builder $query, string $term) => $query->orWhereHas('profile', fn (Builder $profile) => $profile
                    ->whereLike('first_name', "%{$term}%")
                    ->orWhereLike('last_name', "%{$term}%")
                ),
            ),
            Column::make(__('platform::table.users.headers.email'), 'email')->sortable()->searchable()->width('14.5rem'),
            Column::make(__('platform::table.users.headers.role'), 'role')->cell()->width('8rem'),
            // `permissions_count` y no `permissions`: con ese nombre el conteo
            // taparía la relación que lee Spatie.
            Column::make(__('platform::table.users.headers.permissions'), 'permissions_count')->counts('permissions')
                ->cell()->width('7.5rem'),
            Column::make(__('platform::table.users.headers.status'), 'status')->cell()->width('7.75rem'),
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
        return Role::query()->orderBy('display_name')->pluck('display_name', 'name')->all();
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

    public function render(): Factory|View
    {
        $query = $this->applyTable($this->applyStatus($this->baseQuery()));

        return view('access::users._index', [
            'headers' => $this->headers(),
            'users' => $this->paginateTable($query->with(['roles', 'profile.media'])),
            // Sin búsqueda ni filtros: la fila fijada se queda aunque no los cumpla.
            'pinnedRow' => $this->resolvePinnedRow($this->applyStatus($this->baseQuery())),
        ]);
    }
}
