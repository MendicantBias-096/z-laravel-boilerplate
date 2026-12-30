@props(['clash' => null])

{{-- Dos personas cambiaron lo mismo: cuál se queda. `clash` sale de `HasSharedEditing::clashDetails()`. --}}
@if ($clash)
    @php
        $me = auth()->user();
        $name = $clash['who']->name ?? __('access::editing.someone');
        $sides = [
            ['key' => 'theirs', 'name' => $name, 'photo' => $clash['who']?->profile?->photo_url, 'says' => $clash['own'] ? __('access::editing.clash.you_left') : __('access::editing.clash.left', ['name' => $name]), 'when' => $clash['when'], 'value' => $clash['theirs']],
            ['key' => 'mine', 'name' => $me->name, 'photo' => $me->profile?->photo_url, 'says' => __('access::editing.clash.you_wrote'), 'when' => __('access::editing.clash.unsaved'), 'value' => $clash['mine']],
        ];
    @endphp

    <dialog
        wire:key="clash-{{ $clash['field'] }}"
        wire:ignore.self
        x-data="{ init() { this.$el.showModal() } }"
        x-on:cancel.prevent="$wire.keepEditing()"
        x-on:click.self="$wire.keepEditing()"
        aria-labelledby="clash-titulo"
        class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl bg-transparent p-0 backdrop:bg-black/55"
    >
        <x-zygma-dialog open inline name="clash" tone="warning" :title="__($clash['own'] ? 'access::editing.clash.title_own' : 'access::editing.clash.title', ['name' => $name, 'field' => $clash['field']])">
            <x-slot:icon>@svg('lucide-users')</x-slot:icon>

            <div class="space-y-2.5">
                @foreach ($sides as $side)
                    <div @class(['flex items-start gap-3 rounded-lg border px-3.5 py-3', 'border-info/55 bg-info/10' => $side['key'] === 'theirs', 'border-line bg-panel-alt' => $side['key'] === 'mine'])>
                        <x-zygma-avatar size="xs" :label="$side['name']" :image="$side['photo']" />
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-content-muted"><b class="font-semibold text-content">{{ $side['says'] }}</b>@if ($side['when']) · {{ $side['when'] }}@endif</p>
                            <p class="mt-0.5 text-sm text-content wrap-anywhere">{{ $side['value'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="mt-3 px-0.5 text-xs text-content-muted wrap-anywhere">{{ __('access::editing.clash.before', ['value' => $clash['before']]) }}</p>
            @if ($clash['remaining'] > 0)
                <p class="mt-1 px-0.5 text-xs text-content-muted">{{ trans_choice('access::editing.clash.remaining', $clash['remaining']) }}</p>
            @endif

            <x-slot:footer>
                <div class="flex w-full flex-col-reverse gap-2 sm:flex-row [&>button]:justify-center">
                    <x-zygma-btn variant="ghost" type="button" class="sm:-ms-2.5 sm:me-auto" wire:click="keepEditing">{{ __('access::editing.clash.keep_editing') }}</x-zygma-btn>
                    <x-zygma-btn variant="secondary" type="button" target="takeTheirs" wire:click="takeTheirs">{{ $clash['own'] || $clash['who'] === null ? __('access::editing.clash.take_saved') : __('access::editing.clash.take', ['name' => Str::before($name, ' ')]) }}</x-zygma-btn>
                    <x-zygma-btn variant="primary" type="button" target="keepMine" wire:click="keepMine">{{ __('access::editing.clash.keep_mine') }}</x-zygma-btn>
                </div>
            </x-slot:footer>
        </x-zygma-dialog>
    </dialog>
@endif
