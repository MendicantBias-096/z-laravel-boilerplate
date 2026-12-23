<?php

namespace App\Modules\Access\Livewire\Users;

use App\Modules\Access\Livewire\Concerns\InteractsWithCurrentUser;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserDeletedNotification;
use App\Modules\Platform\Services\NotificationsService;
use App\Modules\Platform\Traits\Livewire\HasSoftDeletes;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use TallStackUi\Traits\Interactions;
use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;

class Table extends Component
{
    use HasSoftDeletes, HasTable, Interactions, InteractsWithCurrentUser;

    protected string $modelClass = User::class;

    protected string $deletePermission = 'access.users.delete';

    protected string $restorePermission = 'access.users.restore';

    protected string $modelLabel = 'Usuario';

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

    /** El paquete lo saca del nombre de la clase, y aquí todas se llaman `Table`. */
    public function pageName(): string
    {
        return 'users-page';
    }

    public function softDelete(string|int $id): void
    {
        $this->authorize($this->deletePermission);

        $user = User::find($id);

        // El `if` sin else escondía dos casos distintos —la fila ya no existe,
        // o el usuario está protegido— bajo el mismo silencio. Sin cambio ni
        // aviso, el usuario se va convencido de que borró.
        if ($user === null) {
            $this->toast()->error(__('platform::app.error'), __('platform::app.not_found', ['model' => $this->modelLabel]))->send();

            return;
        }

        if ($user->is_protected) {
            $this->toast()->error(__('platform::app.error'), __('platform::app.user_protected'))->send();

            return;
        }

        $userName = $user->name;
        $user->delete();
        NotificationsService::fire('user_deleted', new UserDeletedNotification($userName));
        $this->toast()->success(__('platform::app.success'), __('platform::app.soft_deleted', ['model' => $this->modelLabel]))->send();
    }

    public function render(): Factory|View
    {
        $query = $this->currentUser()->can($this->restorePermission) ? User::withTrashed() : User::query();

        $query->where('id', '!=', auth()->id())
            ->where('is_protected', false)
            ->with(['roles', 'profile.media']);

        return view('access::users._index', [
            'headers' => $this->headers(),
            'users' => $this->paginateTable($this->applyTable($query)),
        ]);
    }
}
