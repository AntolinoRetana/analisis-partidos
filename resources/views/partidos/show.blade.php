@php
    $pct = fn (?float $x) => $x === null ? '—' : \App\Services\Presentacion\Porcentaje::texto($x);
    $local = $nombres['local'];
    $visita = $nombres['visita'];
    $lados = ['local' => $local, 'visita' => $visita];
    $d = $p?->details ?? [];
    // Nombres como en Bet365 (solo en pantalla)
    $conteos = ['corners' => 'Tiros de esquina', 'tarjetas' => 'Tarjetas (amarillas y rojas)', 'remates' => 'Remates', 'remates_a_puerta' => 'Remates al arco'];
    $th = 'text-xs font-medium text-secundario';
@endphp

<x-app-layout>
    <div class="max-w-6xl mx-auto px-4 py-4 space-y-4">
        <a href="{{ route('dashboard') }}" class="inline-flex items-center min-h-boton text-sm font-semibold text-secundario hover:text-texto">← Partidos</a>

        @if (session('aviso'))
            <p class="p-3 rounded-fila bg-acento/[.14] border border-acento/50 text-acento text-sm">{{ session('aviso') }}</p>
        @endif
        <x-input-error :messages="$errors->all()" />

        {{-- Cabecera: liga, jornada, fecha y equipos --}}
        <section class="rounded-tarjeta border border-borde bg-tarjeta p-5 text-center">
            <p class="text-xs font-semibold uppercase tracking-wide text-secundario">{{ $competicion->name }}{{ $partido->round ? ' · '.$partido->round : '' }}</p>
            <p class="mt-1 text-sm text-secundario">{{ ucfirst($partido->kickoff_at->local()->translatedFormat('l j \d\e F, H:i')) }}</p>
            <div class="mt-4 grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                <h1 class="text-xl sm:text-2xl font-bold leading-tight text-texto">{{ $local }}</h1>
                <span class="font-titulo text-3xl font-bold tabular-nums text-texto">{{ $partido->home_goals !== null ? "{$partido->home_goals} - {$partido->away_goals}" : 'vs' }}</span>
                <h1 class="text-xl sm:text-2xl font-bold leading-tight text-texto">{{ $visita }}</h1>
            </div>
            @if ($final = $partido->textoFinal(true))
                <p class="mt-4 inline-block rounded-full bg-white px-4 py-1.5 text-sm font-bold text-fondo">{{ $final }}</p>
            @endif
            @if ($partido->referee)
                <p class="mt-3 text-xs text-secundario">Árbitro: {{ $partido->referee }}</p>
            @endif
            @if ($d['neutral'] ?? false)
                <p class="mt-1 text-xs text-secundario">Campo neutral</p>
            @endif
        </section>

        @if ($p && $porJugar)
            <div class="grid grid-cols-2 gap-3 sm:max-w-md">
                <a href="{{ route('apuestas.anotar', $partido) }}" class="flex items-center justify-center min-h-boton rounded-fila bg-acento text-fondo font-semibold text-sm hover:brightness-110">Anotar apuesta</a>
                <a href="{{ route('apuestas.fold.elegir', $partido) }}" class="flex items-center justify-center min-h-boton rounded-fila border border-acento/60 text-acento font-semibold text-sm hover:bg-acento/10">Agregar al fold</a>
            </div>
        @endif

        @if (! $p)
            <x-tarjeta titulo="Sin pronóstico">
                <p class="text-sm text-secundario">
                    @if ($porJugar)
                        Se calcula cada mañana para los partidos de los próximos 3 días. Si ya debería estar,
                        a alguno de los dos equipos le faltan partidos de liga y el modelo no puede calcularlo.
                    @else
                        No se guardó un pronóstico antes de que empezara.
                    @endif
                </p>
            </x-tarjeta>

            <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
                @include('partidos._como_llegan')
                @include('partidos._tabla')
            </div>
        @else
            <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
                {{-- Izquierda: lo principal --}}
                <div class="space-y-4 min-w-0">
                    <x-tarjeta titulo="En resumen">
                        <ul class="space-y-2 text-sm text-texto">
                            @foreach ($frases as $frase)
                                <li>{{ $frase }}</li>
                            @endforeach
                        </ul>
                    </x-tarjeta>

                    @include('partidos._bajas')

                    @php($porMercado = $confianza->porMercado())
                    @php($cuantasBaja = array_sum(array_map(fn ($g) => count($g['bajas']), [...array_values($porMercado['bet365']), ...array_values($porMercado['otros'])])))
                    @php($otrosConNivel = array_filter($porMercado['otros'], fn ($g) => $g['opciones'] !== []) !== [])
                    <x-tarjeta titulo="Confianza por mercado" x-data="{ bajas: false }">
                        @if ($porMercado['bet365'] === [] && $porMercado['otros'] === [])
                            <p class="text-sm text-secundario">Sin opciones con nivel.</p>
                        @endif

                        @include('partidos._grupos_de_mercado', ['grupos' => $porMercado['bet365']])

                        {{-- Lo de un solo equipo: Bet365 tiene una sola línea por equipo y la elige la casa --}}
                        @if ($porMercado['otros'] !== [])
                            <div class="mt-5 border-t border-borde pt-4 space-y-3" @if (! $otrosConNivel) x-show="bajas" style="display: none" @endif>
                                <div>
                                    <h3 class="font-titulo text-sm font-semibold uppercase tracking-wide text-texto">Otros datos</h3>
                                    <p class="text-xs text-secundario">Bet365 ofrece una sola línea por equipo (la elige la casa): revisa si coincide.</p>
                                </div>
                                @include('partidos._grupos_de_mercado', ['grupos' => $porMercado['otros']])
                            </div>
                        @endif

                        @if ($cuantasBaja)
                            <button type="button" @click="bajas = ! bajas" class="mt-4 w-full min-h-boton rounded-fila border border-borde text-sm font-semibold text-secundario hover:text-texto">
                                <span x-show="! bajas">Ver también las de nivel Baja ({{ $cuantasBaja }})</span>
                                <span x-show="bajas" style="display: none">Esconder las de nivel Baja</span>
                            </button>
                        @endif
                        <p class="mt-3 text-xs text-apagado">
                            El nivel sale de la probabilidad y los topes. "Sobre lo normal": la probabilidad menos lo que pasa en un partido
                            cualquiera de la liga. Casi segura: pasa en el {{ round(config('presentacion.casi_segura') * 100) }} % o más de los
                            partidos de la liga. "En Bet365": cómo aparece esa línea allí (tiros de esquina y tarjetas del partido: la principal es la misma .5;
                            los alternativos usan líneas enteras).
                        </p>
                    </x-tarjeta>
                </div>

                {{-- Derecha: números del partido --}}
                <div class="space-y-4 min-w-0">
                    <x-tarjeta titulo="Resultado (90 minutos)">
                        <x-barra-1x2 :local="$m['1x2']['local']" :empate="$m['1x2']['empate']" :visita="$m['1x2']['visita']" :nombres="$lados" />
                        <div class="mt-3 grid grid-cols-3 gap-2 text-center text-xs text-secundario">
                            @foreach (['1x' => "{$local} o Empate", '12' => "{$local} o {$visita}", 'x2' => "Empate o {$visita}"] as $clave => $etiqueta)
                                <div class="min-w-0 rounded-fila bg-fila px-1.5 py-2">
                                    <div class="break-words leading-tight">{{ $etiqueta }}</div>
                                    <div class="font-titulo text-base font-bold text-texto">{{ $pct($m['doble_oportunidad'][$clave]) }}</div>
                                </div>
                            @endforeach
                        </div>
                    </x-tarjeta>

                    <x-tarjeta titulo="Goles">
                        <div class="grid grid-cols-[1fr_auto_1fr] items-center text-center mb-3">
                            <div class="font-titulo text-2xl font-bold text-texto">{{ number_format($p->expected_home, 2) }}</div>
                            <div class="text-xs text-secundario px-2">goles esperados</div>
                            <div class="font-titulo text-2xl font-bold text-texto">{{ number_format($p->expected_away, 2) }}</div>
                        </div>

                        <table class="w-full text-sm text-center tabular-nums">
                            <thead>
                                <tr><th class="text-left py-1 {{ $th }}">Goles · Más/Menos de</th><th class="{{ $th }}">Más</th><th class="{{ $th }}">Menos</th></tr>
                            </thead>
                            <tbody class="divide-y divide-borde">
                                @foreach (['1.5', '2.5', '3.5'] as $linea)
                                    <tr>
                                        <td class="text-left py-2 text-secundario">{{ $linea }}</td>
                                        <td class="font-semibold text-texto">{{ $pct($m['goles']["mas_{$linea}"]) }}</td>
                                        <td class="font-semibold text-texto">{{ $pct($m['goles']["menos_{$linea}"]) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        <div class="mt-3">
                            <x-fila-prob nombre="Ambos equipos anotarán: Sí" :p="$m['ambos_marcan']['si']" />
                            @foreach ($lados as $lado => $equipo)
                                <x-fila-prob :nombre="$equipo.' anotará'" :p="$m['goles_'.$lado]['marca']" />
                                <x-fila-prob :nombre="$equipo.': 2 goles o más'" :p="$m['goles_'.$lado]['mas_1.5']" />
                            @endforeach
                        </div>

                        <p class="mt-3 text-xs text-secundario">Marcador correcto: los más probables</p>
                        <div class="mt-1 flex flex-wrap gap-2">
                            @foreach (collect($m['marcador'])->sortDesc() as $marcador => $prob)
                                <span class="rounded-fila bg-fila px-2.5 py-1.5 text-sm text-texto"><b>{{ $marcador }}</b> <span class="text-secundario">{{ $pct($prob) }}</span></span>
                            @endforeach
                        </div>
                    </x-tarjeta>

                    @if (! empty($d['xg']))
                        <x-tarjeta titulo="Segunda lectura con xG">
                            <p class="text-sm text-secundario">Según la calidad de las ocasiones: {{ number_format($d['xg']['goles_local'], 2) }} – {{ number_format($d['xg']['goles_visita'], 2) }} goles esperados.</p>
                            <x-barra-1x2 class="mt-2" :local="$d['xg']['local']" :empate="$d['xg']['empate']" :visita="$d['xg']['visita']" :nombres="$lados" />
                            <p class="mt-2 text-sm text-secundario">Más de 2.5: <b class="text-texto">{{ $pct($d['xg']['mas_2.5']) }}</b> · Ambos anotan: <b class="text-texto">{{ $pct($d['xg']['ambos']) }}</b></p>
                            <p class="mt-2 text-xs text-apagado">Solo referencia: no cambia las probabilidades oficiales.</p>
                        </x-tarjeta>
                    @endif

                    @include('partidos._como_llegan')

                    @include('partidos._tabla')
                </div>
            </div>

            {{-- El resto, en dos columnas en la PC --}}
            <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
                @if ($p->model === 'liga')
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
                        <p class="mt-2 text-xs text-apagado">×1.00 es un equipo promedio de la liga. Jugar en casa multiplica los goles por {{ number_format($d['localia'], 2) }}.</p>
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

                @foreach ($conteos as $dato => $titulo)
                    <x-tarjeta :titulo="$titulo" class="min-w-0">
                        @if (! isset($m["{$dato}_total"]))
                            <p class="text-sm text-secundario">Sin datos.</p>
                        @else
                            <p class="text-sm text-secundario">
                                Esperados: <b class="text-texto">{{ $local }} {{ number_format($d['conteos'][$dato]['local'], 1) }}</b> ·
                                <b class="text-texto">{{ $visita }} {{ number_format($d['conteos'][$dato]['visita'], 1) }}</b> ·
                                total {{ number_format($d['conteos'][$dato]['local'] + $d['conteos'][$dato]['visita'], 1) }}
                            </p>
                            <table class="mt-2 w-full text-sm text-center tabular-nums">
                                <thead>
                                    <tr><th class="text-left py-1 {{ $th }}">Total del partido</th><th class="{{ $th }}">Más</th><th class="{{ $th }}">Menos</th></tr>
                                </thead>
                                <tbody class="divide-y divide-borde">
                                    @foreach (config("modelo.lineas.{$dato}.total") as $linea)
                                        @php($mas = \App\Services\Presentacion\LineaDeBet365::traducir("{$dato}_total", "mas_{$linea}"))
                                        @php($menos = \App\Services\Presentacion\LineaDeBet365::traducir("{$dato}_total", "menos_{$linea}"))
                                        <tr>
                                            <td class="text-left py-2 text-secundario">{{ $linea }}</td>
                                            <td class="py-2">
                                                <span class="font-semibold text-texto">{{ $pct($m["{$dato}_total"]["mas_{$linea}"] ?? null) }}</span>
                                                @if ($mas)
                                                    <span class="block text-[11px] text-secundario">({{ $mas['rango'] }})</span>
                                                    <span class="block text-[11px] font-semibold text-ambar">En alternativos: <span class="whitespace-nowrap">{{ $mas['alternativo'] }}</span></span>
                                                @endif
                                            </td>
                                            <td class="py-2">
                                                <span class="font-semibold text-texto">{{ $pct($m["{$dato}_total"]["menos_{$linea}"] ?? null) }}</span>
                                                @if ($menos)
                                                    <span class="block text-[11px] text-secundario">({{ $menos['rango'] }})</span>
                                                    <span class="block text-[11px] font-semibold text-ambar">En alternativos: <span class="whitespace-nowrap">{{ $menos['alternativo'] }}</span></span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <p class="mt-1 text-xs text-ambar">En Bet365: la línea principal es la misma .5; en los alternativos (líneas enteras, con "Exactamente" aparte), como dice en ámbar.</p>
                            <table class="mt-3 w-full text-sm text-center tabular-nums">
                                <thead>
                                    <tr><th class="text-left py-1 {{ $th }}">Más de</th><th class="{{ $th }}">{{ $local }}</th><th class="{{ $th }}">{{ $visita }}</th></tr>
                                </thead>
                                <tbody class="divide-y divide-borde">
                                    @foreach (config("modelo.lineas.{$dato}.equipo") as $linea)
                                        <tr><td class="text-left py-2 text-secundario">{{ $linea }}</td><td class="font-semibold text-texto">{{ $pct($m["{$dato}_local"]["mas_{$linea}"] ?? null) }}</td><td class="font-semibold text-texto">{{ $pct($m["{$dato}_visita"]["mas_{$linea}"] ?? null) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if ($dato === 'tarjetas')
                                <div class="mt-2"><x-fila-prob nombre="Ambos equipos recibirán tarjetas: Sí" :p="$m['tarjetas_ambos']['si']" /></div>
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
                            @else
                                <p class="mt-2 text-xs text-apagado">Mayor número: {{ $local }} {{ $pct($m["{$dato}_quien_mas"]['local']) }} · empate {{ $pct($m["{$dato}_quien_mas"]['iguales']) }} · {{ $visita }} {{ $pct($m["{$dato}_quien_mas"]['visita']) }}</p>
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

        {{-- Siempre al final: la cuota no participa en ningún cálculo del modelo --}}
        <section class="rounded-tarjeta border-2 border-dashed border-apagado/60 p-4">
            <h3 class="font-titulo text-sm font-semibold uppercase tracking-wide text-secundario">Cuota Bet365 (referencia)</h3>
            <p class="mt-1 mb-3 text-xs text-apagado">Solo referencia: el modelo nunca las usa.</p>
            @forelse ($cuotas as $c)
                <div class="flex justify-between py-1.5 text-sm">
                    <span class="text-secundario">{{ $c['nombre'] }}</span>
                    <span class="font-semibold tabular-nums text-texto">{{ number_format($c['cuota'], 2) }}</span>
                </div>
            @empty
                <p class="text-sm text-secundario">Sin cuota guardada para este partido.</p>
            @endforelse
        </section>
    </div>
</x-app-layout>
