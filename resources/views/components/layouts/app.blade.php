@props([
    'title' => null,
    // Pantalla de altura fija: la página no se desplaza y el scroll vive
    // dentro del contenido. Es lo que necesitan los formularios con chasis
    // —form-shell—, donde el pie con «Guardar» tiene que estar siempre a la
    // vista. Una pantalla larga (una tabla, la documentación) no lo pasa y
    // sigue desplazándose como siempre.
    //
    // Ningún nombre de componente se escribe aquí entre signos de menor y
    // mayor: Blade compila esas etiquetas también dentro de un comentario de
    // PHP, y el layout revienta con «Unable to locate a class or view for
    // component». Este aviso ya lo provocó dos veces al escribirlo.
    'fixed' => false,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ \App\Modules\Platform\Models\Setting::get('app_name', config('app.name', 'Laravel')) }}{{ $title ? ' | ' . $title : '' }}</title>
    @php $faviconPath = \App\Modules\Platform\Models\Setting::get('favicon_path') ?? \App\Modules\Platform\Models\Setting::get('logo_path'); @endphp
    @if($faviconPath)
        <link rel="icon" href="{{ Storage::disk('public')->url($faviconPath) }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif
    <script>
        (function () {
            var cookie = document.cookie.match(/darkMode=([^;]+)/);
            var isDark = cookie ? cookie[1] !== 'false' : true;
            var bg = isDark ? '#080c18' : '#F7F8FA';
            document.documentElement.classList.toggle('dark', isDark);
            document.documentElement.style.backgroundColor = bg;
            if (!cookie) {
                document.cookie = 'darkMode=true;path=/;max-age=31536000;SameSite=Lax';
            }
        })();
    </script>
    <style>
        [x-cloak] { display: none !important; }
        @media (min-width: 1024px) {
            #page-container  { padding-left: var(--sidebar-w, 16rem); }
            #page-header     { padding-left: var(--sidebar-w, 16rem); }
            #page-footer     { padding-left: var(--sidebar-w, 16rem); }
        }
    </style>
    <tallstackui:script />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
{{-- La página mide la pantalla menos el hueco que alguien reserve abajo en el
     `body`, como la barra de depuración: así una que cabe no se desplaza. --}}
<body @class(['antialiased', 'flex min-h-dvh flex-col' => ! $fixed, 'h-dvh overflow-hidden' => $fixed])>

<div
    id="app-root"
    @class(['dark' => request()->cookie('darkMode', 'true') !== 'false', 'flex grow flex-col' => ! $fixed])
    x-data="{}"
    x-bind:class="{ 'dark': $store.theme?.dark }"
    x-bind:style="{ '--sidebar-w': $store.sidebar?.desktopOpen ? '16rem' : '0rem' }"
>
    <div
        id="page-container"
        @class([
            'mx-auto flex w-full min-w-[320px] flex-col bg-canvas text-content transition-all duration-300 ease-out',
            'grow' => ! $fixed,
            'h-dvh overflow-hidden' => $fixed,
        ])
    >
        <x-layouts.sidebar />
        @livewire('platform::layouts.navbar')

        {{-- Contenido scrollable. El hueco de arriba es el alto de la barra: 64px,
             más los 56 de la línea del rastro por debajo de `sm`. --}}
        <main
            id="page-content"
            @class([
                'flex max-w-full flex-auto flex-col pt-[7.5rem] pb-14 sm:pt-16',
                // `min-h-0` es lo que deja que el contenido se encoja hasta
                // caber; sin él un hijo flexible crece con su contenido y el
                // scroll interno no llega a activarse nunca.
                'min-h-0 overflow-hidden' => $fixed,
            ])
        >
            {{-- A la izquierda, los mismos 16px que la barra: el contenido empieza
                 donde el botón que pliega el menú. --}}
            <div @class(['w-full p-4 lg:py-8 lg:pe-8', 'flex min-h-0 flex-1 flex-col' => $fixed])>
                {{ $slot }}
            </div>
        </main>

        {{-- Footer fijo abajo --}}
        <footer id="page-footer" class="fixed start-0 end-0 bottom-0 z-20 flex flex-none items-center border-t border-line bg-canvas transition-all duration-300 ease-out">
            <div class="flex w-full items-center justify-between px-4 py-4 lg:pe-8">
                <span class="text-sm text-content-subtle">
                    © {{ date('Y') }} <span class="font-medium text-content-muted">{{ \App\Modules\Platform\Models\Setting::get('app_name', config('app.name')) }}</span>
                </span>
                @if(config('app.developer'))
                <span class="text-sm text-content-subtle flex items-center gap-1.5">
                    {{ __('platform::settings.developed_with') }}
                    @svg('lucide-heart', 'size-3.5 text-red-500 fill-red-500')
                    <span class="font-medium text-content-muted">{{ config('app.developer') }}</span>
                </span>
                @endif
            </div>
        </footer>
    </div>

    <x-ts-toast />
    <x-ts-dialog />

</div>

@livewireScripts
<script>
    window.addEventListener('system-updated', ({ detail }) => {
        if (detail.name) document.title = detail.name;
        if (detail.faviconUrl) {
            let link = document.querySelector("link[rel='icon']");
            if (!link) { link = document.createElement('link'); link.rel = 'icon'; document.head.appendChild(link); }
            link.href = detail.faviconUrl + '?t=' + Date.now();
        }
    });
</script>
</body>
</html>
