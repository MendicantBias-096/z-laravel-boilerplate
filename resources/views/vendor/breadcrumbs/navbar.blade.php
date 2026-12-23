@unless ($breadcrumbs->isEmpty())
    <nav aria-label="{{ __('platform::menu.trail') }}" class="min-w-0">
        <ol class="flex items-center gap-1.5 text-sm">
            {{-- El icono del módulo, el mismo que lleva en el menú: lo declara la
                 raíz en Routes/breadcrumbs.php. --}}
            @if ($icon = $breadcrumbs->first()?->icon ?? null)
                <li class="me-1.5 shrink-0" aria-hidden="true">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-50 dark:bg-primary-950">
                        @svg($icon, 'size-5 text-primary-600 dark:text-primary-400')
                    </span>
                </li>
            @endif

            {{-- Entre `sm` y `lg` solo cabe el último tramo, y para subir está el
                 botón. Cuando falta sitio ceden primero los de en medio, hasta
                 dejar unas letras; el último, que dice en qué pantalla estás,
                 solo se corta cuando ellos ya no dan más. --}}
            @foreach ($breadcrumbs as $breadcrumb)
                @if ($loop->last)
                    <li class="min-w-0 shrink" aria-current="page">
                        <h1 class="truncate font-semibold text-content">{{ $breadcrumb->title }}</h1>
                    </li>
                @else
                    <li class="min-w-8 shrink-[999] truncate text-content-muted sm:hidden lg:block">
                        @if ($breadcrumb->url)
                            <a href="{{ $breadcrumb->url }}" wire:navigate class="transition-colors hover:text-content">{{ $breadcrumb->title }}</a>
                        @else
                            {{ $breadcrumb->title }}
                        @endif
                    </li>
                    <li class="shrink-0 select-none text-content-subtle sm:hidden lg:block" aria-hidden="true">/</li>
                @endif
            @endforeach
        </ol>
    </nav>
@endunless
