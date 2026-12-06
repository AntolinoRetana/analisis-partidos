@props(['nombre'])

{{-- Íconos simples de línea (menú y flechas) --}}
<svg {{ $attributes }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($nombre)
        @case('partidos')
            {{-- Balón --}}
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7.5l3.8 2.8-1.5 4.4H9.7l-1.5-4.4z" />
            <path d="M12 3v4.5M15.8 10.3l4.6-1.5M14.3 14.7l2.8 3.9M9.7 14.7l-2.8 3.9M8.2 10.3L3.6 8.8" />
            @break
        @case('historial')
            {{-- Gráfica de barras --}}
            <path d="M4 20h16" />
            <path d="M7 16v-5M12 16V6M17 16v-8" />
            @break
        @case('apuestas')
            {{-- Boleto --}}
            <path d="M4 7a2 2 0 012-2h12a2 2 0 012 2v2a2 2 0 000 4v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2a2 2 0 000-4z" />
            <path d="M10 5v12" stroke-dasharray="2 2" />
            @break
        @case('fold')
            {{-- Capas --}}
            <path d="M12 4l8 4-8 4-8-4z" />
            <path d="M4 12l8 4 8-4" />
            <path d="M4 16l8 4 8-4" />
            @break
        @case('chevron')
            {{-- Flecha hacia la derecha (se gira para "abierto") --}}
            <path d="M9 6l6 6-6 6" />
            @break
        @default
            {{-- Cuenta --}}
            <circle cx="12" cy="8" r="4" />
            <path d="M4 20c1.5-4 4.5-5.5 8-5.5s6.5 1.5 8 5.5" />
    @endswitch
</svg>
