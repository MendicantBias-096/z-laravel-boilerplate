<?php

declare(strict_types=1);

namespace App\Modules\Platform\Traits\Livewire;

use App\Modules\Platform\Services\RecordUsage;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lo que se hace con las filas seleccionadas de una tabla con papelera: bajar,
 * eliminar y restaurar. Va encima de `HasSoftDeletes`.
 *
 * El componente define además:
 *   protected string $viewPermission  — p. ej. 'access.users.view'
 *   protected string $entityLabel     — clave de traducción o texto, en plural
 *
 * Y usa también `HasExport` y `HasSelection` de `zygma/tables`.
 */
trait HasBulkActions
{
    /**
     * Lo que se está viendo: universo, búsqueda, filtros y orden. De aquí salen
     * las filas y también lo que una acción masiva puede tocar.
     *
     * @return Builder<covariant Model>
     */
    protected function listedQuery(): Builder
    {
        return $this->applyTable($this->applyStatus($this->baseQuery()));
    }

    /** De dónde salen los avisos: `delete_title`, `deleted`, `restored` y `nothing`. */
    protected function bulkTexts(): string
    {
        return 'platform::table.bulk';
    }

    /**
     * Lo propio de la tabla cuando cambian varias: avisar, por ejemplo.
     *
     * @param  string  $done  La clave de `bulkTexts()` con la que se anunció.
     */
    protected function afterBulk(string $done, int $count): void {}

    /** Baja lo seleccionado. «Todo» es seleccionar las que coinciden. */
    public function exportSelected(): StreamedResponse
    {
        $this->authorize($this->viewPermission);

        return $this->exportCsv($this->selectedQuery($this->listedQuery()), __($this->entityLabel));
    }

    public function confirmDeleteSelected(): void
    {
        $this->authorize($this->deletePermission);

        $current = $this->hasSelection()
            ? $this->selectedModels($this->listedQuery())->whereNull('deleted_at')
            : new Collection;
        $kept = app(RecordUsage::class)->among($current)->count();

        if ($kept > 0 && $kept === $current->count()) {
            $this->toast()->warning(__('platform::table.in_use.title'), __('platform::table.in_use.nothing'))->send();

            return;
        }

        $this->dialog()
            ->question(
                trans_choice("{$this->bulkTexts()}.delete_title", $current->count() - $kept),
                $this->deleteWarning().($kept > 0 ? ' '.trans_choice('platform::table.in_use.kept', $kept) : ''),
            )
            ->confirm(__('platform::table.dialog.delete.confirm'), 'deleteSelected')
            ->cancel(__('platform::table.dialog.cancel'))
            ->send();
    }

    /** En «Todos» también se puede marcar una eliminada, y esa no cambia. */
    protected function currentSelectedCount(): int
    {
        if (! $this->hasSelection()) {
            return 0;
        }

        $query = $this->selectedQuery($this->listedQuery());

        return $query->whereNull($query->qualifyColumn('deleted_at'))->count();
    }

    public function deleteSelected(): void
    {
        $this->authorize($this->deletePermission);

        $this->applyToSelected(fn (Model $model): ?bool => $model->delete(), 'deleted', ability: 'delete');
    }

    public function restoreSelected(): void
    {
        $this->authorize($this->restorePermission);

        $this->applyToSelected(function (Model $model): void {
            assert(method_exists($model, 'restore'));
            $model->restore();
        }, 'restored', trashed: true, ability: 'restore');
    }

    /**
     * De una en una y no con un `update` sobre la consulta: así cada cambio
     * deja su rastro en `audits` y respeta lo que impida el modelo.
     *
     * ponytail: corre dentro de la petición. Con miles de filas, a una cola.
     *
     * @param  Closure(Model): mixed  $change
     * @param  string  $done  Clave de `bulkTexts()`.
     * @param  string|null  $ability  Lo que se pregunta a la Policy: la fila que niegue se queda como está.
     */
    protected function applyToSelected(Closure $change, string $done, bool $trashed = false, ?string $ability = null): void
    {
        $models = $this->selectedModels($this->listedQuery())
            ->filter(fn (Model $model): bool => ($model->getAttribute('deleted_at') !== null) === $trashed)
            ->filter(fn (Model $model): bool => $ability === null || $this->recordAllows($ability, $model));

        if ($ability === 'delete') {
            $models = $models->diff(app(RecordUsage::class)->among($models));
        }

        DB::transaction(fn () => $models->each(function (Model $model) use ($change): void {
            $change($model);
        }));

        $this->clearSelection();
        $this->resetPage($this->pageName());
        $this->dispatch('bulk-done');

        if ($models->isEmpty()) {
            $this->toast()->warning(__('platform::app.error'), __("{$this->bulkTexts()}.nothing"))->send();

            return;
        }

        $this->afterBulk($done, $models->count());

        $this->toast()
            ->success(__('platform::app.success'), trans_choice("{$this->bulkTexts()}.{$done}", $models->count()))
            ->send();
    }
}
