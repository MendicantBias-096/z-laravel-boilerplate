<div>

    <x-ui.table.toolbar>
        <x-ui.table.new-button route="access.roles.create" permission="access.roles.create" :model="__('platform::table.roles.model')" />
    </x-ui.table.toolbar>

    <div wire:loading.class="opacity-60" class="transition-opacity duration-150">
        <x-zygma-table :headers="$headers" :rows="$roles" :sort="$sort" striped>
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
                />
            @endcell

            <x-slot:empty>
                <x-ui.table.empty :search="$search" icon="lucide-shield" />
            </x-slot:empty>
        </x-zygma-table>
    </div>

    <x-ui.table.footer :rows="$roles" :entity="__('platform::table.roles.entity')" />

</div>
