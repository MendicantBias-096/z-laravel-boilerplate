@php
    $user  ??= auth()->user()->load('profile');
    $role = $user->getRoleNames()->first() ?? null;

    // Subir un nivel es ir al tramo anterior del rastro, no al historial: el
    // historial vuelve a donde estabas, y en una entrada por enlace directo
    // saca de la app. La raíz de un módulo no lleva URL, y ahí no hay botón.
    $trail = Breadcrumbs::exists() ? Breadcrumbs::generate() : collect();
    $parentUrl = $trail->count() > 1 ? ($trail[$trail->count() - 2]->url ?? null) : null;
@endphp

<header
    id="page-header"
    {{-- El alto lo fija cada tamaño de pantalla y no el contenido: es el mismo
         hueco que reserva `<main>` en el layout. --}}
    class="fixed start-0 end-0 top-0 z-30 h-[7.5rem] flex-none border-b border-line bg-panel transition-all duration-300 ease-out sm:h-16"
>
    {{-- Por debajo de `sm` la fila envuelve y el rastro cae a su propia línea.
         A la izquierda, 16px en todos los tamaños: el botón que pliega el menú
         va pegado al menú, no alineado con el contenido. --}}
    <div class="flex w-full flex-wrap items-center gap-x-3 px-4 sm:flex-nowrap lg:pe-8">

        {{-- Menú --}}
        <div class="flex h-16 shrink-0 items-center gap-3 sm:h-[calc(4rem-1px)]">
            <button
                type="button"
                @click="$store.sidebar.mobileOpen = true"
                aria-label="{{ __('platform::menu.open') }}"
                class="inline-flex cursor-pointer items-center justify-center rounded-md border border-line bg-panel p-2 text-content-subtle hover:bg-panel-alt hover:text-content focus:outline-none lg:hidden"
            >
                @svg('lucide-menu', 'size-5')
            </button>

            <button
                type="button"
                @click="$store.sidebar.desktopOpen = !$store.sidebar.desktopOpen"
                aria-label="{{ __('platform::menu.toggle') }}"
                :aria-expanded="$store.sidebar.desktopOpen"
                aria-controls="page-sidebar"
                class="hidden cursor-pointer items-center justify-center rounded-md border border-line bg-panel p-2 text-content-subtle hover:bg-panel-alt hover:text-content focus:outline-none lg:inline-flex"
            >
                @svg('lucide-menu', 'size-5')
            </button>

            {{-- La marca, mientras el menú que la lleva está escondido. Sin el
                 nombre: el sitio es del rastro. --}}
            <a href="{{ route('dashboard') }}" wire:navigate aria-label="{{ config('app.name') }}" class="inline-flex lg:hidden">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg"
                      style="background: linear-gradient(135deg, #f53003 0%, #c0392b 100%);
                             box-shadow: 0 0 10px rgba(245,48,3,0.4);">
                    @svg('lucide-zap', 'size-4 text-white')
                </span>
            </a>
        </div>

        {{-- Dónde estás. La línea se pinta aunque la ruta no tenga rastro, para
             que la barra mida siempre lo mismo.

             `wire:ignore`: la barra se repinta sola al guardar el perfil, en una
             petición que ya no sabe qué ruta se está viendo, y sin esto se
             llevaba el rastro por delante. --}}
        <div wire:ignore class="order-last -mx-4 flex h-[calc(3.5rem-1px)] w-[calc(100%+2rem)] min-w-0 items-center gap-3 border-t border-line px-4 sm:order-none sm:mx-0 sm:h-auto sm:w-auto sm:border-t-0 sm:px-0">
            @if ($parentUrl)
                <a
                    href="{{ $parentUrl }}"
                    wire:navigate
                    aria-label="{{ __('platform::menu.up') }}"
                    class="inline-flex size-9 shrink-0 items-center justify-center rounded-md border border-line bg-panel text-content-subtle transition-colors hover:bg-panel-alt hover:text-content lg:hidden"
                >
                    @svg('lucide-arrow-left', 'size-5')
                </a>
            @endif

            @if ($trail->isNotEmpty())
                {{ Breadcrumbs::render() }}
            @endif
        </div>

        {{-- Derecha: notificaciones + usuario --}}
        <div class="ms-auto flex h-16 shrink-0 items-center gap-2 sm:h-[calc(4rem-1px)]">

        @livewire('platform::notifications.notifications-bell')

        <div class="relative" x-data="{ open: false }">

            {{-- Trigger --}}
            <button
                type="button"
                @click="open = !open"
                class="inline-flex cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-panel-alt focus:outline-none"
            >
                @if ($user->profile?->photo_url)
                    <img
                        src="{{ $user->profile->photo_url }}"
                        alt="{{ $user->name }}"
                        class="h-8 w-8 flex-shrink-0 rounded-full object-cover"
                    >
                @else
                    <div class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full text-sm font-bold text-white"
                         style="background: linear-gradient(135deg, #f53003 0%, #c0392b 100%);">
                        {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                    </div>
                @endif

                <div class="hidden text-left sm:block">
                    <p class="text-sm font-semibold leading-tight text-content">{{ $user->name }}</p>
                    @if ($role)
                        <p class="text-xs leading-tight text-primary-600 dark:text-primary-400">{{ ucfirst($role) }}</p>
                    @endif
                </div>

                @svg('lucide-chevron-down', 'hidden size-4 text-content-subtle sm:block')
            </button>

            {{-- Dropdown --}}
            <div
                x-show="open"
                x-cloak
                x-transition:enter="transition ease-out duration-150"
                x-transition:enter-start="opacity-0 scale-90"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-90"
                @click.outside="open = false"
                class="absolute end-0 z-10 mt-2 w-56 origin-top-right rounded-lg border border-line bg-panel shadow-lg"
            >
                {{-- Info --}}
                <div class="border-b border-line px-4 py-3">
                    <p class="truncate text-sm font-semibold text-content">{{ $user->name }}</p>
                    <p class="truncate text-xs text-content-subtle">{{ $user->email }}</p>
                    @if ($role)
                        <span class="mt-1.5 inline-flex items-center rounded-full bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-700 dark:bg-primary-950 dark:text-primary-300">
                            {{ ucfirst($role) }}
                        </span>
                    @endif
                </div>

                {{-- Acciones --}}
                <div class="p-1">
                    <a href="{{ route('settings') }}" wire:navigate class="flex items-center gap-2 rounded-md px-3 py-2 text-sm text-content-muted hover:bg-panel-alt hover:text-content">
                        @svg('lucide-settings', 'size-4 text-content-subtle')
                        {{ __('platform::settings.nav_settings') }}
                    </a>
                </div>

                <div class="border-t border-line p-1">
                    <form method="POST" action="/logout">
                        @csrf
                        <button type="submit" class="flex w-full cursor-pointer items-center gap-2 rounded-md px-3 py-2 text-sm text-danger hover:bg-danger/10">
                            @svg('lucide-log-out', 'size-4')
                            {{ __('platform::settings.nav_logout') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>

        </div>
    </div>
</header>
