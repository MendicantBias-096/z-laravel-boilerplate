<?php

declare(strict_types=1);

namespace App\Modules\Access\Traits\Livewire;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Services\FieldMerge;
use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Access\Services\RecordEdits;
use App\Modules\Access\Services\RecordSnapshot;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Dos personas con el mismo registro abierto. Al guardar se junta lo de las dos; si
 * ambas cambiaron lo mismo se pregunta cuál se queda, un campo a la vez. Cada respuesta
 * vuelve a guardar y a comparar, y lo que alguien guarde mientras tanto también se
 * pregunta.
 *
 * El componente declara `public User|Role|null $record`, llama a `startEditing()` al
 * abrir y a `joinsChanges()` al guardar, antes de validar. Lo pintan
 * `<x-access::clash>`, `<x-access::saved-strip>` y `<x-access::people-here>`.
 *
 * @phpstan-import-type Fields from FieldMerge
 */
trait HasSharedEditing
{
    /** @var Fields Lo que había al abrir, o la última vez que se trajo lo nuevo. */
    #[Locked]
    public array $opened = [];

    /** @var array{field: string, theirs: string|bool, remaining: int}|null */
    #[Locked]
    public ?array $clash = null;

    /** @return Fields Lo que dice ahora el formulario. */
    abstract protected function typed(): array;

    /** @param  Fields  $fields */
    abstract protected function fillWith(array $fields): void;

    abstract protected function currentUser(): User;

    /** Lo propio que no se compara, como una contraseña escrita. */
    protected function hasMoreToSave(): bool
    {
        return false;
    }

    /** Cierra la pregunta sin guardar. Lo escrito se queda. */
    public function keepEditing(): void
    {
        $this->clash = null;
    }

    public function keepMine(): void
    {
        $this->settle(false);
    }

    public function takeTheirs(): void
    {
        $this->settle(true);
    }

    /** Trae lo que guardó la otra persona sin tocar lo que uno lleva escrito. */
    public function bringChanges(): void
    {
        $this->authorize('change', $this->record);
        [$stored, $merged] = $this->merge();

        $this->fillWith($merged['values']);

        // Los cruzados cuentan aún como cambiados por los dos: se pregunta al guardar.
        foreach ($merged['clashes'] as $field) {
            $stored[$field] = $this->opened[$field] ?? false;
        }

        $this->opened = $stored;

        $clashing = array_map($this->fieldLabel(...), $merged['clashes']);
        $this->toast()->info(__('access::editing.brought'), $clashing === []
            ? __('access::editing.brought_desc')
            : trans_choice('access::editing.brought_clash', count($clashing), ['fields' => implode(', ', $clashing)]))->send();
    }

    /**
     * Lo que necesita `sharedEditing()` en el navegador. Sin canal no se conecta: es un
     * alta, o quien mira no puede editarlo.
     *
     * @return array{channel: string|null, me: int, locale: string, texts: array<string, string>, fields: array<string, string>}
     */
    #[Computed]
    public function sharedEditing(): array
    {
        return [
            'channel' => $this->record !== null && $this->currentUser()->can('change', $this->record) ? RecordEdits::channel($this->record) : null,
            'me' => $this->currentUser()->id,
            'locale' => app()->getLocale(),
            'texts' => ['here' => __('access::editing.here'), 'saved' => __('access::editing.saved'), 'saved_by_me' => __('access::editing.saved_by_me')],
            'fields' => __('access::editing.fields'),
        ];
    }

    /**
     * La pregunta abierta, como se lee.
     *
     * @return array{field: string, before: string, theirs: string, mine: string, remaining: int, who: User|null, when: string|null, own: bool}|null
     */
    #[Computed]
    public function clashDetails(): ?array
    {
        if ($this->clash === null || $this->record === null) {
            return null;
        }

        ['field' => $field, 'theirs' => $theirs] = $this->clash;
        $last = RecordEdits::lastOn($this->record, $field, $theirs);

        return [
            'field' => $this->fieldLabel($field),
            'before' => $this->fieldText($field, $this->opened[$field] ?? false),
            'theirs' => $this->fieldText($field, $theirs),
            'mine' => $this->fieldText($field, $this->typed()[$field] ?? false),
            'remaining' => $this->clash['remaining'],
            'who' => $last['user'] ?? null,
            'when' => $last === null ? null : $last['at']->diffForHumans(['options' => Carbon::JUST_NOW]),
            'own' => $last !== null && $last['user']->is($this->currentUser()),
        ];
    }

    protected function startEditing(): void
    {
        assert($this->record !== null);
        $this->opened = RecordSnapshot::of($this->record);
        $this->fillWith($this->opened);
    }

    /** Deja en el formulario lo de las dos. Con un cruce pregunta y devuelve `false`. */
    protected function joinsChanges(): bool
    {
        if ($this->record === null) {
            return true;
        }

        [$stored, $merged] = $this->merge();

        if ($merged['clashes'] !== []) {
            $field = $merged['clashes'][0];
            $this->clash = ['field' => $field, 'theirs' => $stored[$field] ?? false, 'remaining' => count($merged['clashes']) - 1];

            return false;
        }

        $this->opened = $stored;

        if (FieldMerge::changed($this->typed(), $merged['values']) !== []) {
            $this->fillWith($merged['values']);
        }

        return true;
    }

    /** Alguien guardó entre comparar y escribir: se lee otra vez y se reintenta. */
    protected function saveAgain(): void
    {
        $this->record?->refresh();
        unset($this->beyondReach, $this->canChange);
        app()->call([$this, 'save']);
    }

    private function settle(bool $takeTheirs): void
    {
        [$clash, $this->clash] = [$this->clash, null];

        // Un doble clic llega aquí sin pregunta abierta.
        if ($clash === null) {
            return;
        }

        $this->opened[$clash['field']] = $clash['theirs'];

        if ($takeTheirs) {
            $this->fillWith([...$this->typed(), $clash['field'] => $clash['theirs']]);

            if (FieldMerge::changed($this->opened, $this->typed()) === [] && ! $this->hasMoreToSave()) {
                $this->joinsChanges();
                $this->toast()->info(__('access::editing.clash.stayed'), __('access::editing.clash.stayed_desc'))->send();

                return;
            }
        }

        app()->call([$this, 'save']);
    }

    /** @return array{0: Fields, 1: array{values: Fields, clashes: list<string>}} */
    private function merge(): array
    {
        assert($this->record !== null);
        $stored = RecordSnapshot::of($this->record);

        return [$stored, FieldMerge::merge($this->opened, $stored, $this->typed())];
    }

    private function fieldLabel(string $field): string
    {
        $permission = RecordSnapshot::permissionOf($field);

        return $permission === null
            ? __("access::editing.fields.{$field}")
            : __('access::editing.fields.permission', ['permission' => PermissionCatalog::label($permission)]);
    }

    private function fieldText(string $field, string|bool $value): string
    {
        return match (true) {
            RecordSnapshot::permissionOf($field) !== null => match (true) {
                $value === false => __('access::editing.values.without'),
                $value === true => __('access::editing.values.no_expiry'),
                default => __('access::editing.values.until', ['date' => Carbon::parse($value)->isoFormat('LL')]),
            },
            is_bool($value) => __('access::editing.values.'.($value ? 'active' : 'inactive')),
            $value === '' => __($field === 'role' ? 'access::editing.values.no_role' : 'access::editing.values.empty'),
            $field === 'role' => Role::query()->where('name', $value)->value('display_name') ?? $value,
            default => $value,
        };
    }
}
