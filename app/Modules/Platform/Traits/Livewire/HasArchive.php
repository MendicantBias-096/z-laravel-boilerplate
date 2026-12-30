<?php

declare(strict_types=1);

namespace App\Modules\Platform\Traits\Livewire;

use App\Modules\Platform\Services\RecordUsage;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Zygma\Tables\Concerns\HasSelection;

/**
 * Archivar, restaurar y eliminar en una tabla de `zygma/tables`, y elegir qué se lista:
 * vigentes, archivados o todos (R59).
 *
 * Desde los vigentes se archiva; desde los archivados se restaura o se elimina. Lo
 * eliminado no sale en ninguno: el modelo lleva `Archivable`.
 *
 * El componente define:
 *   protected string $archivePermission — también restaura: 'access.users.archive'
 *   protected string $deletePermission  — p. ej. 'access.users.delete'
 *   protected string $modelLabel        — clave de traducción o texto, en singular
 *   protected function baseQuery()      — el universo de la tabla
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
trait HasArchive
{
    /**
     * Qué se lista: `activos`, `archivados` o `todos`. El primero se llama así porque es
     * el que las piezas del paquete traen por defecto.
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
     * El registro, si está dentro del alcance de la tabla y en ese lado del archivo. Si
     * no, es `null`, igual que uno que ya no existe: distinguirlos confirmaría que existe
     * a quien no debería haber podido pedirlo.
     */
    protected function findInScope(string|int $id, bool $archived = false): ?Model
    {
        return $this->whereArchived($this->baseQuery(), $archived)->whereKey($id)->first();
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function whereArchived(Builder $query, bool $archived): Builder
    {
        return $query->whereNull($query->qualifyColumn('archived_at'), not: $archived);
    }

    /** Lo propio de la tabla cuando una fila se archiva: avisar, por ejemplo. */
    protected function afterArchive(Model $model): void {}

    /** Lo mismo al eliminarla. */
    protected function afterDelete(Model $model): void {}

    /** Otro universo es otro conjunto: página 1 y selección suelta, como al filtrar. */
    public function updatedStatus(): void
    {
        $this->resultSetChanged();
    }

    /** Sin nada que hacer con lo archivado no hay selector. */
    public function canSeeArchived(): bool
    {
        return auth()->user()?->canAny([$this->archivePermission, $this->deletePermission]) ?? false;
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
        return match ($this->canSeeArchived() ? $this->status : 'activos') {
            'archivados' => $this->whereArchived($query, true),
            'todos' => $query,
            default => $this->whereArchived($query, false),
        };
    }

    public function confirmArchive(string|int $id): void
    {
        $this->authorize($this->archivePermission);

        $this->ask('archive', $id, false, fn (): string => $this->archiveWarning());
    }

    /** Lo que pasa al archivar. La tabla lo cambia si pasa algo más. */
    protected function archiveWarning(): string
    {
        return __('platform::table.dialog.archive.description');
    }

    public function archive(string|int $id): void
    {
        $this->authorize($this->archivePermission);

        $this->applyTo($id, 'archive', false, function (Model $model): void {
            assert(method_exists($model, 'archive'));
            $model->archive();
            $this->afterArchive($model);
        });
    }

    public function confirmRestore(string|int $id): void
    {
        $this->authorize($this->archivePermission);

        $this->ask('restore', $id, true, fn (): string => __('platform::table.dialog.restore.description'));
    }

    public function restore(string|int $id): void
    {
        $this->authorize($this->archivePermission);

        $this->applyTo($id, 'restore', true, function (Model $model): void {
            assert(method_exists($model, 'unarchive'));
            $model->unarchive();
        });
    }

    /** Dice cuál de los dos desenlaces toca, y por qué. */
    public function confirmDelete(string|int $id): void
    {
        $this->authorize($this->deletePermission);

        $this->ask('delete', $id, true, function (Model $model): string {
            $usage = app(RecordUsage::class);
            $uses = $usage->of($model);

            return $uses === []
                ? __('platform::table.dialog.delete.unused')
                : __('platform::table.dialog.delete.in_use', ['uses' => $usage->describe($uses)]);
        });
    }

    public function delete(string|int $id): void
    {
        $this->authorize($this->deletePermission);

        $this->applyTo($id, 'delete', true, function (Model $model): void {
            $model->delete();
            $this->afterDelete($model);
        });
    }

    /**
     * Pregunta antes de hacerlo. Lo que la Policy no permite se dice aquí, con su motivo:
     * confirmar algo para que después se niegue es hacer perder el paso.
     *
     * @param  'archive'|'restore'|'delete'  $action  La acción y la clave de sus textos.
     * @param  callable(Model): string  $description
     */
    private function ask(string $action, string|int $id, bool $archived, callable $description): void
    {
        $model = $this->findInScope($id, $archived);

        if ($model === null) {
            $this->rowNotFound();

            return;
        }

        $decision = $this->decideOn($action, $model);

        if ($decision->denied()) {
            $this->toast()->error(__('platform::app.error'), $decision->message() ?? __('platform::app.not_allowed'))->send();

            return;
        }

        $this->dialog()
            ->question(__("platform::table.dialog.{$action}.title", ['model' => __($this->modelLabel)]), $description($model))
            ->confirm(__("platform::table.dialog.{$action}.confirm"), $action, $id)
            ->cancel(__('platform::table.dialog.cancel'))
            ->send();
    }

    /**
     * @param  'archive'|'restore'|'delete'  $action
     * @param  callable(Model): void  $change
     */
    private function applyTo(string|int $id, string $action, bool $archived, callable $change): void
    {
        $model = $this->findInScope($id, $archived);

        // Entre que se pinta la fila y se confirma el diálogo pasa tiempo real, y en
        // ese hueco otra persona pudo cambiarla. Un aviso de éxito con la fila intacta
        // delante es el peor de los dos fallos: quien lo ve deja de mirar.
        if ($model === null) {
            $this->rowNotFound();

            return;
        }

        $this->decideOn($action, $model)->authorize();

        $change($model);
        $this->forgetSelected($id);

        $this->toast()->success(__('platform::app.success'), __("platform::table.done.{$action}", ['model' => __($this->modelLabel)]))->send();
    }

    /** Fuera de la selección, si la tabla la tiene: su marca seguiría contando. */
    private function forgetSelected(string|int $id): void
    {
        if (in_array(HasSelection::class, class_uses_recursive($this), true)) {
            $this->deselect($id);
        }
    }

    /**
     * Lo que diga la Policy del modelo, si opina sobre esa acción (R39): el permiso dice
     * qué puede hacer alguien, y ella, si también con este registro. Restaurar deshace un
     * archivado, así que lo decide `archive`.
     *
     * @param  string  $action  `archive`, `restore`, `delete` u otra que la Policy decida.
     */
    protected function decideOn(string $action, Model $model): Response
    {
        $ability = $action === 'restore' ? 'archive' : $action;
        $policy = Gate::getPolicyFor($model);

        return is_object($policy) && method_exists($policy, $ability) ? Gate::inspect($ability, $model) : Response::allow();
    }

    private function rowNotFound(): void
    {
        $this->toast()->error(__('platform::app.error'), __('platform::app.not_found', ['model' => __($this->modelLabel)]))->send();
    }
}
