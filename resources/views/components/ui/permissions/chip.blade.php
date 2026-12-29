@props(['permission' => '', 'module' => '', 'granted' => false, 'disabled' => false, 'locked' => null, 'denied' => null])

{{-- Un permiso que no comparte columna con nadie: restaurar, administrar, los
     eventos de notificación. Lleva su etiqueta encima porque no hay
     encabezado que la diga por él. --}}
@use('App\Modules\Access\Services\PermissionCatalog')
@php
    $label = PermissionCatalog::permissionName($permission);
    $description = PermissionCatalog::permissionDescription($permission);
    $id = 'chip-'.\Illuminate\Support\Str::slug($permission);
    // `locked` trae por qué no se quita: se ve marcado y apagado. `denied`, por qué quien
    // edita no lo toca: se ve como está.
    $reason = $locked ?? $denied;
    $disabled = $disabled || $reason;
@endphp

{{--
    El input cubre la etiqueta entera en vez de ir en `sr-only`.

    Con `sr-only` queda como un punto de 1×1 px en posición absoluta, y al
    pulsar la etiqueta el navegador lo enfoca y hace `scrollIntoView` hacia él:
    el desplazamiento sube por toda la cadena de ancestros y vacía la caja del
    formulario. Las celdas de la matriz ya usaban este patrón, y por eso nunca
    fallaron; el chip era el único que se había quedado atrás.
--}}
<label @if ($reason) title="{{ $reason }}" @endif @class([
    'relative inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-colors',
    'border-line bg-panel-alt text-content-muted' => ! $locked,
    'border-content-subtle bg-panel-alt text-content' => $locked,
    'opacity-40' => $denied && ! $locked,
    'has-[:checked]:border-primary-600/45 has-[:checked]:bg-primary-500/10 has-[:checked]:text-content dark:has-[:checked]:border-primary-500/45' => ! $locked,
    'has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primary-600',
    'cursor-pointer hover:border-content-subtle hover:text-content' => ! $disabled,
])>
    <input
        type="checkbox"
        @if ($locked) checked wire:key="{{ $id }}-rol" @else wire:model.live="permissionList" wire:key="{{ $id }}" @endif
        value="{{ $permission }}"
        aria-label="{{ __('access::roles.matrix.cell', ['permission' => $label, 'module' => PermissionCatalog::moduleName($module)]) }}{{ $reason ? '. '.$reason : '' }}"
        @if ($description) aria-describedby="{{ $id }}-desc" @endif
        @disabled($disabled)
        @class(['peer absolute inset-0 opacity-0', 'cursor-pointer' => ! $disabled])
    />

    <span @class([
        'size-1.5 rounded-full bg-content-subtle transition-colors',
        'peer-checked:bg-primary-600 dark:peer-checked:bg-primary-500' => ! $locked,
    ])></span>

    {{ $label }}

    @if ($description)
        {{-- La descripción, alcanzable sin ratón. --}}
        <span id="{{ $id }}-desc" class="sr-only">{{ $description }}</span>
    @endif
</label>
