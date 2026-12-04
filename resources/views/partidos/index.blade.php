@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\ConfianzaDelPartido;
    use App\Services\Presentacion\Porcentaje;
    use App\Services\Presentacion\TiposDeMercado;

    // Enlace con los filtros actuales y algún cambio
    $url = fn (array $cambios) => route('dashboard', array_filter(array_merge($filtros, $cambios), fn ($v) => $v !== null));
    $chip = fn (bool $activo) => 'px-3 py-1.5 rounded-full whitespace-nowrap shadow-sm '.($activo ? 'bg-gray-800 text-white' : 'bg-white text-gray-600');
    $fila = fn ($f, $m) => (new ConfianzaDelPartido($pronosticos[$f->id], $f->homeTeam->name, $f->awayTeam->name))->fila($m);
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <h1 class="text-xl font-semibold text-gray-900">Próximos partidos</h1>
            <div class="flex rounded-lg bg-white shadow-sm text-sm overflow-hidden">
                @foreach ($opcionesDias as $d)
                    <a href="{{ $url(['dias' => $d]) }}"
                       @class(['px-3 py-1.5', 'bg-gray-800 text-white' => $d === $dias, 'text-gray-600' => $d !== $dias])>{{ $d }} días</a>
                @endforeach
            </div>
        </div>

        <div class="flex rounded-lg bg-white shadow-sm text-sm overflow-hidden w-fit">
            <a href="{{ $url(['vista' => null]) }}" @class(['px-3 py-1.5', 'bg-gray-800 text-white' => $vista === 'partidos', 'text-gray-600' => $vista !== 'partidos'])>Partidos</a>
            <a href="{{ $url(['vista' => 'opciones']) }}" @class(['px-3 py-1.5', 'bg-gray-800 text-white' => $vista === 'opciones', 'text-gray-600' => $vista !== 'opciones'])>Opciones</a>
        </div>

        @if ($competiciones->count() > 1)
            <div class="flex gap-2 overflow-x-auto pb-1 text-sm">
                <a href="{{ $url(['competicion' => null]) }}" class="{{ $chip(! $competicion) }}">Todas</a>
                @foreach ($competiciones as $c)
                    <a href="{{ $url(['competicion' => $c->id]) }}" class="{{ $chip($competicion === $c->id) }}">{{ $c->name }}</a>
                @endforeach
            </div>
        @endif

        <div class="flex gap-2 overflow-x-auto pb-1 text-sm">
            <a href="{{ $url(['tipo' => null]) }}" class="{{ $chip($tipo === null) }}">Todos</a>
            @foreach (TiposDeMercado::TIPOS as $clave => $nombre)
                <a href="{{ $url(['tipo' => $clave]) }}" class="{{ $chip($tipo === $clave) }}">{{ $nombre }}</a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-gray-500">Desde:</span>
            @foreach ([Nivel::Alta, Nivel::MediaAlta, Nivel::Media] as $n)
                <a href="{{ $url(['nivel' => $n->value]) }}" class="{{ $chip($nivel === $n) }}">{{ $n->nombre() }}</a>
            @endforeach
            <a href="{{ $url(['casi' => $ocultar ? '0' : null]) }}" class="{{ $chip($ocultar) }}">{{ $ocultar ? '✓ ' : '' }}Ocultar casi seguras</a>
        </div>

        @if ($vista === 'opciones')
            <x-tarjeta>
                @forelse ($opciones as $o)
                    @php($f = $o['partido'])
                    <a href="{{ route('partidos.show', $f) }}" class="block border-b border-gray-100 last:border-0 active:bg-gray-50">
                        <x-opcion :fila="$fila($f, $o['m'])" />
                        <p class="-mt-1 pb-1.5 text-xs text-gray-500 truncate">
                            {{ $f->homeTeam->name }} – {{ $f->awayTeam->name }} · {{ $f->season->competition->name }} ·
                            {{ $f->kickoff_at->local()->translatedFormat('D d/m H:i') }}
                        </p>
                    </a>
                @empty
                    <p class="text-sm text-gray-600">Ninguna opción con estos filtros.</p>
                @endforelse
            </x-tarjeta>
            <p class="text-xs text-gray-500">Una opción por partido y tipo de mercado, solo partidos por jugar. Para un fold, una sola opción por partido.</p>
        @else
            @forelse ($porDia as $partidos)
                <div class="space-y-2">
                    <h2 class="text-sm font-semibold text-gray-500">{{ ucfirst($partidos->first()->kickoff_at->local()->translatedFormat('l j \d\e F')) }}</h2>

                    @foreach ($partidos as $f)
                        @php($p = $pronosticos[$f->id])
                        <a href="{{ route('partidos.show', $f) }}" class="block bg-white rounded-xl shadow-sm p-3 active:bg-gray-50">
                            <div class="flex justify-between gap-2 text-xs text-gray-500">
                                <span class="truncate">{{ $f->season->competition->name }}</span>
                                <span class="whitespace-nowrap tabular-nums">{{ $f->kickoff_at->local()->format('H:i') }}</span>
                            </div>
                            <div class="mt-1 flex justify-between items-center gap-2">
                                <div class="min-w-0 font-medium text-gray-900 truncate">{{ $f->homeTeam->name }} – {{ $f->awayTeam->name }}</div>
                                @if ($final = $f->textoFinal())
                                    <div class="rounded-full bg-gray-900 px-2 py-0.5 text-xs font-bold text-white tabular-nums whitespace-nowrap">{{ $final }}</div>
                                @endif
                            </div>
                            @if ($c = $cabeceras[$f->id])
                                <div class="mt-2 rounded-lg bg-gray-50 px-2.5 py-2 space-y-1.5">
                                    <p class="text-sm font-semibold text-gray-900">
                                        @if ($c['favorito'])
                                            Favorito: {{ $c['favorito']['equipo'] }} ({{ Porcentaje::texto($c['favorito']['probabilidad']) }})
                                        @else
                                            Partido parejo
                                        @endif
                                    </p>
                                    @if ($c['unox2'])
                                        <x-barra-1x2 :local="$c['unox2']['local']" :empate="$c['unox2']['empate']" :visita="$c['unox2']['visita']" />
                                    @endif
                                    <p class="text-xs text-gray-600">
                                        Goles esperados: <b class="text-gray-900 tabular-nums">{{ number_format($c['goles']['local'], 1) }} – {{ number_format($c['goles']['visita'], 1) }}</b>
                                        · {{ $c['goles']['frase'] }}
                                    </p>
                                </div>
                            @endif
                            @if (! $p)
                                <p class="mt-2 text-xs text-gray-400">Sin pronóstico</p>
                            @elseif ($mejores[$f->id] === [])
                                <p class="mt-2 text-xs text-gray-400">Ninguna opción con estos filtros</p>
                            @else
                                <div class="mt-1 divide-y divide-gray-100">
                                    @foreach ($mejores[$f->id] as $t => $m)
                                        <x-opcion :fila="$fila($f, $m)" :etiqueta="TiposDeMercado::TIPOS[$t]" />
                                    @endforeach
                                </div>
                                @if ($p->absences === 'con_bajas')
                                    <p class="mt-1 text-xs text-gray-600">Con bajas marcadas (ya en el cálculo).</p>
                                @elseif ($p->absences === 'revisadas')
                                    <p class="mt-1 text-xs text-green-700">Bajas revisadas: sin novedades.</p>
                                @elseif (in_array('lesionados', $p->missing ?? [], true))
                                    <p class="mt-1 text-xs text-amber-700">Sin datos de bajas: revisa Sofascore antes de apostar.</p>
                                @endif
                            @endif
                        </a>
                    @endforeach
                </div>
            @empty
                <x-tarjeta><p class="text-gray-600">No hay partidos guardados en esos días.</p></x-tarjeta>
            @endforelse
        @endif

        <p class="text-xs text-gray-500">
            Horas de El Salvador. "Todos" no muestra los remates: se ven con su filtro. Orden: nivel de confianza y después cuánto pasa "sobre lo normal" (la probabilidad del
            modelo menos lo que pasa en un partido cualquiera de la liga). Casi seguras: pasan en el
            {{ round(config('presentacion.casi_segura') * 100) }} % o más de los partidos de la liga.
        </p>
    </div>
</x-app-layout>
