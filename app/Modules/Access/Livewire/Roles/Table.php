<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Roles;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Notifications\RoleDeletedNotification;
use App\Modules\Access\Notifications\RolesDeletedNotification;
use App\Modules\Platform\Services\NotificationsService;
use App\Modules\Platform\Traits\Livewire\ExportsPlainText;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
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
    use ExportsPlainText, HasExport, HasPinnedRow, HasSelection, HasTable, Interactions;

    public string $filterKind = '';

    public string $filterUse = '';

    /** @return list<Column> */
    protected function columns(): array
    {
        return [
            // Todas declaran ancho: sin él, el motor no deja fijarla ni estirarla.
            Column::make(__('platform::table.roles.headers.name'), 'display_name')->sortable()->searchable()
                ->cell()->width('15rem')->pinned()
                ->exportUsing(fn (Role $role): string => $this->plainText($role->display_name ?? $role->name)),
            Column::make(__('platform::table.roles.headers.identifier'), 'name')->sortable()->searchable()
                ->cell()->width('15rem')
                ->exportUsing(fn (Role $role): string => $this->plainText($role->name)),
            Column::make(__('platform::table.roles.headers.permissions'), 'permissions_count')->counts('permissions')
                ->sortable()->cell()->width('9rem'),
            Column::make(__('platform::table.roles.headers.users'), 'users_count')->counts('assignedUsers')
                ->sortable()->width('9rem'),
            Column::action(__('platform::table.roles.headers.actions'))->width('6.25rem'),
        ];
    }

    /** @return list<Filter> */
    protected function filters(): array
    {
        return [
            Filter::make(__('platform::table.roles.filter_kind'), 'kind')
                ->select([
                    'plataforma' => __('platform::table.roles.kind_platform'),
                    'propio' => __('platform::table.roles.kind_own'),
                ], __('platform::table.roles.filter_kind_all'))
                ->using(fn (Builder $query, string $kind) => $query->where('is_protected', $kind === 'plataforma')),
            Filter::make(__('platform::table.roles.headers.users'), 'use')
                ->select([
                    'con' => __('platform::table.roles.use_with'),
                    'sin' => __('platform::table.roles.use_without'),
                ], __('platform::table.roles.filter_use_all'))
                ->using(fn (Builder $query, string $use) => $use === 'con' ? $query->has('assignedUsers') : $query->doesntHave('assignedUsers')),
        ];
    }

    /** @return array{column: string, direction: string} */
    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }

    /** El buscador deja elegir en qué columnas mira. */
    protected function scopedSearch(): bool
    {
        return true;
    }

    /** El paquete lo saca del nombre de la clase, y aquí todas se llaman `Table`. */
    public function pageName(): string
    {
        return 'roles-page';
    }

    /** @return Builder<Role> */
    private function listedQuery(): Builder
    {
        return $this->applyTable(Role::query());
    }

    /**
     * De lo seleccionado, lo que se puede borrar. Las dos condiciones que
     * `delete()` le pide a uno solo.
     *
     * @return Builder<Role>
     */
    private function deletableQuery(): Builder
    {
        return $this->selectedQuery($this->listedQuery())->where('is_protected', false)->doesntHave('assignedUsers');
    }

    /** Baja lo seleccionado. «Todo» es seleccionar los que coinciden. */
    public function exportSelected(): StreamedResponse
    {
        $this->authorize('access.roles.view');

        return $this->exportCsv($this->selectedQuery($this->listedQuery()), __('platform::table.roles.entity'));
    }

    public function confirmDeleteSelected(): void
    {
        $this->authorize('access.roles.delete');

        $deletable = $this->deletableQuery()->count();

        if ($deletable === 0) {
            $this->warnNothingToDelete();

            return;
        }

        $warning = __('platform::table.roles.bulk.delete_description');
        $kept = $this->selectedCount($this->listedQuery()) - $deletable;

        if ($kept > 0) {
            $warning .= ' '.trans_choice('platform::table.roles.bulk.delete_kept', $kept);
        }

        $this->dialog()
            ->question(trans_choice('platform::table.roles.bulk.delete_title', $deletable), $warning)
            ->confirm(__('platform::table.dialog.delete.confirm'), 'deleteSelected')
            ->cancel(__('platform::table.dialog.cancel'))
            ->send();
    }

    /** De uno en uno: así cada rol deja su rastro en `audits`. */
    public function deleteSelected(): void
    {
        $this->authorize('access.roles.delete');

        $roles = $this->deletableQuery()->get();

        DB::transaction(fn () => $roles->each(fn (Role $role): ?bool => $role->delete()));

        $this->clearSelection();
        $this->resetPage($this->pageName());

        if ($roles->isEmpty()) {
            $this->warnNothingToDelete();

            return;
        }

        NotificationsService::fire('role_deleted', new RolesDeletedNotification($roles->count()));

        $this->toast()
            ->success(__('platform::app.success'), trans_choice('platform::table.roles.bulk.deleted', $roles->count()))
            ->send();
    }

    private function warnNothingToDelete(): void
    {
        $this->toast()->warning(__('platform::app.role_delete_error'), __('platform::table.roles.bulk.nothing'))->send();
    }

    public function confirmDelete(string|int $id): void
    {
        $this->authorize('access.roles.delete');

        $role = Role::findOrFail($id);

        if ($role->is_protected) {
            $this->toast()->error(__('platform::app.role_delete_error'), __('platform::app.role_delete_protected', ['name' => $role->display_name]))->send();

            return;
        }

        if ($role->assignedUsers()->exists()) {
            $this->toast()->error(__('platform::app.role_delete_error'), __('platform::app.role_delete_has_users', ['name' => $role->display_name]))->send();

            return;
        }

        $this->dialog()
            ->question(__('platform::app.role_delete_title'), __('platform::app.role_delete_desc', ['name' => $role->display_name]))
            ->confirm(__('platform::app.role_delete_confirm'), 'delete', $id)
            ->cancel(__('platform::app.role_delete_cancel'))
            ->send();
    }

    public function delete(string|int $id): void
    {
        $this->authorize('access.roles.delete');

        $role = Role::find($id);

        // Dos causas distintas, y el usuario necesita distinguirlas: una la
        // arregla él quitando usuarios del rol, la otra no. Antes las dos
        // acababan en el mismo `return` mudo y el diálogo se cerraba como si
        // hubiera funcionado.
        if ($role === null) {
            $this->toast()->error(__('platform::app.error'), __('platform::app.not_found', ['model' => 'Rol']))->send();

            return;
        }

        if ($role->is_protected) {
            $this->toast()->error(__('platform::app.role_delete_error'), __('platform::app.role_delete_protected', ['name' => $role->display_name]))->send();

            return;
        }

        if ($role->assignedUsers()->exists()) {
            $this->toast()->error(__('platform::app.role_delete_error'), __('platform::app.role_delete_has_users', ['name' => $role->display_name]))->send();

            return;
        }

        $roleName = $role->display_name ?? $role->name;
        $role->delete();
        $this->deselect($id);

        NotificationsService::fire('role_deleted', new RoleDeletedNotification($roleName));

        $this->toast()->success(__('platform::app.role_deleted'), __('platform::app.role_deleted_desc'))->send();
    }

    public function render(): Factory|View
    {
        $query = $this->listedQuery();
        $roles = $this->paginateTable($query);

        return view('access::roles._index', [
            'headers' => $this->headers(),
            'roles' => $roles,
            'selectedCount' => $this->selectedCount($query),
            // Sin búsqueda ni filtros: la fila fijada se queda aunque no los cumpla.
            'pinnedRow' => $this->resolvePinnedRow(Role::query()),
        ]);
    }
}
