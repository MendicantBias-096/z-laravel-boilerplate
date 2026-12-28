<?php

declare(strict_types=1);

namespace App\Modules\Platform\Traits\Livewire;

use App\Modules\Platform\Services\RecordUsage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Gate;
use Zygma\Tables\Concerns\HasSelection;

/**
 * Eliminar, restaurar y elegir qué se lista —vigentes, eliminados o todos— en
 * una tabla de `zygma/tables`.
 *
 * El componente define:
 *   protected string $deletePermission   — p. ej. 'access.users.delete'
 *   protected string $restorePermission  — p. ej. 'access.users.restore'
 *   protected string $modelLabel         — clave de traducción o texto, en singular
 *   protected function baseQuery()       — el universo de la tabla
 *
 * Y usa también `Zygma\Tables\Concerns\HasTable` y `TallStackUi\Traits\Interactions`.
 *
 * El id viaja como `string|int` porque no todos los modelos numeran igual: unos
 * usan entero autoincremental y otros UUID o ULID. Llega como texto desde el
 * navegador, así que tipado `int` una clave no numérica o revienta con
 * `TypeError` (PHP 8.5) o —en versiones anteriores— llegaba convertida a `0`,
 * `find(0)` no encontraba nada y el toast de éxito salía igual: el botón
 * parecía funcionar y la fila seguía ahí (DAYA-237, LDT-6).
 */
trait HasSoftDeletes
{
    /**
     * Qué se lista: `activos`, `eliminados` o `todos`. Los tres valores son los
     * que entienden las piezas del paquete (`x-ui.table.status` y `.empty`).
     *
     * No es un filtro más y por eso vive fuera de su panel: un filtro acota el
     * conjunto, esto cambia de qué conjunto se habla.
     */
    public string $status = 'activos';

    /**
     * El universo de la tabla: lo que se lista, y por tanto lo que se puede tocar.
     *
     * Abstracto a propósito (ZBLP-15). Las acciones buscaban el registro con
     * `Modelo::find($id)`, que no sabe qué filas se ven: con permiso, un id
     * editado en el navegador llegaba a cualquiera, incluida tu propia cuenta.
     * Un valor por defecto heredaría ese fallo en silencio; así, que falte se
     * nota al componer la clase.
     *
     * @return Builder<covariant Model>
     */
    abstract protected function baseQuery(): Builder;

    /**
     * El registro, si está dentro del alcance de la tabla. Fuera de él es
     * `null`, igual que uno que ya no existe: distinguirlos confirmaría que
     * existe a quien no debería haber podido pedirlo.
     */
    protected function findInScope(string|int $id, bool $withTrashed = false): ?Model
    {
        $query = $this->baseQuery();

        return ($withTrashed ? $this->includingTrashed($query) : $query)->whereKey($id)->first();
    }

    /**
     * Lo mismo que `withTrashed()`, que el modelo añade al vuelo y el análisis
     * estático no ve desde un `Builder` cualquiera.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function includingTrashed(Builder $query): Builder
    {
        return $query->withoutGlobalScope(SoftDeletingScope::class);
    }

    /** Lo propio de la tabla cuando una fila se elimina: avisar, por ejemplo. */
    protected function afterSoftDelete(Model $model): void {}

    /** Otro universo es otro conjunto: página 1 y selección suelta, como al filtrar. */
    public function updatedStatus(): void
    {
        $this->resultSetChanged();
    }

    /** Sin permiso de restaurar no hay selector: lo eliminado no se podría ni tocar. */
    public function canRestore(): bool
    {
        return auth()->user()?->can($this->restorePermission) ?? false;
    }

