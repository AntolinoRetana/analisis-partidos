@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\ConfianzaDelPartido;
    use App\Services\Presentacion\Porcentaje;
    use App\Services\Presentacion\TiposDeMercado;

    // Enlace con los filtros actuales y algún cambio
    $url = fn (array $cambios) => route('dashboard', array_filter(array_merge($filtros, $cambios), fn ($v) => $v !== null));
    $chip = fn (bool $activo) => 'inline-flex items-center min-h-boton px-4 rounded-full border text-sm font-semibold whitespace-nowrap '
        .($activo ? 'bg-acento/[.14] border-acento/50 text-acento' : 'bg-tarjeta border-borde text-secundario hover:text-texto');
    $segmento = fn (bool $activo) => 'inline-flex items-center min-h-boton px-4 text-sm font-semibold '
        .($activo ? 'bg-acento text-fondo' : 'text-secundario hover:text-texto');
    $fila = fn ($f, $m) => (new ConfianzaDelPartido($pronosticos[$f->id], $f->homeTeam->name, $f->awayTeam->name))->fila($m);
    // Tarjetas: 3 columnas en PC, 2 en tableta y 1 en el celular
    $cuadricula = 'grid gap-3 grid-cols-[repeat(auto-fill,minmax(min(340px,100%),1fr))]';
@endphp

