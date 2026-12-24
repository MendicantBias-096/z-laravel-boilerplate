<div>
    <form wire:submit="save">
        {{-- Logo + Favicon --}}
        <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">

            {{-- Logo --}}
            <div class="flex items-center gap-4 min-w-0">
                <div class="shrink-0">
                    @if ($logo?->isPreviewable() && ! $errors->has('logo'))
                        <img
                            src="{{ $logo->temporaryUrl() }}"
                            alt="{{ __('platform::settings.preview') }}"
                            class="size-16 rounded-xl object-cover ring-2 ring-line"
                        >
                    @else
                        <x-app.brand-mark class="size-16 rounded-xl ring-2 ring-line" bolt="size-7" glow="none" />
                    @endif
                </div>
                <div class="min-w-0">
                    <label class="block text-sm font-medium text-content mb-1">Logo</label>
                    <input
                        type="file"
                        wire:model="logo"
                        accept="image/png,image/jpeg,image/webp"
                        class="block w-full text-sm text-content-subtle file:mr-3 file:cursor-pointer file:rounded-md file:border file:border-line file:bg-panel-alt file:px-3 file:py-1.5 file:text-sm file:text-content hover:file:bg-panel"
                    >
                    <p class="mt-1 text-xs text-content-muted">{{ __('platform::settings.logo_hint') }}</p>
                    @error('logo')
                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Favicon --}}
            <div class="flex items-center gap-4 min-w-0">
                <div class="shrink-0">
                    <img
                        src="{{ $favicon?->isPreviewable() && ! $errors->has('favicon') ? $favicon->temporaryUrl() : \App\Modules\Platform\Services\Brand::iconUrl() }}"
                        alt="{{ __('platform::settings.preview') }}"
                        class="size-16 rounded-xl object-cover ring-2 ring-line"
                    >
                </div>
                <div class="min-w-0">
                    <label class="block text-sm font-medium text-content mb-1">Favicon</label>
                    <input
                        type="file"
                        wire:model="favicon"
                        accept="image/png,image/jpeg,image/webp"
                        class="block w-full text-sm text-content-subtle file:mr-3 file:cursor-pointer file:rounded-md file:border file:border-line file:bg-panel-alt file:px-3 file:py-1.5 file:text-sm file:text-content hover:file:bg-panel"
                    >
                    <p class="mt-1 text-xs text-content-muted">{{ __('platform::settings.favicon_hint') }}</p>
                    @error('favicon')
                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-ts-input
                :label="__('platform::settings.app_name')"
                wire:model="app_name"
                :placeholder="__('platform::settings.app_name_ph')"
            />
            <x-ts-input
                :label="__('platform::settings.app_short_name')"
                wire:model="app_short_name"
                :placeholder="__('platform::settings.app_short_name_ph')"
                :hint="__('platform::settings.app_short_name_hint')"
            />
        </div>

        {{-- Nota técnica sutil --}}
        <details class="mt-4 group">
            <summary class="flex cursor-pointer items-center gap-1.5 text-xs text-content-subtle select-none hover:text-content-muted transition-colors">
                @svg('lucide-info', 'size-3.5 shrink-0')
                {{ __('platform::settings.app_name_help') }}
            </summary>
            <p class="mt-2 text-xs text-content-subtle leading-relaxed pl-5">
                {{ __('platform::settings.app_name_help_text') }}
            </p>
        </details>

        <div class="mt-4 flex justify-end">
            <x-ts-button type="submit" wire:loading.attr="disabled" sm>
                {{ __('platform::settings.save_changes') }}
            </x-ts-button>
        </div>
    </form>
</div>
