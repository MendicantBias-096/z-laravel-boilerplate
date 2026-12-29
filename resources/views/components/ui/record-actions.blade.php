{{--
    Las acciones de una fila con archivo (R59). Vigente: editar y archivar. Archivada:
    restaurar y eliminar. Lo que el módulo sume va en el slot, con `<x-ui.table.action>`.
--}}
@props(['row', 'editRoute', 'editPermission', 'archivePermission', 'deletePermission', 'model'])

@php
    $archived = $row->isArchived();
    $id = \Illuminate\Support\Js::from($row->id);
@endphp

<x-ui.table.actions
    :row="$row"
    :edit-route="$archived ? null : $editRoute"
    :edit-permission="$editPermission"
    :delete-permission="$archived ? $deletePermission : null"
    :soft-deletes="false"
    :model="$model"
    pinnable
>
    {{ $slot }}

    @can($archivePermission)
        @if ($archived)
            <x-ui.table.action
                icon="lucide-archive-restore"
                :label="__('platform::table.tooltips.restore', ['model' => $model])"
                wire:click="confirmRestore({{ $id }})"
                class="hover:bg-success/10 hover:text-success"
            />
        @else
            <x-ui.table.action
                icon="lucide-archive"
                :label="__('platform::table.tooltips.archive', ['model' => $model])"
                wire:click="confirmArchive({{ $id }})"
            />
        @endif
    @endcan
</x-ui.table.actions>