<x-app-layout>
    <div class="max-w-6xl mx-auto px-4 py-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold text-texto">Próximos partidos</h1>
            <div class="flex flex-wrap gap-2">
                <div class="flex rounded-fila border border-borde bg-tarjeta overflow-hidden">
                    @foreach ($opcionesDias as $d)
                        <a href="{{ $url(['dias' => $d]) }}" class="{{ $segmento($d === $dias) }}">{{ $d }} días</a>
                    @endforeach
                </div>
                <div class="flex rounded-fila border border-borde bg-tarjeta overflow-hidden">
                    <a href="{{ $url(['vista' => null]) }}" class="{{ $segmento($vista === 'partidos') }}">Partidos</a>
                    <a href="{{ $url(['vista' => 'opciones']) }}" class="{{ $segmento($vista === 'opciones') }}">Opciones</a>
                </div>
            </div>
        </div>

        @if ($competiciones->count() > 1)
            <div class="flex gap-2 overflow-x-auto pb-1 -mx-4 px-4">
                <a href="{{ $url(['competicion' => null]) }}" class="{{ $chip(! $competicion) }}">Todas las ligas</a>
                @foreach ($competiciones as $c)
                    <a href="{{ $url(['competicion' => $c->id]) }}" class="{{ $chip($competicion === $c->id) }}">{{ $c->name }}</a>
                @endforeach
            </div>
        @endif

        <div class="flex gap-2 overflow-x-auto pb-1 -mx-4 px-4">
            <a href="{{ $url(['tipo' => null]) }}" class="{{ $chip($tipo === null) }}">Todos los mercados</a>
            @foreach (TiposDeMercado::EN_PANTALLA as $clave => $nombre)
                <a href="{{ $url(['tipo' => $clave]) }}" class="{{ $chip($tipo === $clave) }}">{{ $nombre }}</a>
            @endforeach
        </div>

        <div class="flex gap-2 overflow-x-auto pb-1 -mx-4 px-4 items-center">
            <span class="text-sm text-secundario whitespace-nowrap">Desde:</span>
            @foreach ([Nivel::Alta, Nivel::MediaAlta, Nivel::Media] as $n)
                <a href="{{ $url(['nivel' => $n->value]) }}" class="{{ $chip($nivel === $n) }}">{{ $n->nombre() }}</a>
            @endforeach
            <a href="{{ $url(['casi' => $ocultar ? '0' : null]) }}" class="{{ $chip($ocultar) }}">{{ $ocultar ? '✓ ' : '' }}Ocultar casi seguras</a>
        </div>

        @if ($vista === 'opciones')
            @if ($opciones->isEmpty())
                <x-tarjeta><p class="text-sm text-secundario">Ninguna opción con estos filtros.</p></x-tarjeta>
            @else
                <div class="{{ $cuadricula }}">
                    @foreach ($opciones as $o)
                        @php($f = $o['partido'])
                        <a href="{{ route('partidos.show', $f) }}" class="min-w-0 block rounded-tarjeta border border-borde bg-tarjeta p-3 hover:border-acento/50">
                            <p class="mb-2 text-xs text-secundario truncate">
                                {{ $f->homeTeam->name }} – {{ $f->awayTeam->name }} · {{ $f->season->competition->name }} ·
                                {{ $f->kickoff_at->local()->translatedFormat('D d/m H:i') }}
                            </p>
                            <x-opcion :fila="$fila($f, $o['m'])" />
                        </a>
                    @endforeach
                </div>
            @endif
            <p class="text-xs text-apagado">Una opción por partido y tipo de mercado, solo partidos por jugar. Para un fold, una sola opción por partido.</p>
        @else
            @forelse ($porDia as $partidos)
                <section class="space-y-2">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-secundario">{{ ucfirst($partidos->first()->kickoff_at->local()->translatedFormat('l j \d\e F')) }}</h2>

                    <div class="{{ $cuadricula }}">
                        @foreach ($partidos as $f)
                            @php($p = $pronosticos[$f->id])
                            <a href="{{ route('partidos.show', $f) }}" class="min-w-0 flex flex-col gap-3 rounded-tarjeta border border-borde bg-tarjeta p-4 hover:border-acento/50">
                                <div class="flex items-center justify-between gap-2 text-xs text-secundario">
                                    <span class="truncate">{{ $f->season->competition->name }}</span>
                                    @if ($final = $f->textoFinal())
                                        <span class="rounded-full bg-white px-2.5 py-1 text-xs font-bold text-fondo tabular-nums whitespace-nowrap">{{ $final }}</span>
                                    @else
                                        <span class="whitespace-nowrap tabular-nums font-semibold text-texto">{{ $f->kickoff_at->local()->format('H:i') }}</span>
                                    @endif
                                </div>

                                <h3 class="font-titulo text-lg font-semibold leading-tight text-texto">{{ $f->homeTeam->name }} – {{ $f->awayTeam->name }}</h3>

                                @if ($c = $cabeceras[$f->id])
                                    <div class="space-y-2">
                                        <p class="text-sm font-semibold text-texto">
                                            @if ($c['favorito'])
                                                Favorito: {{ $c['favorito']['equipo'] }} ({{ Porcentaje::texto($c['favorito']['probabilidad']) }})
                                            @else
                                                Partido parejo
                                            @endif
                                        </p>
                                        @if ($c['unox2'])
                                            <x-barra-1x2 :local="$c['unox2']['local']" :empate="$c['unox2']['empate']" :visita="$c['unox2']['visita']"
                                                         :nombres="['local' => $f->homeTeam->name, 'visita' => $f->awayTeam->name]" />
                                        @endif
                                        <p class="text-xs text-secundario">
                                            Goles esperados: <b class="text-texto tabular-nums">{{ number_format($c['goles']['local'], 1) }} – {{ number_format($c['goles']['visita'], 1) }}</b>
                                            · {{ $c['goles']['frase'] }}
                                        </p>
                                    </div>
                                @endif

                                @if (! $p)
                                    <p class="text-sm text-secundario">Sin pronóstico</p>
                                @elseif ($mejores[$f->id] === [])
                                    <p class="text-sm text-secundario">Ninguna opción con estos filtros</p>
                                @else
                                    <div class="space-y-2">
                                        @foreach ($mejores[$f->id] as $m)
                                            <x-opcion :fila="$fila($f, $m)" />
                                        @endforeach
                                    </div>
                                @endif

                                @if ($p)
                                    @if ($p->absences === 'con_bajas')
                                        <p class="text-xs text-secundario">Con bajas marcadas (ya en el cálculo).</p>
                                    @elseif ($p->absences === 'revisadas')
                                        <p class="text-xs text-acento">Bajas revisadas: sin novedades.</p>
                                    @elseif (in_array('lesionados', $p->missing ?? [], true) && ! $f->textoFinal())
                                        <p class="rounded-fila bg-ambar/10 px-3 py-2 text-xs font-medium text-ambar">Sin datos de bajas: revisa Sofascore antes de apostar.</p>
                                    @endif
                                @endif
                            </a>
                        @endforeach
                    </div>
                </section>
            @empty
                <x-tarjeta><p class="text-secundario">No hay partidos guardados en esos días.</p></x-tarjeta>
            @endforelse
        @endif

        <p class="text-xs text-apagado">
            Horas de El Salvador. "Todos los mercados" no muestra los remates: se ven con su filtro. Orden: nivel de confianza y después cuánto pasa "sobre lo normal" (la probabilidad del
            modelo menos lo que pasa en un partido cualquiera de la liga). Casi seguras: pasan en el
            {{ round(config('presentacion.casi_segura') * 100) }} % o más de los partidos de la liga.
            ✓ acertó · ✗ falló.
        </p>
    </div>
</x-app-layout>