    /**
     * Acota al universo elegido. Vuelve a preguntar el permiso porque `$status`
     * llega del navegador: esconder el selector no impide mandarlo.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applyStatus(Builder $query): Builder
    {
        return match ($this->canRestore() ? $this->status : 'activos') {
            'eliminados' => $this->includingTrashed($query)->whereNotNull($query->qualifyColumn('deleted_at')),
            'todos' => $this->includingTrashed($query),
            default => $query,
        };
    }

    public function confirmDelete(string|int $id): void
    {
        $this->authorize($this->deletePermission);

        $model = $this->findInScope($id);

        if ($model !== null && $this->warnIfInUse($model)) {
            return;
        }

        $this->dialog()
            ->question(
                __('platform::table.dialog.delete.title', ['model' => __($this->modelLabel)]),
                $this->deleteWarning(),
            )
            ->confirm(__('platform::table.dialog.delete.confirm'), 'softDelete', $id)
            ->cancel(__('platform::table.dialog.cancel'))
            ->send();
    }

    /** Fuera de la selección, si la tabla la tiene: su marca seguiría contando. */
    private function forgetSelected(string|int $id): void
    {
        if (in_array(HasSelection::class, class_uses_recursive($this), true)) {
            $this->deselect($id);
        }
    }

    /** Lo que pasa al eliminar, dicho a quien lo hace: no todos pueden restaurar. */
    protected function deleteWarning(): string
    {
        return $this->canRestore()
            ? __('platform::table.dialog.delete.description')
            : __('platform::table.dialog.delete.description_without_restore');
    }

    public function softDelete(string|int $id): void
    {
        $this->authorize($this->deletePermission);

        $model = $this->findInScope($id);

        // Entre que se pinta la fila y se confirma el diálogo pasa tiempo real,
        // y en ese hueco otro usuario pudo borrarla. Con `find($id)?->delete()`
        // el toast de éxito salía igual con la fila intacta delante: el peor de
        // los dos fallos posibles, porque el usuario deja de mirar.
        if ($model === null) {
            $this->rowNotFound();

            return;
        }

        $this->authorizeRecord('delete', $model);

        if ($this->warnIfInUse($model)) {
            return;
        }

        $model->delete();
        $this->afterSoftDelete($model);
        $this->forgetSelected($id);

        $this->toast()->success(__('platform::app.success'), __('platform::app.soft_deleted', ['model' => __($this->modelLabel)]))->send();
    }

    public function confirmRestore(string|int $id): void
    {
        $this->authorize($this->restorePermission);

        $this->dialog()
            ->question(
                __('platform::table.dialog.restore.title', ['model' => __($this->modelLabel)]),
                __('platform::table.dialog.restore.description'),
            )
            ->confirm(__('platform::table.dialog.restore.confirm'), 'restore', $id)
            ->cancel(__('platform::table.dialog.cancel'))
            ->send();
    }

    public function restore(string|int $id): void
    {
        $this->authorize($this->restorePermission);

        $model = $this->findInScope($id, withTrashed: true);

        if ($model === null) {
            $this->rowNotFound();

            return;
        }

        $this->authorizeRecord('restore', $model);
        assert(method_exists($model, 'restore'));
        $model->restore();
        $this->forgetSelected($id);

        $this->toast()->success(__('platform::app.success'), __('platform::app.restored', ['model' => __($this->modelLabel)]))->send();
    }

    /**
     * Lo que diga la Policy del modelo, si opina sobre esa acción (R39): el
     * permiso dice qué puede hacer alguien, y ella, si también con este registro.
     */
    protected function recordAllows(string $ability, Model $model): bool
    {
        $policy = Gate::getPolicyFor($model);

        return ! is_object($policy) || ! method_exists($policy, $ability) || Gate::allows($ability, $model);
    }

    private function authorizeRecord(string $ability, Model $model): void
    {
        if (! $this->recordAllows($ability, $model)) {
            throw new AuthorizationException;
        }
    }

    /** El modelo también lo impide; aquí se dice por qué, y sin preguntar antes (R59). */
    private function warnIfInUse(Model $model): bool
    {
        $uses = app(RecordUsage::class)->of($model);

        if ($uses === []) {
            return false;
        }

        $this->toast()->error(__('platform::table.in_use.title'), __('platform::table.in_use.description', [
            'uses' => app(RecordUsage::class)->describe($uses),
        ]))->send();

        return true;
    }

    private function rowNotFound(): void
    {
        $this->toast()->error(__('platform::app.error'), __('platform::app.not_found', ['model' => __($this->modelLabel)]))->send();
    }
}
