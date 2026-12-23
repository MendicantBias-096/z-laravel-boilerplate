@php $activeFilters = $this->activeFilterCount(); @endphp

<div x-data="{ showFilters: false }">

    <x-ui.table.toolbar filters :active="$activeFilters">
        <x-slot:status>
            <x-ui.table.status :show="$this->canRestore()" :current="$status" :options="[
                'activos' => __('platform::table.status.current'),
                'eliminados' => __('platform::table.status.trashed'),
                'todos' => __('platform::table.status.all'),
            ]" />
        </x-slot:status>

        <x-slot:bulk>
            <x-ui.table.selection :count="$selectedCount" :total="$users->total()" :selecting-all="$selectingAll">
                <x-slot:export>
                    <x-ui.table.menu-item icon="lucide-file-spreadsheet" wire:click="exportSelected">
                        {{ __('platform::table.bulk.export_csv') }}
                    </x-ui.table.menu-item>
                </x-slot:export>
            </x-ui.table.selection>
        </x-slot:bulk>

        <x-slot:columns>
            <x-ui.table.columns :headers="$headers" />
        </x-slot:columns>

        <x-slot:sort>
            <x-ui.table.sort-active :headers="$headers" :show="$this->sortIsCustomized()" />
        </x-slot:sort>

        <x-ui.table.reset-view :show="$this->tableViewIsCustomized()" />

        <x-ui.table.new-button
            route="access.users.create"
            permission="access.users.create"
            :model="__('platform::table.users.model')"
        />
    </x-ui.table.toolbar>

    <x-ui.table.filters :active="$activeFilters">
        <x-ui.table.filter-input
            :label="__('platform::table.users.filter_email')"
            icon="lucide-search"
            wire:model.live.debounce.400ms="filterEmail"
            :placeholder="__('platform::table.users.filter_email_placeholder')"
        />

        {{-- Los que declaran su control en `filters()` se pintan solos. --}}
        @foreach ($this->tableFilters() as $filter)
            <x-ui.table.filter :filter="$filter" />
        @endforeach
    </x-ui.table.filters>

    {{-- Solo se atenúa con lo que cambia las filas, y solo se desplaza el cuerpo
         de la tabla: el paginador queda siempre a la vista. --}}
    <div
        wire:loading.class="opacity-60"
        wire:target="{{ $this->tableLoadingTarget('status') }}"
        class="zygma-table-fit transition-opacity duration-150"
    >
        <x-zygma-table
            :headers="$headers"
            :rows="$users"
            :sort="$sort"
            :pinned-row="$pinnedRow"
            selectable
            :selected="$selected"
            :selecting-all="$selectingAll"
            mobile="cards"
            striped
        >
            @cell('username', $row)
                <div class="flex min-w-0 items-center gap-3">
                    @if ($row->profile?->photo_url)
                        <img src="{{ $row->profile->photo_url }}" alt="" class="size-8 shrink-0 rounded-full object-cover">
                    @else
                        <span
                            aria-hidden="true"
                            class="flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white"
                            style="background: linear-gradient(135deg, #f53003 0%, #c0392b 100%);"
                        >{{ mb_strtoupper(mb_substr($row->username, 0, 1)) }}</span>
                    @endif
                    <span class="truncate">{{ $row->username }}</span>
                </div>
            @endcell

            @cell('role', $row)
                @php $role = $row->roles->first(); @endphp
                {{ $role?->display_name ?? $role?->name ?? '—' }}
            @endcell

            @cell('permissions_count', $row)
                <x-ts-badge :text="$row->permissions_count" color="blue" />
            @endcell

            @cell('status', $row)
                <x-ts-badge
                    :text="$this->statusLabel($row)"
                    :color="$row->trashed() ? 'red' : ($row->is_active ? 'green' : 'yellow')"
                />
            @endcell

            @cell('action', $row)
                <x-ui.table.actions
                    :row="$row"
                    edit-route="access.users.edit"
                    edit-permission="access.users.update"
                    delete-permission="access.users.delete"
                    restore-permission="access.users.restore"
                    :model="__('platform::table.users.model')"
                    pinnable
                />
            @endcell

            <x-slot:empty>
                <x-ui.table.empty :search="$search" :filters="$activeFilters" :status="$status" icon="lucide-users" />
            </x-slot:empty>
        </x-zygma-table>
    </div>

    <x-ui.table.footer :rows="$users" :entity="__('platform::table.users.entity')" />

</div>
