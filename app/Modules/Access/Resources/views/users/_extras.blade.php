@use('App\Modules\Access\Services\PermissionCatalog')

{{-- Lo que la persona tiene aparte de su rol: hasta cuándo, y quién se lo dio. --}}
<div class="space-y-4">
    @if ($this->extras() === [])
        <p class="text-sm text-content-muted">{{ __('access::users.form.extras_none') }}</p>
    @else
        <ul class="divide-y divide-line rounded-lg border border-line bg-panel">
            @foreach ($this->extras() as $permission => $until)
                @php $label = PermissionCatalog::label($permission); @endphp
                <li wire:key="extra-{{ $permission }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2.5">
                    <div class="min-w-0 flex-1 basis-48">
                        <p class="truncate text-sm font-medium text-content">{{ $label }}</p>
                        <p class="truncate text-xs text-content-muted">{{ $this->grantedNotes[$permission] ?? __('access::users.form.unsaved') }}</p>
                    </div>
                    @if (in_array($permission, $this->lockedPermissions, true))
                        <p class="w-44 text-xs text-content-muted">
                            {{ $until === null
                                ? __('access::users.form.no_date')
                                : __('access::users.form.no_date_but', ['date' => \Illuminate\Support\Carbon::parse($until)->isoFormat('LL')]) }}
                        </p>
                    @else
                        <div class="w-44">
                            <x-zygma-date
                                :label="__('access::users.form.until')"
                                :hint="$until === null ? __('access::users.form.no_expiry') : null"
                                wire:model.live="expirations.{{ $this->expiryKey($permission) }}"
                                :min="today()->toDateString()"
                            />
                        </div>
                    @endif
                    <button
                        type="button"
                        wire:click="removeExtra('{{ $permission }}')"
                        aria-label="{{ __('access::users.form.remove_extra', ['permission' => $label]) }}"
                        title="{{ __('access::users.form.remove_extra', ['permission' => $label]) }}"
                        class="flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-lg text-content-subtle transition-colors hover:bg-danger/10 hover:text-danger focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600"
                    >
                        @svg('lucide-x', 'size-4', ['aria-hidden' => 'true'])
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="flex flex-wrap items-start gap-3">
        <div class="min-w-0 flex-1 basis-56 sm:max-w-xs">
            <x-zygma-select
                wire:model="lendRole"
                :label="__('access::users.form.lend')"
                :placeholder="__('access::users.form.lend_ph')"
                :hint="__('access::users.form.lend_hint')"
                :options="$roles"
            />
        </div>
        <div class="w-44">
            <x-zygma-date wire:model="lendUntil" :label="__('access::users.form.until')" :hint="__('access::users.form.until_hint')" :min="today()->toDateString()" />
        </div>
        <div class="pt-6">
            <x-zygma-btn type="button" variant="secondary" size="md" wire:click="lendFromRole" target="lendFromRole">
                {{ __('access::users.form.lend_btn') }}
            </x-zygma-btn>
        </div>
    </div>
</div>
