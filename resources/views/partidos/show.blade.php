@php
    use App\Services\Presentacion\CabeceraDelPartido;
    use App\Services\Presentacion\Porcentaje;

    $pct = fn (?float $x) => $x === null ? '—' : Porcentaje::texto($x);
    $local = $nombres['local'];
    $visita = $nombres['visita'];
    $lados = ['local' => $local, 'visita' => $visita];
    $d = $p?->details ?? [];
    // Nombres como en Bet365 (solo en pantalla)
    $conteos = ['corners' => 'Tiros de esquina', 'tarjetas' => 'Tarjetas (amarillas y rojas)', 'remates' => 'Remates', 'remates_a_puerta' => 'Remates al arco'];
    $th = 'text-xs font-medium text-secundario';
    // Favorito y goles, córners y tarjetas esperados (lo guardado en el pronóstico; en copas solo goles)
    $c = $p ? CabeceraDelPartido::de($p, $local, $visita) : null;
    // Botón "+" de cada opción: la acción de "Agregar al fold" que ya existe, solo antes del inicio
    $fold = $p && $porJugar ? route('apuestas.fold.agregar', $partido) : null;
    $chip = 'inline-flex items-center min-h-[32px] rounded-full px-3 text-xs font-semibold';
@endphp

<x-app-layout>
    <div class="max-w-pagina mx-auto px-4 md:px-8 py-4 space-y-4">
        <a href="{{ route('dashboard') }}" class="inline-flex items-center min-h-boton text-sm font-semibold text-secundario hover:text-texto">← Partidos</a>

        @if (session('aviso'))
            <p class="p-3 rounded-fila bg-acento/[.14] border border-acento/50 text-acento text-sm">{{ session('aviso') }}</p>
        @endif
        <x-input-error :messages="$errors->all()" />

        {{-- Cabecera: a la izquierda el partido, la barra 1X2 y el estado; a la derecha lo esperado --}}
        <section class="grid gap-5 rounded-tarjeta border border-borde bg-tarjeta p-5 md:p-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,560px)] xl:items-center">
            <div class="min-w-0 space-y-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-secundario">
                    {{ $competicion->name }}{{ $partido->round ? ' · '.$partido->round : '' }} · {{ ucfirst($partido->kickoff_at->local()->translatedFormat('l j \d\e F, H:i')) }}
                </p>
                <h1 class="text-2xl md:text-4xl font-bold leading-tight text-texto">
                    {{ $local }} <span class="font-normal text-secundario">vs</span> {{ $visita }}
                </h1>
                @if ($final = $partido->textoFinal(true))
                    <p class="inline-block rounded-full bg-white px-4 py-1.5 text-sm font-bold text-fondo">{{ $final }}</p>
                @endif

                @if ($c && $c['unox2'])
                    <div class="max-w-2xl">
                        <p class="mb-1.5 text-xs text-secundario">Resultado a los 90 minutos</p>
                        <x-barra-1x2 alto="h-2.5" :local="$c['unox2']['local']" :empate="$c['unox2']['empate']" :visita="$c['unox2']['visita']" :nombres="$lados" />
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-2">
                    @if ($c)
                        <span class="{{ $chip }} bg-acento/[.14] text-acento">
                            {{ $c['favorito'] ? 'Favorito: '.$c['favorito']['equipo'].' ('.$pct($c['favorito']['probabilidad']).')' : 'Partido parejo' }}
                        </span>
                    @endif
                    @if ($p?->absences === 'con_bajas')
                        <span class="{{ $chip }} bg-fila text-texto">Con bajas marcadas</span>
                    @elseif ($p?->absences === 'revisadas')
                        <span class="{{ $chip }} bg-fila text-acento">Bajas revisadas</span>
                    @elseif ($p && $porJugar && in_array('lesionados', $p->missing ?? [], true))
                        <span class="{{ $chip }} bg-ambar/15 text-ambar">Sin datos de bajas</span>
                    @endif
                    @if ($partido->referee)
                        <span class="{{ $chip }} bg-fila text-secundario">Árbitro: {{ $partido->referee }}</span>
                    @endif
                    @if ($d['neutral'] ?? false)
                        <span class="{{ $chip }} bg-fila text-secundario">Campo neutral</span>
                    @endif
                </div>

                @if ($p && $porJugar)
                    <div class="grid grid-cols-3 gap-2 sm:gap-3 sm:max-w-xl">
                        <a href="{{ route('apuestas.anotar', $partido) }}" class="flex items-center justify-center text-center min-h-boton px-1 rounded-fila bg-acento text-fondo font-semibold text-sm hover:brightness-110">Anotar apuesta</a>
                        <a href="{{ route('apuestas.fold.elegir', $partido) }}" class="flex items-center justify-center text-center min-h-boton px-1 rounded-fila border border-acento/60 text-acento font-semibold text-sm hover:bg-acento/10">Agregar al fold</a>
                        <a href="{{ route('apuestas.crear', $partido) }}" class="flex items-center justify-center text-center min-h-boton px-1 rounded-fila border border-acento/60 text-acento font-semibold text-sm hover:bg-acento/10">Crear apuesta</a>
                    </div>
                @endif
            </div>

            {{-- En PC, "Lo que se espera" va en la cabecera; en el celular, arriba de "Confianza por mercado" --}}
            @if ($c)
                <div class="hidden xl:block rounded-tarjeta bg-fila p-4">
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-secundario">Lo que se espera</h2>
                    @include('partidos._lo_que_se_espera', ['local' => $local, 'visita' => $visita])
                </div>
            @endif
        </section>

        @if (! $p)
            <x-tarjeta :titulo="$porJugar && ! $sinPronostico ? 'Pronóstico en camino' : 'Sin pronóstico'">
                <p class="text-sm text-secundario">
                    @if ($sinPronostico)
                        {{ $sinPronostico }}. En las copas, el modelo mide a cada equipo con sus partidos de liga, y de
                        su liga no hay partidos guardados: no se puede calcular.
                    @elseif ($porJugar)
                        Se calcula cada mañana para los partidos de los próximos 7 días, con la versión vigente del
                        modelo ({{ config('modelo.version') }}).
                    @else
                        No se guardó un pronóstico antes de que empezara.
                    @endif
                </p>
            </x-tarjeta>

            @include('partidos._lo_destacado')

            <div class="grid gap-4 lg:grid-cols-3 lg:items-start">
                <div class="space-y-4 min-w-0">
                    @include('partidos._como_llegan')
                    {{-- Copas: cada equipo en su liga, en esta copa y la referencia; ligas: esta temporada --}}
                    @if ($enSuLiga)
                        @include('partidos._en_su_liga')
                        @include('partidos._en_esta_copa')
                        @include('partidos._referencia_ligas')
                    @else
                        @include('partidos._casa_y_fuera')
                    @endif
                </div>
                @include('partidos._tabla')
                @include('partidos._duelo_directo', ['plegado' => ! $derbi])
                @include('partidos._cuotas')
            </div>
        @else
            {{-- Tres columnas en pantallas grandes; en el celular se apila: resumen, opciones y después los números --}}
            {{-- En el celular (una columna): resumen, opciones y después bajas, cómo llegan y los números. En PC, tres columnas. --}}
            {{-- En copa (casi todo Baja, "Confianza por mercado" queda corta) las tarjetas de copa van en PC debajo, en el centro
                 y la derecha: la columna izquierda ocupa las dos filas y la segunda fila toma el resto (1fr) --}}
            <div @class(['grid gap-4 xl:grid-cols-[320px_minmax(0,1fr)_330px] xl:items-start', 'xl:grid-rows-[auto_1fr]' => $enSuLiga])>
                <div @class(['contents xl:block xl:space-y-4 xl:min-w-0', 'xl:row-span-2' => $enSuLiga])>
                    <div class="order-1 space-y-4 min-w-0">
                        <x-tarjeta titulo="En resumen">
                            <ul class="space-y-2 text-sm text-texto">
                                @foreach ($frases as $frase)
                                    <li>{{ $frase }}</li>
                                @endforeach
                            </ul>
                        </x-tarjeta>
                        {{-- En los derbis, el duelo directo a la vista --}}
                        @if ($derbi)
                            @include('partidos._duelo_directo', ['plegado' => false])
                        @endif
                    </div>

                    <div class="order-3 space-y-4 min-w-0">
                        @include('partidos._bajas')
                        @include('partidos._como_llegan')
                        @unless ($enSuLiga)
                            @include('partidos._casa_y_fuera')
                        @endunless
                    </div>
                </div>

                {{-- Copa: en el celular siguen a "Cómo llegan" (mismo orden); en PC, una fila de 3 columnas desde 1536 px. A 1280,
                     2 columnas: "En su liga" sola y las otras dos apiladas al lado (así no queda hueco) --}}
                @if ($enSuLiga)
                    <div class="order-3 grid gap-4 min-w-0 xl:order-none xl:col-start-2 xl:col-span-2 xl:row-start-2 xl:grid-cols-2 xl:items-start 2xl:grid-cols-3" data-copa-abajo>
                        @include('partidos._en_su_liga')
                        <div class="grid gap-4 min-w-0 2xl:contents">
                            @include('partidos._en_esta_copa')
                            @include('partidos._referencia_ligas')
                        </div>
                    </div>
                @endif

                <div class="order-2 flex flex-col gap-4 min-w-0 xl:order-none">
                    @if ($c)
                        <x-tarjeta titulo="Lo que se espera" class="xl:hidden">
                            @include('partidos._lo_que_se_espera', ['local' => $local, 'visita' => $visita])
                        </x-tarjeta>
                    @endif
                    @include('partidos._lo_destacado')
                    @php($porMercado = $confianza->porMercado())
                    @php($cuantasBaja = array_sum(array_map(fn ($g) => count($g['bajas']), [...$porMercado['bet365'], ...$porMercado['otros']])))
                    @php($cuantasOtros = array_sum(array_map(fn ($g) => count($g['opciones']), $porMercado['otros'])))
                    <x-tarjeta titulo="Confianza por mercado" x-data="{ pestana: 'bet365', bajas: false }">
                        <div role="tablist" class="mb-3 flex gap-5 overflow-x-auto border-b border-borde text-sm">
                            @foreach (['bet365' => 'Lo que hay en Bet365', 'otros' => "Otros datos ({$cuantasOtros})"] as $clave => $nombre)
                                <button type="button" role="tab" @click="pestana = '{{ $clave }}'" :aria-selected="pestana === '{{ $clave }}'"
                                        class="inline-flex items-center min-h-boton -mb-px border-b-2 font-semibold whitespace-nowrap"
                                        :class="pestana === '{{ $clave }}' ? 'border-acento text-texto' : 'border-transparent text-secundario hover:text-texto'">{{ $nombre }}</button>
                            @endforeach
                        </div>

                        <div x-show="pestana === 'bet365'" role="tabpanel">
                            @if ($porMercado['bet365'] === [])
                                <p class="text-sm text-secundario">Sin opciones con nivel.</p>
                            @endif
                            <div class="grid gap-3 2xl:grid-cols-2 2xl:items-start">
                                @foreach ($porMercado['bet365'] as $caja)
                                    @include('partidos._caja_de_mercado')
                                @endforeach
                            </div>
                        </div>

                        {{-- Lo de un solo equipo: Bet365 tiene una sola línea por equipo y la elige la casa --}}
                        <div x-show="pestana === 'otros'" style="display: none" role="tabpanel">
                            <p class="mb-3 text-xs text-secundario">Otros datos: Bet365 ofrece una sola línea por equipo (la elige la casa): revisa si coincide.</p>
                            @if ($porMercado['otros'] === [])
                                <p class="text-sm text-secundario">Sin opciones con nivel.</p>
                            @endif
                            <div class="grid gap-3 2xl:grid-cols-2 2xl:items-start">
                                @foreach ($porMercado['otros'] as $caja)
                                    @include('partidos._caja_de_mercado')
                                @endforeach
                            </div>
                        </div>

                        @if ($cuantasBaja)
                            <button type="button" @click="bajas = ! bajas" class="mt-4 w-full min-h-boton rounded-fila border border-borde text-sm font-semibold text-secundario hover:text-texto">
                                <span x-show="! bajas">Ver también las de nivel Baja ({{ $cuantasBaja }})</span>
                                <span x-show="bajas" style="display: none">Esconder las de nivel Baja</span>
                            </button>
                        @endif
                        <p class="mt-3 text-xs text-apagado">
                            El nivel sale de la probabilidad y los topes. "Sobre lo normal": la probabilidad menos lo que pasa en un partido
                            cualquiera de la liga. Casi segura: pasa en el {{ round(config('presentacion.casi_segura') * 100) }} % o más de los
                            partidos de la liga. "Bet365" en ámbar: cómo aparece esa línea allí (tiros de esquina y tarjetas del partido: la
                            principal es la misma .5; los alternativos usan líneas enteras).@if ($fold) "+": agregar a Mi fold.@endif
                        </p>
                    </x-tarjeta>
                </div>

                {{-- Números del partido y, al final de la columna, las cuotas (solo se muestran) --}}
                <div class="order-4 space-y-4 min-w-0 xl:order-none">
                    <x-tarjeta titulo="Goles · Más/Menos de">
                        <table class="w-full text-sm text-center tabular-nums">
                            <thead>
                                <tr><th class="text-left py-1 {{ $th }}">Línea</th><th class="{{ $th }}">Más</th><th class="{{ $th }}">Menos</th></tr>
                            </thead>
                            <tbody class="divide-y divide-borde">
                                @foreach (['1.5', '2.5', '3.5'] as $linea)
                                    <tr>
                                        <td class="text-left py-2 text-secundario">{{ $linea }}</td>
                                        <td class="font-semibold text-texto">{{ $pct($m['goles']["mas_{$linea}"] ?? null) }}</td>
                                        <td class="font-semibold text-texto">{{ $pct($m['goles']["menos_{$linea}"] ?? null) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </x-tarjeta>

                    <x-tarjeta titulo="Marcador más probable">
                        <div class="space-y-2">
                            @foreach (collect($m['marcador'] ?? [])->sortDesc()->take(3) as $marcador => $prob)
                                <div class="flex items-center justify-between rounded-fila bg-fila px-3 py-2 text-sm">
                                    <span class="font-titulo text-base font-bold text-texto">{{ $marcador }}</span>
                                    <span class="font-semibold tabular-nums text-texto">{{ $pct($prob) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </x-tarjeta>

                    @include('partidos._cuotas')
                </div>
            </div>

            {{-- El resto de los números, debajo --}}
            <h2 class="pt-2 text-sm font-semibold uppercase tracking-wide text-secundario">Más datos del partido</h2>
            @php($rango = \App\Services\Presentacion\RangoDeLineas::de($p))
            {{-- En copa, los conteos sin datos no llevan una tarjeta cada uno: una sola línea dice por qué y a dónde mirar --}}
            @php($sinDatos = fn (string $dato) => ! isset($m["{$dato}_total"], $rango[$dato]))
            @php($juntos = $enSuLiga ? array_filter($conteos, $sinDatos, ARRAY_FILTER_USE_KEY) : [])
            @if ($juntos)
                <p class="rounded-fila border border-borde bg-tarjeta px-4 py-3 text-sm text-secundario" data-conteos-sin-datos>
                    Córners, tarjetas y remates: sin datos de copa. Mira
                    <a href="#referencia-ligas" class="font-semibold text-acento underline">«Si jugaran como en sus ligas»</a>.
                </p>
            @endif
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3 md:items-start">
                @if (! empty($d['xg']))
                    <x-tarjeta titulo="Segunda lectura con xG">
                        <p class="text-sm text-secundario">Según la calidad de las ocasiones: {{ number_format($d['xg']['goles_local'], 2) }} – {{ number_format($d['xg']['goles_visita'], 2) }} goles esperados.</p>
                        <x-barra-1x2 class="mt-2" :local="$d['xg']['local']" :empate="$d['xg']['empate']" :visita="$d['xg']['visita']" :nombres="$lados" />
                        <p class="mt-2 text-sm text-secundario">Más de 2.5: <b class="text-texto">{{ $pct($d['xg']['mas_2.5']) }}</b> · Ambos anotan: <b class="text-texto">{{ $pct($d['xg']['ambos']) }}</b></p>
                        <p class="mt-2 text-xs text-apagado">Solo referencia: no cambia las probabilidades oficiales.</p>
                    </x-tarjeta>
                @endif

                @include('partidos._tabla')

                {{-- Fuera de los derbis, el duelo directo va plegado --}}
                @if (! $derbi)
                    @include('partidos._duelo_directo', ['plegado' => true])
                @endif

                {{-- Fuerza o tipo de cambio: solo si el pronóstico guardó esos datos (si faltan, la tarjeta no sale; nunca un error) --}}
                @if (! isset($d['local']['ataque'], $d['visita']['ataque']))
                @elseif ($p->model === 'liga')
                    <x-tarjeta titulo="Fuerza de cada equipo" class="min-w-0">
                        <table class="w-full text-sm text-center tabular-nums">
                            <thead>
                                <tr><th></th><th class="{{ $th }}">Ataque</th><th class="{{ $th }}">Goles que recibe</th></tr>
                            </thead>
                            <tbody class="divide-y divide-borde">
                                @foreach ($lados as $lado => $equipo)
                                    <tr><td class="text-left py-2 text-secundario">{{ $equipo }}</td><td class="font-semibold text-texto">×{{ number_format($d[$lado]['ataque'], 2) }}</td><td class="font-semibold text-texto">×{{ number_format($d[$lado]['recibe'], 2) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="mt-2 text-xs text-apagado">×1.00 es un equipo promedio de la liga. Jugar en casa multiplica los goles por {{ isset($d['localia']) ? number_format($d['localia'], 2) : '—' }}.</p>
                    </x-tarjeta>
                @else
                    <x-tarjeta titulo="Tipo de cambio entre ligas" class="min-w-0">
                        @foreach ($lados as $lado => $equipo)
                            <div class="py-2 border-b border-borde text-sm">
                                <p class="font-semibold text-texto">{{ $equipo }}</p>
                                <p class="text-secundario">{{ $ligas[$d[$lado]['liga']]->name ?? '' }} ({{ $ligas[$d[$lado]['liga']]->country ?? '' }}): liga ×{{ number_format($d[$lado]['factor_liga'], 2) }} · ataque ×{{ number_format($d[$lado]['ataque'], 2) }} · recibe ×{{ number_format($d[$lado]['recibe'], 2) }}</p>
                            </div>
                        @endforeach
                        <p class="mt-2 text-xs text-apagado">El factor de liga mide cuánto vale esa liga frente a las demás. Ataque y goles que recibe son dentro de su liga.</p>
                    </x-tarjeta>
                @endif

                {{-- Rango completo de líneas (RangoDeLineas): solo para ver, no se guarda ni tiene nivel si el modelo no la guarda --}}
                @php($notaRango = 'Las líneas sin nivel son solo para ver el rango: el modelo no las ha probado.')
                <x-tarjeta titulo="Goles · todas las líneas" class="min-w-0">
                    <p class="text-sm text-secundario">
                        Esperados: <b class="text-texto">{{ $local }} {{ number_format($rango['goles']['local']['esperado'], 1) }}</b> ·
                        <b class="text-texto">{{ $visita }} {{ number_format($rango['goles']['visita']['esperado'], 1) }}</b> ·
                        total {{ number_format($rango['goles']['total']['esperado'], 1) }}
                    </p>
                    <p class="mt-2 text-xs text-secundario">{{ $notaRango }}</p>
                    @include('partidos._rango_de_lineas', ['tabla' => $rango['goles']['total'], 'titulo' => 'Total del partido', 'mercado' => 'goles'])
                    @foreach ($lados as $lado => $equipo)
                        @include('partidos._rango_de_lineas', ['tabla' => $rango['goles'][$lado], 'titulo' => $equipo, 'mercado' => "goles_{$lado}"])
                    @endforeach
                </x-tarjeta>

                @foreach (array_diff_key($conteos, $juntos) as $dato => $titulo)
                    <x-tarjeta :titulo="$titulo" class="min-w-0">
                        @if ($sinDatos($dato))
                            <p class="text-sm text-secundario">Sin datos.</p>
                        @else
                            <p class="text-sm text-secundario">
                                Esperados: <b class="text-texto">{{ $local }} {{ number_format($d['conteos'][$dato]['local'], 1) }}</b> ·
                                <b class="text-texto">{{ $visita }} {{ number_format($d['conteos'][$dato]['visita'], 1) }}</b> ·
                                total {{ number_format($d['conteos'][$dato]['local'] + $d['conteos'][$dato]['visita'], 1) }}
                            </p>
                            <p class="mt-2 text-xs text-secundario">{{ $notaRango }}</p>
                            @include('partidos._rango_de_lineas', ['tabla' => $rango[$dato]['total'], 'titulo' => 'Total del partido', 'mercado' => "{$dato}_total"])
                            @if (in_array($dato, ['corners', 'tarjetas'], true))
                                <p class="mt-1 text-xs text-ambar">En Bet365: la línea principal es la misma .5; en los alternativos (líneas enteras, con "Exactamente" aparte), como dice en ámbar.</p>
                            @endif
                            @foreach ($lados as $lado => $equipo)
                                @include('partidos._rango_de_lineas', ['tabla' => $rango[$dato][$lado], 'titulo' => $equipo, 'mercado' => "{$dato}_{$lado}"])
                            @endforeach
                            @if ($dato === 'tarjetas')
                                @isset($m['tarjetas_ambos']['si'])
                                    <div class="mt-2"><x-fila-prob nombre="Ambos equipos recibirán tarjetas: Sí" :p="$m['tarjetas_ambos']['si']" /></div>
                                @endisset
                                @php($t = $d['conteos']['tarjetas'] ?? [])
                                <p class="mt-1 text-xs text-apagado">
                                    {{-- Desde la 2.6.1 el árbitro no entra en las tarjetas: solo se muestra su historial --}}
                                    @if (($t['partidos_arbitro'] ?? 0) === 0)
                                        {{ ! empty($t['arbitro']) ? "Árbitro: {$t['arbitro']} (sin historial)." : 'Árbitro sin designar.' }}
                                    @elseif ($t['arbitro_aplicado'] ?? true)
                                        Ajuste del árbitro ×{{ number_format($t['factor_arbitro'], 2) }} ({{ $t['partidos_arbitro'] }} partidos).
                                    @else
                                        Árbitro: {{ $t['arbitro'] }}, saca ×{{ number_format($t['factor_arbitro'], 2) }} lo normal ({{ $t['partidos_arbitro'] }} partidos). Solo información: no cambia estas probabilidades.
                                    @endif
                                </p>
                                @include('partidos._arbitro_temporada')
                            @elseif (isset($m["{$dato}_quien_mas"]))
                                <p class="mt-2 text-xs text-apagado">Mayor número: {{ $local }} {{ $pct($m["{$dato}_quien_mas"]['local'] ?? null) }} · empate {{ $pct($m["{$dato}_quien_mas"]['iguales'] ?? null) }} · {{ $visita }} {{ $pct($m["{$dato}_quien_mas"]['visita'] ?? null) }}</p>
                            @endif
                        @endif
                    </x-tarjeta>
                @endforeach

                <x-tarjeta titulo="Goleadores" class="min-w-0">
                    @foreach ($lados as $lado => $equipo)
                        <div @class(['mt-3' => ! $loop->first])>
                            <p class="text-sm font-semibold text-texto">{{ $equipo }}</p>
                            @forelse ($d['goleadores'][$lado] ?? [] as $j)
                                <x-fila-prob :nombre="$j['nombre'].' · '.$j['goles'].($j['goles'] === 1 ? ' gol' : ' goles').' en '.$j['partidos'].' partidos'" :p="$m['goleador_'.$lado][$j['nombre']] ?? 0" />
                            @empty
                                <p class="text-sm text-secundario">Sin datos.</p>
                            @endforelse
                        </div>
                    @endforeach
                    <p class="mt-2 text-xs text-apagado">Anotará en cualquier momento, si juega como hasta ahora en la temporada.</p>
                </x-tarjeta>

                @php($patrones = $confianza->patrones())
                @if ($patrones)
                    <x-tarjeta titulo="Patrones (información)" class="min-w-0">
                        @foreach ($patrones as $x)
                            @php($t = $x['tabla'])
                            @php($celda = fn (?array $f) => $f && $f['partidos'] ? "{$f['pasaron']}/{$f['partidos']}" : '—')
                            <div class="py-2 border-b border-borde last:border-0 space-y-2">
                                <x-opcion :fila="$x['opcion']" />
                                <table class="w-full text-xs text-center tabular-nums text-secundario">
                                    <thead><tr><th></th><th class="font-medium">Últ. 5</th><th class="font-medium">Últ. 10</th><th class="font-medium">Últ. 20</th></tr></thead>
                                    <tbody>
                                        @foreach ([[$local.' en casa', $t['local']['casa']], [$local.' (todos)', $t['local']['todos']], [$visita.' fuera', $t['visita']['fuera']], [$visita.' (todos)', $t['visita']['todos']]] as [$nombre, $ventanas])
                                            <tr>
                                                <td class="text-left py-1">{{ $nombre }}</td>
                                                @foreach ($ventanas as $f)
                                                    <td class="text-texto">{{ $celda($f) }}</td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                        <tr><td class="text-left py-1">Entre ellos (H2H)</td><td colspan="3" class="text-texto">{{ $celda($t['h2h']) }}</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        @endforeach
                        <p class="mt-2 text-xs text-apagado">Veces que pasó lo mismo, contado desde cada equipo. Solo información: no cambia el nivel.</p>
                    </x-tarjeta>
                @endif

                @php($rachas = $confianza->rachas())
                @if ($rachas)
                    <x-tarjeta titulo="Rachas (información)" class="min-w-0">
                        <ul class="space-y-2 text-sm text-texto">
                            @foreach ($rachas as $r)
                                <li>{{ $r['texto'] }} <span class="text-xs text-secundario whitespace-nowrap">(+{{ $r['sobre'] }} sobre {{ $r['contra'] }})</span></li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-apagado">Solo las de {{ config('presentacion.rachas.partidos_minimo') }} partidos o más que pasaron {{ (int) round(100 * config('presentacion.rachas.sobre_minimo')) }} puntos o más por encima de lo que da el modelo (o de lo normal en la liga). No cambian el nivel.</p>
                    </x-tarjeta>
                @endif

                <x-tarjeta titulo="Datos que faltan" class="min-w-0">
                    <ul class="text-sm text-secundario list-disc list-inside">
                        @foreach ($faltan as $dato)
                            <li>{{ $dato }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-xs text-apagado">
                        Modelo {{ $p->model_version }} ({{ $p->model === 'liga' ? 'liga' : 'cruzado' }}) · con datos hasta el {{ $p->data_until->local()->format('d/m/Y H:i') }}.
                    </p>
                </x-tarjeta>

                @if (auth()->user()->esAdmin() && $porJugar && $arbitros)
                    <x-tarjeta titulo="Árbitro (administrador)" class="min-w-0">
                        <form method="POST" action="{{ route('partidos.arbitro', $partido) }}" class="flex gap-2">
                            @csrf
                            @method('PATCH')
                            <select name="arbitro" class="flex-1 min-w-0 text-sm">
                                <option value="">Sin designar</option>
                                @foreach ($arbitros as $arbitro)
                                    <option value="{{ $arbitro }}" @selected($partido->referee === $arbitro)>{{ $arbitro }}</option>
                                @endforeach
                            </select>
                            <x-primary-button>Guardar</x-primary-button>
                        </form>
                    </x-tarjeta>
                @endif
            </div>
        @endif
    </div>
</x-app-layout>
