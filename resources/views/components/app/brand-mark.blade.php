{{--
    La marca: el logo que se sube en Ajustes o, si no hay, el rayo.

    El tamaño y las esquinas van en `class`; `bolt` es el tamaño del rayo y `glow`
    su resplandor. Se pinta desde el servidor, y con `system-updated` cambia sin
    recargar cuando alguien guarda otro logo.
--}}
@props(['bolt' => 'size-4', 'glow' => '0 0 14px rgba(245,48,3,0.45)'])

@php $logo = \App\Modules\Platform\Services\Brand::logoUrl(); @endphp

<span
    x-data="{ logo: {{ \Illuminate\Support\Js::from($logo) }} }"
    @system-updated.window="logo = $event.detail.logoUrl"
    {{ $attributes->class('inline-flex shrink-0') }}
>
    <img
        x-show="logo"
        x-bind:src="logo"
        @if ($logo) src="{{ $logo }}" @endif
        alt=""
        class="size-full rounded-[inherit] object-cover"
        @style(['display: none' => ! $logo])
    >
    <span
        x-show="! logo"
        class="flex size-full items-center justify-center rounded-[inherit] text-white"
        @style([
            'background: linear-gradient(135deg, #f53003 0%, #c0392b 100%)',
            "box-shadow: {$glow}",
            'display: none' => (bool) $logo,
        ])
    >
        @svg('lucide-zap', $bolt)
    </span>
</span>
