{{-- En esta copa (por ejemplo, "En esta Champions"): los partidos anteriores de cada equipo en esta misma competición
     y temporada, el más reciente arriba, con el promedio de goles y los conteos. Sin córners ni remates: no hay datos
     de copa. --}}
@php
    $copa = config('presentacion.calendario.nombres_cortos')[$competicion->name] ?? $competicion->name;
    $cuadrito = fn (string $r) => match ($r) {
        'G' => 'bg-acento text-fondo',
        'E' => 'bg-barra-empate text-texto',
        default => 'bg-barra-visita text-fondo',
    };
    $palabra = ['G' => 'ganó', 'E' => 'empató', 'P' => 'perdió'];
    $donde = ['casa' => 'casa', 'fuera' => 'fuera', 'neutral' => 'neutral'];
@endphp

<x-tarjeta class="min-w-0" data-en-esta-copa>
    <h2 class="text-base font-semibold text-texto">En esta {{ $copa }}</h2>
    @foreach (['local', 'visita'] as $lado)
        @php($e = $enEstaCopa[$lado])
        <div class="mt-3 border-t border-borde pt-3">
            <div class="flex items-baseline justify-between gap-2">
                <p class="min-w-0 truncate text-sm font-semibold text-texto">{{ $nombres[$lado] }}</p>
                @if ($e['goles'])
                    <p class="shrink-0 text-xs text-secundario tabular-nums">
                        Goles por partido: <b class="font-semibold text-acento">{{ number_format($e['goles']['favor'], 1) }}</b> – {{ number_format($e['goles']['contra'], 1) }}
                    </p>
                @endif
            </div>
            {{-- Conteo de sus partidos en esta copa (goles a los 90 minutos); sin partidos, no sale --}}
            @if ($e['conteos'])
                <p class="mt-1.5 flex flex-wrap gap-x-2 gap-y-0.5 text-xs text-secundario tabular-nums" data-conteos-copa>
                    @foreach ($e['conteos'] as $c)
                        <span class="whitespace-nowrap">{{ $c['texto'] }}: <b class="font-semibold text-texto">{{ $c['veces'] }} de {{ $e['n'] }}</b>@unless ($loop->last) ·@endunless</span>
                    @endforeach
                </p>
            @endif
            @if (! $e['partidos'])
                <p class="mt-1 text-xs text-secundario">Todavía no ha jugado en esta {{ $copa }}.</p>
            @else
                <ul class="mt-1 divide-y divide-borde text-sm tabular-nums">
                    @foreach ($e['partidos'] as $x)
                        <li class="flex items-center gap-2 py-1.5">
                            <span class="w-4 h-4 shrink-0 rounded text-[10px] font-bold flex items-center justify-center {{ $cuadrito($x['resultado']) }}">{{ $x['resultado'] }}<span class="sr-only">: {{ $palabra[$x['resultado']] }}</span></span>
                            <span class="shrink-0 font-semibold text-texto">{{ $x['favor'] }}-{{ $x['contra'] }}</span>
                            <span class="min-w-0 flex-1 truncate text-texto">{{ $x['rival'] }}</span>
                            <span class="shrink-0 text-xs text-secundario">
                                {{ $donde[$x['donde']] }}@if ($x['mt_favor'] !== null) · MT {{ $x['mt_favor'] }}-{{ $x['mt_contra'] }}@endif
                                · {{ $x['fecha']->timezone(config('app.display_timezone'))->format('d/m') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach
    <p class="mt-2 text-xs text-apagado">
        Marcador a los 90 minutos, visto desde cada equipo. Córners, remates y tarjetas: — (sin datos de copa en el plan gratis).
    </p>
    <p class="mt-1 text-xs text-apagado">Solo información: no cambia las probabilidades ni el nivel.</p>
</x-tarjeta>
