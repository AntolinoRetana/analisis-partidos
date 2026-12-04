{{-- Menú de la sección Apuestas --}}
@php
    $chipMenu = fn (bool $activo) => 'px-3 py-1.5 rounded-full whitespace-nowrap shadow-sm '.($activo ? 'bg-gray-800 text-white' : 'bg-white text-gray-600');
@endphp
<nav class="flex gap-2 overflow-x-auto pb-1 text-sm">
    @foreach (['apuestas.index' => 'Mis apuestas', 'apuestas.estadisticas' => 'Estadísticas', 'apuestas.automatica' => 'Práctica automática', 'apuestas.ajustes' => 'Ajustes'] as $ruta => $nombre)
        <a href="{{ route($ruta) }}" class="{{ $chipMenu(request()->routeIs($ruta)) }}">{{ $nombre }}</a>
    @endforeach
</nav>
