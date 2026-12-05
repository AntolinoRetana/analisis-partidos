{{-- Cómo llegan: los últimos 5 de cada equipo como cuadritos G/E/P (el más reciente a la derecha) y el detalle --}}
@php
    $cuadrito = fn (string $r) => match ($r) {
        'G' => 'bg-acento text-fondo',
        'E' => 'bg-barra-empate text-texto',
        default => 'bg-barra-visita text-fondo',
    };
    $palabra = ['G' => 'ganó', 'E' => 'empató', 'P' => 'perdió'];
@endphp

<x-tarjeta titulo="Cómo llegan" class="min-w-0">
    @foreach ($lados as $lado => $equipo)
        <div @class(['mt-4 pt-4 border-t border-borde' => ! $loop->first]) x-data="{ detalle: false }">
            <div class="flex items-center justify-between gap-2">
                <p class="min-w-0 font-semibold text-texto truncate">{{ $equipo }}</p>
                @if ($descanso[$lado])
                    <p class="text-xs text-secundario whitespace-nowrap">{{ $descanso[$lado]['dias'] }} días de descanso</p>
                @endif
            </div>
            @if ($forma[$lado])
                <div class="relative mt-2 flex items-center gap-1.5">
                    @foreach (array_reverse($forma[$lado]) as $x)
                        @php($fz = $x['fuerza'] ?? ['letra' => null])
                        @php($detalle = $x['rival'].' · '.$x['marcador'].' · '.($x['casa'] ? 'local' : 'visita').' · '
                            .($fz['letra'] ? "puesto {$fz['puesto']} de {$fz['de']}" : 'sin tabla'))
                        {{-- Cuadrito G/E/P y debajo la fuerza del rival; el detalle sale encima de la fila al pasar el mouse o al tocar --}}
                        <div x-data="{ ver: false }" @click.outside="ver = false"
                             @pointerenter="if ($event.pointerType === 'mouse') ver = true" @pointerleave="if ($event.pointerType === 'mouse') ver = false">
                            <button type="button" @click="if ($event.pointerType !== 'mouse') ver = ! ver" :aria-expanded="ver" title="{{ $detalle }}"
                                    class="flex flex-col items-center gap-0.5 min-h-boton">
                                <span class="w-8 h-8 rounded-md text-sm font-bold flex items-center justify-center {{ $cuadrito($x['resultado']) }}">{{ $x['resultado'] }}</span>
                                <span class="text-[11px] font-semibold leading-none text-secundario">{{ $fz['letra'] ?? '—' }}</span>
                                <span class="sr-only">: {{ $palabra[$x['resultado']] ?? '' }}. {{ $detalle }}</span>
                            </button>
                            <div x-show="ver" x-transition style="display: none" role="tooltip"
                                 class="absolute bottom-full left-0 z-30 mb-1 w-max max-w-full rounded-fila border border-borde bg-menu px-2.5 py-1.5 text-xs text-texto shadow-xl">
                                {{ $detalle }}
                            </div>
                        </div>
                    @endforeach
                    <button type="button" @click="detalle = ! detalle" class="ml-auto min-h-boton px-2 text-xs font-semibold text-acento">
                        <span x-show="! detalle">Ver partidos</span><span x-show="detalle" style="display: none">Esconder</span>
                    </button>
                </div>
                <div x-show="detalle" style="display: none" class="mt-2 space-y-1.5">
                    @foreach ($forma[$lado] as $x)
                        <div class="rounded-fila bg-fila px-3 py-2 text-sm">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 shrink-0 rounded text-xs font-bold flex items-center justify-center {{ $cuadrito($x['resultado']) }}">{{ $x['resultado'] }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-texto">{{ $x['casa'] ? 'vs' : 'en' }} {{ $x['rival'] }}</div>
                                <div class="text-xs text-secundario truncate">{{ $x['fecha']->format('d/m') }} · {{ $x['casa'] ? 'casa' : 'fuera' }} · {{ $x['competicion'] }}@if ($x['fuerza']['letra'] ?? null) · rival {{ $x['fuerza']['puesto'] }}.º de {{ $x['fuerza']['de'] }}@endif</div>
                            </div>
                            <span class="font-semibold tabular-nums text-texto">{{ $x['marcador'] }}</span>
                        </div>
                        {{-- Córners, tarjetas, remates y al arco: a favor – en contra (se parte en dos líneas si no cabe) --}}
                        <p class="mt-1 flex flex-wrap gap-x-1.5 text-xs text-secundario tabular-nums">
                            @forelse ($x['numeros'] ?? [] as $n)
                                <span class="whitespace-nowrap">{{ $n['nombre'] }} <b class="text-texto">{{ $n['favor'] }}–{{ $n['contra'] }}</b>{{ $loop->last ? '' : ' ·' }}</span>
                            @empty
                                <span>—</span>
                            @endforelse
                        </p>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="mt-1 text-sm text-secundario">Sin partidos guardados.</p>
            @endif
        </div>
    @endforeach
    <p class="mt-3 text-xs text-apagado">G ganó · E empató · P perdió. El más reciente, a la derecha. En "Ver partidos", córners, tarjetas, remates y al arco: a favor – en contra.</p>
    <p class="mt-1 text-xs text-apagado">F fuerte · M medio · D débil (puesto del rival en la tabla antes de ese partido)</p>
</x-tarjeta>
