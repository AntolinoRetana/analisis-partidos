@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\ConfianzaDelPartido;
    use App\Services\Presentacion\Porcentaje;
    use App\Services\Presentacion\TiposDeMercado;

    // Enlace con los filtros actuales y algún cambio (mismos parámetros de siempre)
    $url = fn (array $cambios) => route('dashboard', array_filter(array_merge($filtros, $cambios), fn ($v) => $v !== null));
    $segmento = fn (bool $activo) => 'inline-flex items-center min-h-boton px-2.5 2xl:px-4 text-sm font-semibold whitespace-nowrap '
        .($activo ? 'bg-acento text-fondo' : 'text-secundario hover:text-texto');
    $opcionDeMenu = fn (bool $activa) => 'flex items-center min-h-boton px-4 text-sm whitespace-nowrap hover:bg-fila '
        .($activa ? 'font-semibold text-acento' : 'text-texto');
    $fila = fn ($f, $m) => (new ConfianzaDelPartido($pronosticos[$f->id], $f->homeTeam->name, $f->awayTeam->name))->fila($m);
    // Tarjetas: 5 columnas en un monitor grande, 4 en una laptop, 1 en el celular
    $cuadricula = 'grid gap-3 grid-cols-[repeat(auto-fill,minmax(min(290px,100%),1fr))]';
    $notaOtros = 'Bet365 ofrece una sola línea por equipo (la elige la casa): revisa si coincide.';
    $ayudaAmbos = \App\Services\Presentacion\CabeceraDelPartido::AYUDA_AMBOS;
    $nombreDias = [2 => 'Hoy y mañana', 7 => '7 días', 14 => '14 días'];
    $ligaElegida = $competiciones->firstWhere('id', $competicion)?->name ?? 'Todas';
    $niveles = [Nivel::Alta, Nivel::MediaAlta, Nivel::Media];
@endphp

