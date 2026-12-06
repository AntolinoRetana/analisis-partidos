{{-- Árbitro designado: amarillas y rojas por partido esta temporada (ArbitroDeLaTemporada), solo información --}}
@if ($arbitroTemporada ?? null)
    <p class="mt-2 rounded-fila bg-fila px-2.5 py-2 text-xs text-secundario tabular-nums">
        {{ $arbitroTemporada['arbitro'] }}, esta temporada:
        <b class="text-texto">{{ number_format($arbitroTemporada['amarillas'], 1) }}</b> amarillas y
        <b class="text-texto">{{ number_format($arbitroTemporada['rojas'], 1) }}</b> rojas por partido
        ({{ $arbitroTemporada['partidos'] }} {{ $arbitroTemporada['partidos'] === 1 ? 'partido' : 'partidos' }}, los dos equipos).
    </p>
@endif
