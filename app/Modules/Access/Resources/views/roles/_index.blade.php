@php $activeFilters = $this->activeFilterCount(); @endphp

<div x-data="{ showFilters: false }">

    <x-ui.table.toolbar filters :active="$activeFilters">
        <x-slot:bulk>
            <x-ui.table.selection :count="$selectedCount" :total="$roles->total()" :selecting-all="$selectingAll">
                <x-slot:export>
                    <x-ui.table.menu-item icon="lucide-file-spreadsheet" wire:click="exportSelected">
                        {{ __('platform::table.bulk.export_csv') }}
                    </x-ui.table.menu-item>
                </x-slot:export>

                @can('access.roles.delete')
                    <x-ui.table.menu-item icon="lucide-trash-2" danger wire:click="confirmDeleteSelected">
                        {{ __('platform::table.roles.bulk.delete') }}
                    </x-ui.table.menu-item>
                @endcan
            </x-ui.table.selection>
        </x-slot:bulk>

        <x-slot:columns>
            <x-ui.table.columns :headers="$headers" />
        </x-slot:columns>

        <x-slot:sort>
            <x-ui.table.sort-active :headers="$headers" :show="$this->sortIsCustomized()" />
        </x-slot:sort>

        <x-ui.table.reset-view :show="$this->tableViewIsCustomized()" />

        <x-ui.table.new-button route="access.roles.create" permission="access.roles.create" :model="__('platform::table.roles.model')" />
    </x-ui.table.toolbar>

    <x-ui.table.filters :active="$activeFilters">
        @foreach ($this->tableFilters() as $filter)
            <x-ui.table.filter :filter="$filter" />
        @endforeach
    </x-ui.table.filters>

    {{-- Solo se atenúa con lo que cambia las filas, y solo se desplaza el cuerpo
         de la tabla: el paginador queda siempre a la vista. --}}
    <div
        wire:loading.class="opacity-60"
        wire:target="{{ $this->tableLoadingTarget() }}"
        class="zygma-table-fit transition-opacity duration-150"
    >
        <x-zygma-table
            :headers="$headers"
            :rows="$roles"
            :sort="$sort"
            :pinned-row="$pinnedRow"
            selectable
            :selected="$selected"
            :selecting-all="$selectingAll"
            mobile="cards"
            striped
        >
            {{-- El rótulo es opcional: un rol creado por comando no lo trae. --}}
            @cell('display_name', $row)
                {{ $row->display_name ?? $row->name }}
            @endcell

            @cell('name', $row)
                <div class="flex items-center gap-2">
                    <code class="rounded bg-panel-alt px-2 py-0.5 font-mono text-xs text-content-subtle">{{ $row->name }}</code>
                    @if ($row->is_protected)
                        <span title="{{ __('platform::app.role_protected') }}">
                            @svg('lucide-lock', 'size-3.5 text-content-subtle')
                        </span>
                    @endif
                </div>
            @endcell

            @cell('permissions_count', $row)
                <x-ts-badge :text="$row->permissions_count" color="blue" />
            @endcell

            @cell('action', $row)
                <x-ui.table.actions
                    :row="$row"
                    edit-route="access.roles.edit"
                    edit-permission="access.roles.update"
                    delete-permission="access.roles.delete"
                    :model="__('platform::table.roles.model')"
                    :soft-deletes="false"
                    pinnable
                />
            @endcell

            <x-slot:empty>
                <x-ui.table.empty :search="$search" :filters="$activeFilters" icon="lucide-shield" />
            </x-slot:empty>
        </x-zygma-table>
    </div>

    <x-ui.table.footer :rows="$roles" :entity="__('platform::table.roles.entity')" />

</div>
