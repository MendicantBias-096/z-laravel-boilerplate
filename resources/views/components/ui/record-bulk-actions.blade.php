{{-- Lo mismo que `<x-ui.record-actions>` con las filas seleccionadas, según lo que se lista. --}}
@props(['status', 'archivePermission', 'deletePermission'])

@can($archivePermission)
    @if ($status !== 'archivados')
        <x-ui.table.menu-item icon="lucide-archive" wire:click="confirmArchiveSelected">
            {{ __('platform::table.bulk.archive') }}
        </x-ui.table.menu-item>
    @endif

    @if ($status !== 'activos')
        <x-ui.table.menu-item icon="lucide-archive-restore" wire:click="restoreSelected">
            {{ __('platform::table.bulk.restore') }}
        </x-ui.table.menu-item>
    @endif
@endcan

@if ($status !== 'activos')
    @can($deletePermission)
        <x-ui.table.menu-item icon="lucide-trash-2" danger wire:click="confirmDeleteSelected">
            {{ __('platform::table.bulk.delete') }}
        </x-ui.table.menu-item>
    @endcan
@endif