<x-app-layout>
    <div class="max-w-pagina mx-auto px-4 md:px-8 py-5 space-y-4">
        {{-- Título y, a la derecha, la vista (así todos los filtros caben en una fila a 1280 px) --}}
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-2xl font-bold text-texto">Próximos partidos</h1>
            <div class="flex rounded-fila border border-borde bg-tarjeta overflow-hidden">
                <a href="{{ $url(['vista' => null]) }}" class="{{ $segmento($vista === 'partidos') }}">Partidos</a>
                <a href="{{ $url(['vista' => 'opciones']) }}" class="{{ $segmento($vista === 'opciones') }}">Mejores opciones</a>
            </div>
        </div>

        {{-- Filtros en una sola fila (en el celular se acomodan en varias) --}}
        <div class="flex flex-wrap items-center gap-1.5 2xl:gap-2">
            <div class="flex rounded-fila border border-borde bg-tarjeta overflow-hidden">
                @foreach ($opcionesDias as $d)
                    <a href="{{ $url(['dias' => $d]) }}" class="{{ $segmento($d === $dias) }}">{{ $nombreDias[$d] ?? "{$d} días" }}</a>
                @endforeach
            </div>

            @foreach ([
                ['Liga', e($ligaElegida), array_merge(
                    [['Todas', $url(['competicion' => null]), ! $competicion]],
                    $competiciones->map(fn ($c) => [$c->name, $url(['competicion' => $c->id]), $competicion === $c->id])->all())],
                ['Mercado', e($tipo ? TiposDeMercado::EN_PANTALLA[$tipo] : 'Todos'), array_merge(
                    [['Todos', $url(['tipo' => null]), $tipo === null]],
                    collect(TiposDeMercado::EN_PANTALLA)->map(fn ($n, $clave) => [$n, $url(['tipo' => $clave]), $tipo === $clave])->values()->all())],
                ['Nivel', e($nivel->nombre()).'<span class="hidden 2xl:inline"> o más</span>', array_map(fn (Nivel $n) => [$n->nombre().' o más', $url(['nivel' => $n->value]), $nivel === $n], $niveles)],
                ['Hora', e($hora ? config("presentacion.horas.{$hora}")[1] : 'Todas'), array_merge(
                    [['Todas', $url(['hora' => null]), $hora === null]],
                    collect(config('presentacion.horas'))->map(fn ($h, $clave) => [$h[0], $url(['hora' => $clave]), $hora === $clave])->values()->all())],
            ] as [$titulo, $elegido, $opcionesMenu])
                {{-- Si el menú no cabe a la derecha del botón (celular), se abre hacia la izquierda. Va por encima de la barra de
                     días; se cierra al tocar fuera, al hacer scroll o al tocar un chip de día --}}
                <div class="relative" x-data="{ abierto: false, izquierda: false }" @click.outside="abierto = false" @keydown.escape="abierto = false"
                     @scroll.window.passive="abierto = false" @cerrar-menus.window="abierto = false">
                    <button type="button" @click="izquierda = $el.getBoundingClientRect().left + 250 > window.innerWidth; abierto = ! abierto" :aria-expanded="abierto" aria-haspopup="true"
                            class="inline-flex items-center gap-1.5 min-h-boton px-2.5 2xl:px-4 rounded-fila border border-borde bg-tarjeta text-sm whitespace-nowrap hover:border-acento/50">
                        <span class="text-secundario">{{ $titulo }}:</span> <span class="font-semibold text-texto truncate max-w-[7.5rem] 2xl:max-w-none">{!! $elegido !!}</span> <span aria-hidden="true" class="text-secundario">▾</span>
                    </button>
                    <div x-show="abierto" x-transition style="display: none" :class="izquierda ? 'right-0' : 'left-0'"
                         class="absolute top-full z-[35] mt-1 min-w-[12rem] max-h-80 overflow-y-auto rounded-tarjeta border border-borde bg-tarjeta py-1 shadow-xl">
                        @foreach ($opcionesMenu as [$texto, $enlace, $activa])
                            <a href="{{ $enlace }}" class="{{ $opcionDeMenu($activa) }}" @if ($activa) aria-current="true" @endif>{{ $texto }}</a>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <a href="{{ $url(['casi' => $ocultar ? '0' : null]) }}" role="checkbox" aria-checked="{{ $ocultar ? 'true' : 'false' }}"
               class="inline-flex items-center gap-2 min-h-boton px-1 2xl:px-2 text-sm text-texto whitespace-nowrap">
                <span @class(['inline-flex items-center justify-center w-5 h-5 rounded border text-xs font-bold',
                    'bg-acento border-acento text-fondo' => $ocultar, 'border-secundario bg-fila' => ! $ocultar])>{{ $ocultar ? '✓' : '' }}</span>
                Ocultar casi seguras
            </a>

            {{-- Esconde los partidos que ya empezaron --}}
            <a href="{{ $url(['faltan' => $faltan ? null : '1']) }}" role="checkbox" aria-checked="{{ $faltan ? 'true' : 'false' }}"
               class="inline-flex items-center gap-2 min-h-boton px-1 2xl:px-2 text-sm text-texto whitespace-nowrap">
                <span @class(['inline-flex items-center justify-center w-5 h-5 rounded border text-xs font-bold',
                    'bg-acento border-acento text-fondo' => $faltan, 'border-secundario bg-fila' => ! $faltan])>{{ $faltan ? '✓' : '' }}</span>
                Solo los que faltan
            </a>

        </div>

        {{-- "Ambos equipos anotarán" llega como máximo a Media (precaución): con un nivel mayor la lista queda vacía --}}
        @if ($avisoAmbos)
            <x-tarjeta>
                <p data-aviso-ambos class="text-sm text-secundario">
                    Este mercado llega como máximo a Media (precaución).
                    <a href="{{ $url(['nivel' => 'media']) }}" class="inline-flex items-center min-h-boton text-acento underline">Ver con Nivel: Media</a>
                </p>
            </x-tarjeta>
        @endif

        @if ($vista === 'opciones')
            @if ($opciones['bet365']->isEmpty() && $opciones['otros']->isEmpty())
                @unless ($avisoAmbos)
                    <x-tarjeta><p class="text-sm text-secundario">Ninguna opción con estos filtros.</p></x-tarjeta>
                @endunless
            @else
                {{-- Primero lo que se apuesta tal cual en Bet365; después "Otros datos" (lo de un solo equipo) --}}
                @foreach (['bet365', 'otros'] as $grupo)
                    @continue($opciones[$grupo]->isEmpty())
                    @if ($grupo === 'otros')
                        <div class="pt-2">
                            <h2 class="font-titulo text-sm font-semibold uppercase tracking-wide text-texto">Otros datos</h2>
                            <p class="text-xs text-secundario">{{ $notaOtros }}</p>
                        </div>
                    @endif
                    <div class="{{ $cuadricula }}">
                        @foreach ($opciones[$grupo] as $o)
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
                @endforeach
            @endif
            <p class="text-xs text-apagado">Una opción por partido y tipo de mercado (y aparte, en "Otros datos"), solo partidos por jugar. Para un fold, una sola opción por partido.</p>
        @else
            @if ($diasDeLaLista === [])
                <x-tarjeta><p class="text-secundario">No hay partidos guardados en esos días.</p></x-tarjeta>
            @else
            {{-- Días desplegables (Alpine, resources/js/app.js): lo abierto se recuerda solo durante el día de hoy --}}
            <div x-data="diasDeLaLista(@js(now()->local()->toDateString()), @js(collect($diasDeLaLista)->where('abierto')->pluck('fecha')->values()))" class="space-y-3">
                {{-- Barra de días fija debajo del menú; en el celular se desliza de lado --}}
                <nav aria-label="Días" class="sticky top-12 z-30 -mx-4 md:-mx-8 px-4 md:px-8 py-1.5 bg-fondo/95 backdrop-blur border-b border-borde">
                    <div x-ref="chips" class="flex gap-1.5 overflow-x-auto [scrollbar-width:none]">
                        @foreach ($diasDeLaLista as $d)
                            <button type="button" data-chip="{{ $d['fecha'] }}" @click="ir('{{ $d['fecha'] }}')"
                                    :aria-current="activo === '{{ $d['fecha'] }}' ? 'true' : null"
                                    :class="activo === '{{ $d['fecha'] }}' ? 'bg-acento border-acento text-fondo' : 'bg-tarjeta border-borde text-secundario hover:text-texto'"
                                    class="shrink-0 inline-flex items-center min-h-boton px-3.5 rounded-full border text-sm font-semibold whitespace-nowrap">{{ $d['chip'] }}</button>
                        @endforeach
                    </div>
                </nav>

                <div class="flex justify-end gap-1.5">
                    <button type="button" @click="abrirTodos()" class="inline-flex items-center min-h-boton px-3 rounded-fila border border-borde bg-tarjeta text-xs font-semibold text-secundario hover:text-texto">Abrir todos</button>
                    <button type="button" @click="cerrarTodos()" class="inline-flex items-center min-h-boton px-3 rounded-fila border border-borde bg-tarjeta text-xs font-semibold text-secundario hover:text-texto">Cerrar todos</button>
                </div>

            @foreach ($diasDeLaLista as $d)
                @php($partidos = $porDia[$d['fecha']])
                <section id="dia-{{ $d['fecha'] }}" data-dia="{{ $d['fecha'] }}" class="scroll-mt-28 space-y-2">
                    {{-- Todo el encabezado abre y cierra el día --}}
                    <h2>
                        <button type="button" @click="alternar('{{ $d['fecha'] }}')" :aria-expanded="abierto('{{ $d['fecha'] }}') ? 'true' : 'false'"
                                aria-expanded="{{ $d['abierto'] ? 'true' : 'false' }}" aria-controls="partidos-{{ $d['fecha'] }}"
                                class="flex w-full flex-wrap items-center justify-between gap-x-3 gap-y-0.5 min-h-boton px-3 rounded-fila border border-borde bg-tarjeta text-left hover:border-acento/50">
                            <span class="flex items-center gap-2 text-base font-semibold text-texto">
                                {{-- Flecha SVG (igual en todos los navegadores): a la derecha cerrado, hacia abajo abierto --}}
                                <x-icono nombre="chevron" data-flecha class="w-4 h-4 shrink-0 text-acento transition-transform {{ $d['abierto'] ? 'rotate-90' : '' }}"
                                         x-bind:class="abierto('{{ $d['fecha'] }}') ? 'rotate-90' : 'rotate-0'" />
                                {{ $d['etiqueta'] }}
                            </span>
                            <span class="pl-5 text-xs font-normal tabular-nums text-secundario">{{ $d['conteo'] }}</span>
                        </button>
                    </h2>

                    <div id="partidos-{{ $d['fecha'] }}" x-show="abierto('{{ $d['fecha'] }}')" @if (! $d['abierto']) style="display: none" @endif class="{{ $cuadricula }} gap-y-5 pt-2">
                        @foreach ($partidos as $f)
                            @php($p = $pronosticos[$f->id])
                            @php($c = $cabeceras[$f->id])
                            @php($t = $tarjetas[$f->id])
                            {{-- Toda la tarjeta lleva al reporte (enlace estirado); "Otros datos" se abre sin salir de la lista --}}
                            <article class="relative min-w-0 flex flex-col gap-3 rounded-tarjeta border border-borde bg-tarjeta p-4 hover:border-acento/50">
                                {{-- Separador de hora: etiqueta chica sobre el borde de la primera tarjeta de cada tanda (no ocupa
                                     una fila, así la rejilla no cambia) --}}
                                @if ($loop->first || $f->kickoff_at->local()->format('H:i') !== $partidos[$loop->index - 1]->kickoff_at->local()->format('H:i'))
                                    <span data-hora class="absolute -top-2.5 left-3 rounded-full border border-borde bg-fondo px-2 text-[11px] font-semibold leading-4 tabular-nums text-secundario">{{ $f->kickoff_at->local()->format('H:i') }}</span>
                                @endif
                                <div class="flex items-center justify-between gap-2 text-xs text-secundario">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span class="truncate">{{ $f->season->competition->name }}</span>
                                        @if (\App\Services\Presentacion\DueloDirecto::esDerbi($f->homeTeam->name, $f->awayTeam->name))
                                            <span class="shrink-0 rounded-full bg-ambar/15 px-2 py-0.5 text-[11px] font-semibold text-ambar">Derbi</span>
                                        @endif
                                    </span>
                                    @if ($final = $f->textoFinal())
                                        <span class="rounded-full bg-white px-2.5 py-1 text-xs font-bold text-fondo tabular-nums whitespace-nowrap">{{ $final }}</span>
                                    @else
                                        <span class="whitespace-nowrap tabular-nums font-semibold text-texto">{{ $f->kickoff_at->local()->format('H:i') }}</span>
                                    @endif
                                </div>

                                <h3 class="font-titulo text-lg font-semibold leading-tight text-texto">
                                    <a href="{{ route('partidos.show', $f) }}" class="after:absolute after:inset-0 after:rounded-tarjeta">{{ $f->homeTeam->name }} – {{ $f->awayTeam->name }}</a>
                                </h3>
                                {{-- Calendario: el anterior o el siguiente, cerca y de otra competición --}}
                                @if ($rotaciones[$f->id] ?? false)
                                    <x-rotaciones class="-mt-1.5" />
                                @endif
                                {{-- Bajas y dudas marcadas: "Kane ❌ · Davies ⚠️" --}}
                                @include('partidos._chips_de_bajas', ['chips' => \App\Services\Presentacion\JugadoresDeLaBaja::chips($f), 'clase' => '-mt-1'])

                                @if ($c)
                                    <div class="space-y-2">
                                        <p class="text-sm font-semibold text-texto">
                                            @if ($c['favorito'])
                                                Favorito: {{ $c['favorito']['equipo'] }} ({{ Porcentaje::texto($c['favorito']['probabilidad']) }})
                                            @else
                                                Partido parejo
                                            @endif
                                        </p>
                                        @if ($c['unox2'])
                                            <x-barra-1x2 alto="h-1.5" :local="$c['unox2']['local']" :empate="$c['unox2']['empate']" :visita="$c['unox2']['visita']"
                                                         :nombres="['local' => $f->homeTeam->name, 'visita' => $f->awayTeam->name]" />
                                        @endif
                                        {{-- Esperados guardados en el pronóstico: total grande y local – visita debajo; en copas solo hay goles.
                                             Al final, "Ambos marcan" (el Sí y su nivel guardado): un dato, no una recomendación --}}
                                        <div data-cuadros class="grid grid-cols-[repeat(3,minmax(0,1fr))_minmax(0,1.35fr)] gap-1.5">
                                            @foreach (['goles' => 'Goles', 'corners' => 'Córners', 'tarjetas' => 'Tarjetas'] as $dato => $titulo)
                                                @if ($c[$dato])
                                                    <div class="min-w-0 rounded-fila bg-fila px-0.5 py-1.5 text-center">
                                                        <p class="text-[10px] leading-4 text-secundario whitespace-nowrap">{{ $titulo }}</p>
                                                        <p class="font-titulo text-lg font-bold leading-tight tabular-nums text-texto">{{ number_format($c[$dato]['total'], 1) }}</p>
                                                        <p class="text-[10px] leading-4 tabular-nums text-secundario whitespace-nowrap">({{ number_format($c[$dato]['local'], 1) }} – {{ number_format($c[$dato]['visita'], 1) }})</p>
                                                    </div>
                                                @endif
                                            @endforeach
                                            @if ($c['ambos'])
                                                <div data-ambos class="min-w-0 rounded-fila bg-fila px-0.5 py-1.5 text-center" title="{{ $ayudaAmbos }}">
                                                    <p class="text-[10px] leading-4 tracking-tight text-secundario whitespace-nowrap">Ambos marcan</p>
                                                    <p class="font-titulo text-lg font-bold leading-tight tabular-nums text-texto">{{ Porcentaje::texto($c['ambos']['probabilidad']) }}</p>
                                                    <p class="text-[10px] leading-4 text-secundario whitespace-nowrap">Sí{{ $c['ambos']['nivel'] ? ' · '.$c['ambos']['nivel']->nombre() : '' }}</p>
                                                </div>
                                            @endif
                                        </div>
                                        {{-- Copas: "Si jugaran como en sus ligas" (referencia guardada, solo si hay datos; no es pronóstico) --}}
                                        @php($ref = $f->season->competition->type === 'copa' ? $f->referenciaLigas : null)
                                        @php($refs = $ref ? array_filter(['🚩' => $ref->total('corners'), '👟' => $ref->total('remates'), '🎯' => $ref->total('remates_a_puerta')], fn ($x) => $x !== null) : [])
                                        @if ($refs)
                                            <p data-ref-ligas class="text-[11px] text-secundario tabular-nums" title="Si jugaran como en sus ligas: referencia sin ajuste por fuerza de liga, no es pronóstico">
                                                Ref. ligas: {{ collect($refs)->map(fn ($x, $i) => $i.' '.number_format($x, 1))->implode(' · ') }}
                                            </p>
                                        @endif
                                    </div>
                                @endif

                                @if (! $p)
                                    {{-- Solo se muestra el pronóstico de la versión vigente: los de versiones viejas no --}}
                                    <p class="text-sm text-secundario">{{ $sinPronostico[$f->id] ?? ($f->kickoff_at->isFuture() ? 'Pronóstico en camino' : 'Sin pronóstico') }}</p>
                                @elseif ($t['bet365'] === [] && $t['otros'] === [] && $f->season->competition->type === 'copa' && $nivel->orden() > \App\Futbol\Confianza\Nivel::Media->orden())
                                    {{-- Copas: tope Media hasta las alineaciones; el enlace cambia solo el nivel --}}
                                    <p class="text-sm text-secundario">
                                        En copas el nivel máximo es Media (faltan alineaciones).
                                        <a href="{{ $url(['nivel' => 'media']) }}" class="relative z-10 inline-flex items-center min-h-boton text-acento underline">Ver con Nivel: Media</a>
                                    </p>
                                @elseif ($t['bet365'] === [] && $t['otros'] === [])
                                    <p class="text-sm text-secundario">Ninguna opción con estos filtros</p>
                                @else
                                    @if ($t['bet365'] !== [])
                                        <div class="space-y-2">
                                            @foreach ($t['bet365'] as $m)
                                                <x-opcion :fila="$fila($f, $m)" />
                                            @endforeach
                                        </div>
                                    @endif
                                    {{-- Lo de un solo equipo, plegado --}}
                                    @if ($t['otros'] !== [])
                                        <div x-data="{ abierto: false }" class="relative z-10">
                                            <button type="button" @click="abierto = ! abierto" :aria-expanded="abierto"
                                                    class="flex w-full items-center justify-between min-h-boton text-sm font-semibold text-secundario hover:text-texto">
                                                <span>Otros datos ({{ count($t['otros']) }})</span>
                                                <span aria-hidden="true" x-text="abierto ? '▴' : '▾'">▾</span>
                                            </button>
                                            <div x-show="abierto" style="display: none" class="space-y-2">
                                                <p class="text-[11px] leading-snug text-secundario">{{ $notaOtros }}</p>
                                                @foreach ($t['otros'] as $m)
                                                    <x-opcion :fila="$fila($f, $m)" />
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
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
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
            </div>
            @endif
        @endif

        <p class="text-xs text-apagado">
            Horas de El Salvador. En cada tarjeta, las 2 mejores opciones que se apuestan tal cual en Bet365; lo de un solo equipo va en "Otros datos". "Todos" no muestra los remates: se ven con su filtro. La tarjeta no muestra "Mayor número" de córners (sí el reporte). Partidos de cada día por hora de inicio (a la misma hora, por liga y local). Opciones y "Mejores opciones": nivel de confianza y después cuánto pasa "sobre lo normal" (la probabilidad del
            modelo menos lo que pasa en un partido cualquiera de la liga). Casi seguras: pasan en el
            {{ round(config('presentacion.casi_segura') * 100) }} % o más de los partidos de la liga.
            ✓ acertó · ✗ falló. "Ambos marcan" en la tarjeta: {{ lcfirst($ayudaAmbos) }}
        </p>
    </div>
</x-app-layout>
