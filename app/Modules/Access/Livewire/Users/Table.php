<?php

namespace App\Modules\Access\Livewire\Users;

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
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;

class Table extends Component
{
    use HasSoftDeletes, HasTable, Interactions;

    protected string $deletePermission = 'access.users.delete';

    protected string $restorePermission = 'access.users.restore';

    protected string $modelLabel = 'platform::table.users.model';

    public string $filterEmail = '';

    /** @return list<Column> */
    protected function columns(): array
    {
        return [
            Column::make('', 'photo')->cell(),
            Column::make(__('platform::table.users.headers.username'), 'username')->sortable()->searchable(),
            // El nombre vive en el perfil, otra tabla: por eso la búsqueda se
            // escribe aquí y la columna no se puede ordenar.
            Column::make(__('platform::table.users.headers.name'), 'name')->searchable(
                fn (Builder $query, string $term) => $query->orWhereHas('profile', fn (Builder $profile) => $profile
                    ->whereLike('first_name', "%{$term}%")
                    ->orWhereLike('last_name', "%{$term}%")
                ),
            ),
            Column::make(__('platform::table.users.headers.email'), 'email')->sortable()->searchable(),
            Column::make(__('platform::table.users.headers.role'), 'role')->cell(),
            // `permissions_count` y no `permissions`: con ese nombre el conteo
            // taparía la relación que lee Spatie.
            Column::make(__('platform::table.users.headers.permissions'), 'permissions_count')->counts('permissions')->cell(),
            Column::make(__('platform::table.users.headers.status'), 'status')->cell(),
            Column::action(__('platform::table.users.headers.actions')),
        ];
    }

    /** @return list<Filter> */
    protected function filters(): array
    {
        return [
            Filter::make(__('platform::table.users.filter_email'), 'email')
                ->using(fn (Builder $query, string $email) => $query->whereLike('email', "%{$email}%")),
        ];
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
        ]);
    }
}
