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
 * Lo que se hace con las filas seleccionadas de una tabla con archivo: bajar,
 * archivar, restaurar y eliminar. Va encima de `HasArchive`.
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

    /** De dónde salen los títulos y los avisos: `archive_title`, `archived`… */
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

    /**
     * El motivo para no hacerlo con ninguna. Sin él, la fila que la Policy niegue se
     * queda como está y las demás siguen.
     *
     * @param  string  $ability  Lo que se le va a preguntar a la Policy.
     * @param  Collection<int, covariant Model>  $models  Las que la acción alcanza.
     */
    protected function refusedBySelection(string $ability, Collection $models): ?string
    {
        return null;
    }

    /** @param  Collection<int, covariant Model>  $models */
    private function stopsAt(string $ability, Collection $models): bool
    {
        $refused = $this->refusedBySelection($ability, $models);

        if ($refused !== null) {
            $this->toast()->error(__('platform::app.error'), $refused)->send();
        }

        return $refused !== null;
    }

    /**
     * Las elegidas de un lado del archivo. En «Todos» se marcan de los dos, y cada
     * acción toca solo las del suyo.
     *
     * @return Collection<int, covariant Model>
     */
    protected function selectedWhere(bool $archived): Collection
    {
        return $this->hasSelection()
            ? $this->whereArchived($this->selectedQuery($this->listedQuery()), $archived)->get()
            : new Collection;
    }

    /** Baja lo seleccionado. «Todo» es seleccionar las que coinciden. */
    public function exportSelected(): StreamedResponse
    {
        $this->authorize($this->viewPermission);

        return $this->exportCsv($this->selectedQuery($this->listedQuery()), __($this->entityLabel));
    }

    public function confirmArchiveSelected(): void
    {
        $this->authorize($this->archivePermission);

        $chosen = $this->selectedWhere(archived: false);

        if (! $this->stopsAt('archive', $chosen)) {
            $this->askBulk('archive', $chosen->count(), $this->archiveWarning());
        }
    }

    public function archiveSelected(): void
    {
        $this->authorize($this->archivePermission);

        $this->applyToSelected(function (Model $model): void {
            assert(method_exists($model, 'archive'));
            $model->archive();
        }, 'archived', ability: 'archive');
    }

    public function restoreSelected(): void
    {
        $this->authorize($this->archivePermission);

        $this->applyToSelected(function (Model $model): void {
            assert(method_exists($model, 'unarchive'));
            $model->unarchive();
        }, 'restored', archived: true, ability: 'restore');
    }

    public function confirmDeleteSelected(): void
    {
        $this->authorize($this->deletePermission);

        $chosen = $this->selectedWhere(archived: true);

        if ($this->stopsAt('delete', $chosen)) {
            return;
        }

        $used = app(RecordUsage::class)->among($chosen)->count();

        $this->askBulk('delete', $chosen->count(), __('platform::table.dialog.delete.bulk')
            .($used > 0 ? ' '.trans_choice('platform::table.dialog.delete.bulk_in_use', $used) : ''));
    }

    public function deleteSelected(): void
    {
        $this->authorize($this->deletePermission);

        $this->applyToSelected(fn (Model $model): ?bool => $model->delete(), 'deleted', archived: true, ability: 'delete');
    }

    /** @param  'archive'|'delete'  $action */
    private function askBulk(string $action, int $count, string $description): void
    {
        $this->dialog()
            ->question(trans_choice("{$this->bulkTexts()}.{$action}_title", $count), $description)
            ->confirm(__("platform::table.dialog.{$action}.confirm"), "{$action}Selected")
            ->cancel(__('platform::table.dialog.cancel'))
            ->send();
    }

    /** En «Todos» también se puede marcar una archivada, y esa no cambia. */
    protected function currentSelectedCount(): int
    {
        return $this->hasSelection()
            ? $this->whereArchived($this->selectedQuery($this->listedQuery()), false)->count()
            : 0;
    }

    /**
     * De una en una y no con un `update` sobre la consulta: así cada cambio
     * deja su rastro en `audits` y respeta lo que impida el modelo.
     *
     * ponytail: corre dentro de la petición. Con miles de filas, a una cola.
     *
     * @param  Closure(Model): mixed  $change
     * @param  string  $done  Clave de `bulkTexts()`.
     * @param  bool  $archived  De qué lado del archivo están las que cambia.
     * @param  string|null  $ability  Lo que se pregunta a la Policy por cada fila.
     */
    protected function applyToSelected(Closure $change, string $done, bool $archived = false, ?string $ability = null): void
    {
        $models = $this->selectedWhere($archived);

        if ($ability !== null) {
            if ($this->stopsAt($ability, $models)) {
                return;
            }

            $models = $models->filter(fn (Model $model): bool => $this->decideOn($ability, $model)->allowed());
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
