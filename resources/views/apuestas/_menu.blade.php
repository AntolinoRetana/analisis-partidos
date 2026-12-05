{{-- Menú de la sección Apuestas: pestañas (distintas de los filtros, que son botones redondos) --}}
<nav class="flex gap-x-5 overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 border-b border-borde text-sm">
    @foreach (['apuestas.index' => 'Mis apuestas', 'apuestas.estadisticas' => 'Estadísticas', 'apuestas.automatica' => 'Práctica automática', 'apuestas.ajustes' => 'Ajustes'] as $ruta => $nombre)
        <a href="{{ route($ruta) }}" @if (request()->routeIs($ruta)) aria-current="page" @endif
           class="inline-flex items-center min-h-boton -mb-px border-b-2 whitespace-nowrap {{ request()->routeIs($ruta) ? 'border-acento text-acento font-semibold' : 'border-transparent text-secundario' }}">{{ $nombre }}</a>
    @endforeach
</nav>
