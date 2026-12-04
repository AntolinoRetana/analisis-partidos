{{-- Menú de la sección Apuestas: pestañas (distintas de los filtros, que son botones redondos) --}}
<nav class="flex flex-wrap gap-x-5 gap-y-1 border-b border-gray-200 text-sm">
    @foreach (['apuestas.index' => 'Mis apuestas', 'apuestas.estadisticas' => 'Estadísticas', 'apuestas.automatica' => 'Práctica automática', 'apuestas.ajustes' => 'Ajustes'] as $ruta => $nombre)
        <a href="{{ route($ruta) }}" @if (request()->routeIs($ruta)) aria-current="page" @endif
           class="pb-2 -mb-px border-b-2 whitespace-nowrap {{ request()->routeIs($ruta) ? 'border-gray-800 text-gray-900 font-semibold' : 'border-transparent text-gray-500' }}">{{ $nombre }}</a>
    @endforeach
</nav>
