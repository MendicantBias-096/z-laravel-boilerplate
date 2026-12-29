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

                @can('access.users.update')
                    <x-ui.table.menu-item icon="lucide-circle-check" wire:click="activateSelected">
                        {{ __('access::users.table.bulk.activate') }}
                    </x-ui.table.menu-item>
                    <x-ui.table.menu-item icon="lucide-circle-slash" wire:click="deactivateSelected">
                        {{ __('access::users.table.bulk.deactivate') }}
                    </x-ui.table.menu-item>
                    {{-- Pide un valor: abre su panel en vez de ejecutar. --}}
                    <x-ui.table.menu-item icon="lucide-shield" x-on:click="$dispatch('bulk-open', { panel: 'role' })">
                        {{ __('access::users.table.bulk.change_role') }}…
                    </x-ui.table.menu-item>
                @endcan

                @if ($this->canRestore() && $status !== 'activos')
                    <x-ui.table.menu-item icon="lucide-rotate-ccw" wire:click="restoreSelected">
                        {{ __('access::users.table.bulk.restore') }}
                    </x-ui.table.menu-item>
                @endif

                @can('access.users.delete')
                    <x-ui.table.menu-item icon="lucide-trash-2" danger wire:click="confirmDeleteSelected">
                        {{ __('access::users.table.bulk.delete') }}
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

        <x-ui.table.new-button
            route="access.users.create"
            permission="access.users.create"
            :model="__('access::users.table.model')"
        />
    </x-ui.table.toolbar>

    <x-ui.table.filters :active="$activeFilters">
        <x-ui.table.filter-input
            :label="__('access::users.table.filter_email')"
            icon="lucide-search"
            wire:model.live.debounce.400ms="filterEmail"
            :placeholder="__('access::users.table.filter_email_placeholder')"
        />

        {{-- Los que declaran su control en `filters()` se pintan solos. --}}
        @foreach ($this->tableFilters() as $filter)
            <x-ui.table.filter :filter="$filter" />
        @endforeach
    </x-ui.table.filters>

    @can('access.users.update')
        <x-ui.table.bulk-form
            name="role"
            icon="lucide-shield"
            action="changeRoleSelected"
            :title="__('access::users.table.bulk.change_role')"
            :submit="__('access::users.table.bulk.change_role')"
            :scope="trans_choice('access::users.table.bulk.change_role_scope', $currentSelectedCount)"
        >
            <x-zygma-select
                class="w-64"
                size="sm"
                :label="__('access::users.table.headers.role')"
                :placeholder="__('access::users.table.bulk.change_role_placeholder')"
                :options="collect($roles)->map(fn (string $label, string $name): array => ['value' => $name, 'label' => $label])->values()->all()"
                wire:model="bulkRole"
            />
        </x-ui.table.bulk-form>
    @endcan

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
                {{ $this->roleLabel($row->roles->first()) ?: '—' }}
            @endcell

            @cell('extra_permissions_count', $row)
                @if ($row->extraPermissions->isEmpty())
                    <span class="text-content-subtle">—</span>
                @else
                    {{-- La primera que vence: es la que alguien tiene que atender. --}}
                    @php $next = $row->extraPermissions->min('pivot.expires_on'); @endphp
                    <span class="inline-flex min-w-0 items-center gap-2" title="{{ $this->extrasSummary($row) }}">
                        <x-ts-badge :text="'+'.$row->extraPermissions->count()" color="blue" />
                        @if ($next !== null)
                            <span class="truncate text-xs text-content-muted">{{ $this->untilLabel($next) }}</span>
                        @endif
                    </span>
                @endif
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
                    :model="__('access::users.table.model')"
                    pinnable
                />
            @endcell

            <x-slot:empty>
                <x-ui.table.empty :search="$search" :filters="$activeFilters" :status="$status" icon="lucide-users" />
            </x-slot:empty>
        </x-zygma-table>
    </div>

    <x-ui.table.footer :rows="$users" :entity="__('access::users.table.entity')" />

</div>
