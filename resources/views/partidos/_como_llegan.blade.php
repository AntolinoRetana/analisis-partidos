{{-- Cómo llegan: los últimos 5 de cada equipo, uno por fila (el más reciente arriba). En cada dato, el total del
     partido: grande lo que pasó (fixture_stats) y chico lo que esperaba el modelo antes (EsperadosPasados) --}}
@php
    $cuadrito = fn (string $r) => match ($r) {
        'G' => 'bg-acento text-fondo',
        'E' => 'bg-barra-empate text-texto',
        default => 'bg-barra-visita text-fondo',
    };
    $palabra = ['G' => 'ganó', 'E' => 'empató', 'P' => 'perdió'];
    $columnas = ['corners' => 'Córners', 'tarjetas' => 'Tarj.', 'remates' => 'Rem.', 'remates_a_puerta' => 'Al arco'];
    $decimal = fn (?float $x) => $x === null ? null : number_format($x, 1);
    // Antes / después: "hace 3 días", "en 1 día", "el mismo día"
    $cuando = fn (int $d, string $palabra) => $d === 0 ? 'el mismo día' : $palabra.' '.$d.($d === 1 ? ' día' : ' días');
@endphp

<x-tarjeta titulo="Cómo llegan" class="min-w-0">
    @foreach ($lados as $lado => $equipo)
        <div @class(['mt-4' => ! $loop->first])>
            <div class="flex items-baseline justify-between gap-2">
                <p class="min-w-0 font-semibold text-texto truncate">{{ $equipo }}</p>
                @if ($descanso[$lado])
                    <p class="text-xs text-secundario whitespace-nowrap">{{ $descanso[$lado]['dias'] }} días de descanso</p>
                @endif
            </div>
            {{-- Partido anterior y siguiente (solo ligas y Champions) y posibles rotaciones (Calendario) --}}
            @php($cal = $calendario[$lado] ?? ['antes' => null, 'despues' => null])
            @if ($cal['antes'] || $cal['despues'])
                <p class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-secundario">
                    @if ($cal['antes'])
                        <span>Antes: {{ $cal['antes']['competicion'] }} {{ $cuando($cal['antes']['dias'], 'hace') }}</span>
                    @endif
                    @if ($cal['despues'])
                        <span>Después: {{ $cal['despues']['rival'] }} ({{ $cal['despues']['competicion'] }}) {{ $cuando($cal['despues']['dias'], 'en') }}</span>
                    @endif
                </p>
            @endif
            @if (($cal['antes']['rotaciones'] ?? false) || ($cal['despues']['rotaciones'] ?? false))
                <x-rotaciones class="mt-1" aviso />
            @endif
            @if ($forma[$lado])
                <table class="mt-1.5 w-full table-fixed tabular-nums">
                    <thead>
                        <tr class="text-[11px] text-secundario">
                            <th class="w-[42%] py-1 text-left font-medium">Partido</th>
                            @foreach ($columnas as $titulo)
                                <th class="py-1 text-center font-medium">{{ $titulo }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    {{-- Un tbody por partido: al tocar la fila (o Enter / espacio) se abre debajo el detalle; otra vez lo cierra --}}
                    @foreach ($forma[$lado] as $x)
                        @php($fz = $x['fuerza'] ?? ['letra' => null])
                        <tbody x-data="{ abierto: false }">
                            <tr class="border-t border-borde align-middle cursor-pointer hover:bg-fila/50" role="button" tabindex="0"
                                :aria-expanded="abierto" @click="abierto = ! abierto"
                                @keydown.enter.prevent="abierto = ! abierto" @keydown.space.prevent="abierto = ! abierto">
                                <td class="py-1.5 pr-1 text-left">
                                    <div class="flex items-center gap-1 min-w-0 text-xs text-texto">
                                        <span class="w-4 h-4 shrink-0 rounded text-[10px] font-bold flex items-center justify-center {{ $cuadrito($x['resultado']) }}">{{ $x['resultado'] }}<span class="sr-only">: {{ $palabra[$x['resultado']] ?? '' }}</span></span>
                                        <span class="font-semibold whitespace-nowrap">{{ $x['marcador'] }}</span>
                                        <span class="truncate">{{ $x['rival'] }}</span>
                                    </div>
                                    <div class="mt-0.5 text-[11px] leading-tight text-secundario truncate"
                                         title="{{ $x['rival'] }} · {{ $x['marcador'] }} · {{ $x['casa'] ? 'local' : 'visita' }}{{ $fz['letra'] ? " · puesto {$fz['puesto']} de {$fz['de']}" : '' }} · {{ $x['competicion'] }}">
                                        {{ $fz['letra'] ?? '—' }} · {{ $x['casa'] ? 'casa' : 'visita' }}@if ($x['mt']) · MT {{ $x['mt'] }}@endif
                                        <span class="sr-only">{{ $fz['letra'] ? " (puesto {$fz['puesto']} de {$fz['de']})" : '' }} · {{ $x['competicion'] }}</span>
                                    </div>
                                </td>
                                @foreach (array_keys($columnas) as $dato)
                                    @php($real = $x['reales'][$dato] ?? null)
                                    @php($esperado = $x['esperados'][$dato] ?? null)
                                    <td class="py-1.5 text-center leading-tight">
                                        @if ($real === null)
                                            <span class="text-sm text-secundario">—</span>
                                        @else
                                            {{-- Turquesa si pasó más de lo esperado; si no, normal (no es un error) --}}
                                            <span @class(['block text-sm font-bold', 'text-acento' => $esperado !== null && $real > $esperado, 'text-texto' => ! ($esperado !== null && $real > $esperado)])>{{ $real }}</span>
                                            @if ($esperado !== null)
                                                <span class="block text-[11px] text-secundario"><span class="sr-only">esperado </span>{{ $decimal($esperado) }}</span>
                                            @endif
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                            <tr x-show="abierto" style="display: none">
                                <td colspan="5" class="pb-2 text-[11px] leading-snug text-secundario">
                                    <p class="text-texto">
                                        {{ $x['rival'] }}{{ $fz['letra'] ? " · puesto {$fz['puesto']} de {$fz['de']}" : '' }} ·
                                        {{ $x['casa'] ? 'local' : 'visita' }} · {{ $x['competicion'] }}
                                    </p>
                                    {{-- Del equipo: a favor – en contra --}}
                                    <p class="flex flex-wrap gap-x-1.5 tabular-nums">
                                        @forelse ($x['numeros'] ?? [] as $n)
                                            <span class="whitespace-nowrap">{{ $n['nombre'] }} <b class="text-texto">{{ $n['favor'] }}–{{ $n['contra'] }}</b>{{ $loop->last ? '' : ' ·' }}</span>
                                        @empty
                                            <span>—</span>
                                        @endforelse
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    @endforeach
                </table>
            @else
                <p class="mt-1 text-sm text-secundario">Sin partidos guardados.</p>
            @endif
        </div>
    @endforeach

    @if ($hoySeEspera ?? null)
        <div class="mt-3 flex flex-wrap items-baseline justify-between gap-x-2 rounded-fila bg-acento/10 px-2.5 py-2 text-xs tabular-nums">
            <span class="text-secundario">Hoy se espera</span>
            <span class="text-texto">
                @foreach (['corners' => 'córn.', 'tarjetas' => 'tarj.', 'remates' => 'rem.', 'remates_a_puerta' => 'arco'] as $dato => $corto)
                    @continue($hoySeEspera[$dato] === null)
                    <span class="whitespace-nowrap"><b class="text-acento">{{ $decimal($hoySeEspera[$dato]) }}</b> {{ $corto }}</span>{{ $loop->last ? '' : ' ·' }}
                @endforeach
            </span>
        </div>
    @endif

    <p class="mt-3 text-xs text-apagado">
        El más reciente, arriba. Toca un partido para ver el rival, su puesto y los números del equipo (a favor – en
        contra). Grande = lo que pasó (total del partido, los dos equipos). Chico = lo que esperaba el
        modelo antes de ese partido (calculado solo con datos de antes). En turquesa, cuando pasó más de lo esperado.
        F fuerte · M medio · D débil (puesto del rival en la tabla antes de ese partido). MT = medio tiempo. Copas o sin
        datos: "—".
        "Antes" y "Después": partido anterior y siguiente guardados (solo ligas y Champions; no hay calendario de Europa
        League, Conference ni copas nacionales). "Posibles rotaciones": a 4 días o menos, el siguiente es de otra
        competición o el anterior fue de una competición importante.
    </p>
</x-tarjeta>
