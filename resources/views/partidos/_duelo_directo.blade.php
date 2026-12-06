{{-- Duelo directo (DueloDirecto): los últimos enfrentamientos, la racha y los promedios, desde 2021/22.
     En los derbis va a la vista; en los demás partidos, plegado en "Más datos" ($plegado). --}}
@if ($duelo)
    @php($titulo = 'Duelo directo')
    <section class="min-w-0 rounded-tarjeta border border-borde bg-tarjeta p-4" x-data="{ abierto: {{ $plegado ? 'false' : 'true' }} }">
        @if ($plegado)
            <button type="button" @click="abierto = ! abierto" :aria-expanded="abierto"
                    class="flex w-full min-h-boton items-center justify-between gap-2 text-left">
                <h3 class="font-titulo text-sm font-semibold uppercase tracking-wide text-secundario">{{ $titulo }} ({{ $duelo['total'] }})</h3>
                <span class="text-secundario" x-text="abierto ? '▴' : '▾'">▾</span>
            </button>
        @else
            <div class="flex items-center justify-between gap-2">
                <h3 class="font-titulo text-sm font-semibold uppercase tracking-wide text-secundario">{{ $titulo }}</h3>
                <span class="rounded-full bg-ambar/15 px-2 py-0.5 text-[11px] font-semibold text-ambar">Derbi</span>
            </div>
        @endif

        <div x-show="abierto" @if ($plegado) style="display: none" @endif>
            @if ($duelo['rachas'])
                <ul class="mt-2 space-y-1 text-sm font-semibold text-acento">
                    @foreach ($duelo['rachas'] as $r)
                        <li>{{ $r }}</li>
                    @endforeach
                </ul>
            @endif

            <p class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-secundario tabular-nums">
                @foreach ($duelo['promedios'] as $x)
                    <span class="whitespace-nowrap">{{ $x['nombre'] }} <b class="text-texto">{{ number_format($x['promedio'], 1) }}</b> ({{ $x['partidos'] }})</span>
                @endforeach
            </p>

            <ul class="mt-2 divide-y divide-borde text-xs tabular-nums">
                @foreach ($duelo['partidos'] as $x)
                    <li class="grid grid-cols-[4.25rem_minmax(0,1fr)_auto] items-center gap-2 py-1.5">
                        <span class="text-secundario">{{ $x['fecha']->format('d/m/y') }}</span>
                        <span class="flex min-w-0 items-center gap-1.5 text-texto">
                            <span @class(['truncate', 'font-semibold' => $x['gano'] === 'local', 'text-secundario' => $x['gano'] === 'visita'])>{{ $x['local'] }}</span>
                            <b class="shrink-0 rounded bg-fila px-1.5 py-0.5 text-texto">{{ $x['marcador'] }}</b>
                            <span @class(['truncate', 'font-semibold' => $x['gano'] === 'visita', 'text-secundario' => $x['gano'] === 'local'])>{{ $x['visita'] }}</span>
                        </span>
                        <span class="text-right text-secundario whitespace-nowrap">{{ $x['mt'] ? "MT {$x['mt']}" : '' }}</span>
                    </li>
                @endforeach
            </ul>

            <p class="mt-2 text-xs text-apagado">
                Desde 2021/22, todas las competiciones guardadas ({{ $duelo['total'] }} {{ $duelo['total'] === 1 ? 'duelo' : 'duelos' }}; se ven los últimos {{ count($duelo['partidos']) }}).
                Promedios por partido (los dos equipos) de los que se ven; entre paréntesis, cuántos tienen el dato. En negrita, el que ganó.
            </p>
        </div>
    </section>
@endif
