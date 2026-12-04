@php
    $pct = fn (?float $x) => $x === null ? '—' : \App\Services\Presentacion\Porcentaje::texto($x);
    $local = $nombres['local'];
    $visita = $nombres['visita'];
    $lados = ['local' => $local, 'visita' => $visita];
    $d = $p?->details ?? [];
    $conteos = ['corners' => 'Córners', 'tarjetas' => 'Tarjetas (amarillas y rojas)', 'remates' => 'Remates', 'remates_a_puerta' => 'Remates a puerta'];
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <a href="{{ route('dashboard') }}" class="text-sm text-gray-600">← Partidos</a>

        @if (session('aviso'))
            <p class="p-3 rounded-lg bg-green-100 text-green-800 text-sm">{{ session('aviso') }}</p>
        @endif
        <x-input-error :messages="$errors->all()" />

        <section class="bg-gray-900 text-white rounded-xl p-4 text-center">
            <p class="text-xs text-gray-300">{{ $competicion->name }}{{ $partido->round ? ' · '.$partido->round : '' }}</p>
            <p class="text-xs text-gray-300">{{ ucfirst($partido->kickoff_at->local()->translatedFormat('l j \d\e F, H:i')) }}</p>
            <div class="mt-3 grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                <h1 class="text-lg font-semibold leading-tight">{{ $local }}</h1>
                <span class="text-2xl font-bold tabular-nums">{{ $partido->home_goals !== null ? "{$partido->home_goals} - {$partido->away_goals}" : 'vs' }}</span>
                <h1 class="text-lg font-semibold leading-tight">{{ $visita }}</h1>
            </div>
            @if ($final = $partido->textoFinal(true))
                <p class="mt-3 inline-block rounded-full bg-white px-3 py-1 text-sm font-bold text-gray-900">{{ $final }}</p>
            @endif
            @if ($partido->referee)
                <p class="mt-2 text-xs text-gray-400">Árbitro: {{ $partido->referee }}</p>
            @endif
            @if ($d['neutral'] ?? false)
                <p class="mt-1 text-xs text-gray-400">Campo neutral</p>
            @endif
        </section>

        @if ($p && $porJugar)
            <div class="grid grid-cols-2 gap-2">
                <a href="{{ route('apuestas.anotar', $partido) }}" class="block text-center rounded-xl bg-emerald-700 text-white font-semibold py-3 shadow-sm">Anotar apuesta</a>
                <a href="{{ route('apuestas.fold.elegir', $partido) }}" class="block text-center rounded-xl bg-white text-emerald-800 ring-1 ring-emerald-700 font-semibold py-3 shadow-sm">Agregar al fold</a>
            </div>
        @endif

        @if (! $p)
            <x-tarjeta titulo="Sin pronóstico">
                <p class="text-sm text-gray-700">
                    @if ($porJugar)
                        Se calcula cada mañana para los partidos de los próximos 3 días. Si ya debería estar,
                        a alguno de los dos equipos le faltan partidos de liga y el modelo no puede calcularlo.
                    @else
                        No se guardó un pronóstico antes de que empezara.
                    @endif
                </p>
            </x-tarjeta>
        @else
            <x-tarjeta titulo="Resumen">
                <ul class="space-y-1.5 text-sm text-gray-800">
                    @foreach ($frases as $frase)
                        <li>{{ $frase }}</li>
                    @endforeach
                </ul>
            </x-tarjeta>

            @include('partidos._bajas')

            @php($porTipo = $confianza->porTipo())
            <x-tarjeta titulo="Confianza por mercado">
                @forelse ($porTipo as $grupo)
                    <details class="border-b border-gray-100 last:border-0">
                        <summary class="cursor-pointer list-none">
                            <x-opcion :fila="$grupo['opciones'][0]" :etiqueta="$grupo['nombre']" />
                        </summary>
                        @if (count($grupo['opciones']) > 1)
                            <div class="pl-3 pb-2 divide-y divide-gray-50">
                                @foreach (array_slice($grupo['opciones'], 1) as $fila)
                                    <x-opcion :fila="$fila" />
                                @endforeach
                            </div>
                        @endif
                    </details>
                @empty
                    <p class="text-sm text-gray-600">Ninguna opción llega al 55 %.</p>
                @endforelse
                <p class="mt-2 text-xs text-gray-500">
                    La mejor de cada tipo (toca para ver las demás de 55 % o más). El nivel sale de la probabilidad y los topes.
                    "Sobre lo normal": la probabilidad menos lo que pasa en un partido cualquiera de la liga.
                    Casi segura: pasa en el {{ round(config('presentacion.casi_segura') * 100) }} % o más de los partidos de la liga.
                </p>
            </x-tarjeta>

            <x-tarjeta titulo="Resultado (90 minutos)">
                <x-barra-1x2 :local="$m['1x2']['local']" :empate="$m['1x2']['empate']" :visita="$m['1x2']['visita']" />
                <div class="mt-3 grid grid-cols-3 gap-2 text-center text-xs text-gray-500">
                    @foreach (['1x' => '1X', '12' => '12', 'x2' => 'X2'] as $clave => $etiqueta)
                        <div class="rounded-lg bg-gray-50 py-2">
                            <div>{{ $etiqueta }}</div>
                            <div class="text-base font-semibold text-gray-900">{{ $pct($m['doble_oportunidad'][$clave]) }}</div>
                        </div>
                    @endforeach
                </div>
            </x-tarjeta>

            <x-tarjeta titulo="Goles">
                <div class="grid grid-cols-[1fr_auto_1fr] items-center text-center mb-3">
                    <div class="text-2xl font-bold text-gray-900">{{ number_format($p->expected_home, 2) }}</div>
                    <div class="text-xs text-gray-500 px-2">goles esperados</div>
                    <div class="text-2xl font-bold text-gray-900">{{ number_format($p->expected_away, 2) }}</div>
                </div>

                <table class="w-full text-sm text-center tabular-nums">
                    <thead class="text-xs text-gray-500">
                        <tr><th class="text-left font-medium py-1">Total</th><th class="font-medium">Más</th><th class="font-medium">Menos</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach (['1.5', '2.5', '3.5'] as $linea)
                            <tr>
                                <td class="text-left py-1.5 text-gray-700">{{ $linea }} goles</td>
                                <td class="font-semibold">{{ $pct($m['goles']["mas_{$linea}"]) }}</td>
                                <td class="font-semibold">{{ $pct($m['goles']["menos_{$linea}"]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="mt-3">
                    <x-fila-prob nombre="Ambos marcan" :p="$m['ambos_marcan']['si']" />
                    @foreach ($lados as $lado => $equipo)
                        <x-fila-prob :nombre="$equipo.' marca'" :p="$m['goles_'.$lado]['marca']" />
                        <x-fila-prob :nombre="$equipo.': 2 goles o más'" :p="$m['goles_'.$lado]['mas_1.5']" />
                    @endforeach
                </div>

                <p class="mt-3 text-xs text-gray-500">Marcadores más probables</p>
                <div class="mt-1 flex flex-wrap gap-2">
                    @foreach (collect($m['marcador'])->sortDesc() as $marcador => $prob)
                        <span class="rounded-lg bg-gray-50 px-2.5 py-1 text-sm"><b>{{ $marcador }}</b> <span class="text-gray-500">{{ $pct($prob) }}</span></span>
                    @endforeach
                </div>
            </x-tarjeta>

            @if (! empty($d['xg']))
                <x-tarjeta titulo="Segunda lectura con xG">
                    <p class="text-sm text-gray-700">Según la calidad de las ocasiones: {{ number_format($d['xg']['goles_local'], 2) }} – {{ number_format($d['xg']['goles_visita'], 2) }} goles esperados.</p>
                    <x-barra-1x2 class="mt-2" :local="$d['xg']['local']" :empate="$d['xg']['empate']" :visita="$d['xg']['visita']" />
                    <p class="mt-2 text-sm text-gray-700">Más de 2.5: <b>{{ $pct($d['xg']['mas_2.5']) }}</b> · Ambos marcan: <b>{{ $pct($d['xg']['ambos']) }}</b></p>
                    <p class="mt-2 text-xs text-gray-500">Solo referencia: no cambia las probabilidades oficiales de arriba.</p>
                </x-tarjeta>
            @endif
        @endif

        <x-tarjeta titulo="Últimos 5 partidos">
            @foreach ($lados as $lado => $equipo)
                <div @class(['mt-4' => ! $loop->first])>
                    <div class="flex justify-between items-center gap-2">
                        <p class="font-semibold text-gray-900 truncate">{{ $equipo }}</p>
                        @if ($descanso[$lado])
                            <p class="text-xs text-gray-500 whitespace-nowrap">{{ $descanso[$lado]['dias'] }} días de descanso</p>
                        @endif
                    </div>
                    @forelse ($forma[$lado] as $x)
                        <div class="flex items-center gap-2 py-1.5 border-b border-gray-100 text-sm">
                            <span @class(['w-6 h-6 shrink-0 rounded text-xs font-bold text-white flex items-center justify-center',
                                'bg-emerald-600' => $x['resultado'] === 'G', 'bg-gray-400' => $x['resultado'] === 'E', 'bg-red-600' => $x['resultado'] === 'P'])>{{ $x['resultado'] }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-gray-800">{{ $x['casa'] ? 'vs' : 'en' }} {{ $x['rival'] }}</div>
                                <div class="text-xs text-gray-500 truncate">{{ $x['fecha']->format('d/m') }} · {{ $x['casa'] ? 'casa' : 'fuera' }} · {{ $x['competicion'] }}</div>
                            </div>
                            <span class="font-semibold tabular-nums">{{ $x['marcador'] }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Sin partidos guardados.</p>
                    @endforelse
                </div>
            @endforeach
        </x-tarjeta>

        @if ($tabla)
            <x-tarjeta titulo="En la tabla, antes del partido">
                @foreach ($tabla as $lado => $fila)
                    <div class="py-1.5 border-b border-gray-100 last:border-0">
                        <div class="flex justify-between gap-2 text-sm">
                            <span class="text-gray-900 truncate"><b>{{ $fila['puesto'] }}.º</b> {{ $lados[$lado] }}</span>
                            <span class="whitespace-nowrap tabular-nums">{{ $fila['pts'] }} pts en {{ $fila['pj'] }} · {{ $fila['dg'] > 0 ? '+' : '' }}{{ $fila['dg'] }}</span>
                        </div>
                        @if ($fila['zona'] || $fila['decidido'])
                            <p class="text-xs text-gray-500">{{ $fila['zona'] ? 'Zona: '.$fila['zona'] : '' }}{{ $fila['decidido'] ? ' · '.implode(', ', $fila['decidido']) : '' }}</p>
                        @endif
                    </div>
                @endforeach
            </x-tarjeta>
        @endif

        @if ($p)
            @if ($p->model === 'liga')
                <x-tarjeta titulo="Fuerza de cada equipo">
                    <table class="w-full text-sm text-center tabular-nums">
                        <thead class="text-xs text-gray-500">
                            <tr><th></th><th class="font-medium">Ataque</th><th class="font-medium">Goles que recibe</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($lados as $lado => $equipo)
                                <tr><td class="text-left py-1.5 text-gray-700">{{ $equipo }}</td><td class="font-semibold">×{{ number_format($d[$lado]['ataque'], 2) }}</td><td class="font-semibold">×{{ number_format($d[$lado]['recibe'], 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="mt-2 text-xs text-gray-500">×1.00 es un equipo promedio de la liga. Jugar en casa multiplica los goles por {{ number_format($d['localia'], 2) }}.</p>
                </x-tarjeta>
            @else
                <x-tarjeta titulo="Tipo de cambio entre ligas">
                    @foreach ($lados as $lado => $equipo)
                        <div class="py-1.5 border-b border-gray-100 text-sm">
                            <p class="font-semibold text-gray-900">{{ $equipo }}</p>
                            <p class="text-gray-600">{{ $ligas[$d[$lado]['liga']]->name ?? '' }} ({{ $ligas[$d[$lado]['liga']]->country ?? '' }}): liga ×{{ number_format($d[$lado]['factor_liga'], 2) }} · ataque ×{{ number_format($d[$lado]['ataque'], 2) }} · recibe ×{{ number_format($d[$lado]['recibe'], 2) }}</p>
                        </div>
                    @endforeach
                    <p class="mt-2 text-xs text-gray-500">El factor de liga mide cuánto vale esa liga frente a las demás. Ataque y goles que recibe son dentro de su liga.</p>
                </x-tarjeta>
            @endif

            @foreach ($conteos as $dato => $titulo)
                <x-tarjeta :titulo="$titulo">
                    @if (! isset($m["{$dato}_total"]))
                        <p class="text-sm text-gray-500">Sin datos.</p>
                    @else
                        <p class="text-sm text-gray-700">
                            Esperados: <b>{{ $local }} {{ number_format($d['conteos'][$dato]['local'], 1) }}</b> ·
                            <b>{{ $visita }} {{ number_format($d['conteos'][$dato]['visita'], 1) }}</b> ·
                            total {{ number_format($d['conteos'][$dato]['local'] + $d['conteos'][$dato]['visita'], 1) }}
                        </p>
                        <table class="mt-2 w-full text-sm text-center tabular-nums">
                            <thead class="text-xs text-gray-500">
                                <tr><th class="text-left font-medium py-1">Total</th><th class="font-medium">Más</th><th class="font-medium">Menos</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach (config("modelo.lineas.{$dato}.total") as $linea)
                                    <tr><td class="text-left py-1 text-gray-700">{{ $linea }}</td><td class="font-semibold">{{ $pct($m["{$dato}_total"]["mas_{$linea}"] ?? null) }}</td><td class="font-semibold">{{ $pct($m["{$dato}_total"]["menos_{$linea}"] ?? null) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                        <table class="mt-3 w-full text-sm text-center tabular-nums">
                            <thead class="text-xs text-gray-500">
                                <tr><th class="text-left font-medium py-1">Más de</th><th class="font-medium">{{ $local }}</th><th class="font-medium">{{ $visita }}</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach (config("modelo.lineas.{$dato}.equipo") as $linea)
                                    <tr><td class="text-left py-1 text-gray-700">{{ $linea }}</td><td class="font-semibold">{{ $pct($m["{$dato}_local"]["mas_{$linea}"] ?? null) }}</td><td class="font-semibold">{{ $pct($m["{$dato}_visita"]["mas_{$linea}"] ?? null) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($dato === 'tarjetas')
                            <div class="mt-2"><x-fila-prob nombre="Tarjeta para cada equipo" :p="$m['tarjetas_ambos']['si']" /></div>
                            @php($t = $d['conteos']['tarjetas'] ?? [])
                            <p class="mt-1 text-xs text-gray-500">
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
                            <p class="mt-2 text-xs text-gray-500">Saca más: {{ $local }} {{ $pct($m["{$dato}_quien_mas"]['local']) }} · iguales {{ $pct($m["{$dato}_quien_mas"]['iguales']) }} · {{ $visita }} {{ $pct($m["{$dato}_quien_mas"]['visita']) }}</p>
                        @endif
                    @endif
                </x-tarjeta>
            @endforeach

            <x-tarjeta titulo="Goleadores">
                @foreach ($lados as $lado => $equipo)
                    <div @class(['mt-3' => ! $loop->first])>
                        <p class="text-sm font-semibold text-gray-900">{{ $equipo }}</p>
                        @forelse ($d['goleadores'][$lado] ?? [] as $j)
                            <x-fila-prob :nombre="$j['nombre'].' · '.$j['goles'].($j['goles'] === 1 ? ' gol' : ' goles').' en '.$j['partidos'].' partidos'" :p="$m['goleador_'.$lado][$j['nombre']] ?? 0" />
                        @empty
                            <p class="text-sm text-gray-500">Sin datos.</p>
                        @endforelse
                    </div>
                @endforeach
                <p class="mt-2 text-xs text-gray-500">Probabilidad de marcar si juega como hasta ahora en la temporada.</p>
            </x-tarjeta>

            @php($patrones = $confianza->patrones())
            @if ($patrones)
                <x-tarjeta titulo="Patrones (información)">
                    @foreach ($patrones as $x)
                        @php($t = $x['tabla'])
                        @php($celda = fn (?array $f) => $f && $f['partidos'] ? "{$f['pasaron']}/{$f['partidos']}" : '—')
                        <div class="py-2 border-b border-gray-100 last:border-0">
                            <x-opcion :fila="$x['opcion']" />
                            <table class="w-full text-xs text-center tabular-nums text-gray-700">
                                <thead class="text-gray-500"><tr><th></th><th class="font-medium">Últ. 5</th><th class="font-medium">Últ. 10</th><th class="font-medium">Últ. 20</th></tr></thead>
                                <tbody>
                                    @foreach ([[$local.' en casa', $t['local']['casa']], [$local.' (todos)', $t['local']['todos']], [$visita.' fuera', $t['visita']['fuera']], [$visita.' (todos)', $t['visita']['todos']]] as [$nombre, $ventanas])
                                        <tr>
                                            <td class="text-left py-0.5">{{ $nombre }}</td>
                                            @foreach ($ventanas as $f)
                                                <td>{{ $celda($f) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                    <tr><td class="text-left py-0.5">Entre ellos (H2H)</td><td colspan="3">{{ $celda($t['h2h']) }}</td></tr>
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                    <p class="mt-2 text-xs text-gray-500">Veces que pasó lo mismo, contado desde cada equipo. Solo información: no cambia el nivel.</p>
                </x-tarjeta>
            @endif

            @php($rachas = $confianza->rachas())
            @if ($rachas)
                <x-tarjeta titulo="Rachas (información)">
                    <ul class="space-y-1.5 text-sm text-gray-800">
                        @foreach ($rachas as $r)
                            <li>{{ $r['texto'] }} <span class="text-xs text-gray-500 whitespace-nowrap">(+{{ $r['sobre'] }} sobre {{ $r['contra'] }})</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-gray-500">Solo las de {{ config('presentacion.rachas.partidos_minimo') }} partidos o más que pasaron {{ (int) round(100 * config('presentacion.rachas.sobre_minimo')) }} puntos o más por encima de lo que da el modelo (o de lo normal en la liga). No cambian el nivel.</p>
                </x-tarjeta>
            @endif

            <x-tarjeta titulo="Datos que faltan">
                <ul class="text-sm text-gray-700 list-disc list-inside">
                    @foreach ($faltan as $dato)
                        <li>{{ $dato }}</li>
                    @endforeach
                </ul>
                <p class="mt-3 text-xs text-gray-500">
                    Modelo {{ $p->model_version }} ({{ $p->model === 'liga' ? 'liga' : 'cruzado' }}) · con datos hasta el {{ $p->data_until->local()->format('d/m/Y H:i') }}.
                </p>
            </x-tarjeta>
        @endif

        @if (auth()->user()->esAdmin() && $porJugar && $arbitros)
            <x-tarjeta titulo="Árbitro (administrador)">
                <form method="POST" action="{{ route('partidos.arbitro', $partido) }}" class="flex gap-2">
                    @csrf
                    @method('PATCH')
                    <select name="arbitro" class="flex-1 min-w-0 border-gray-300 rounded-md shadow-sm text-sm">
                        <option value="">Sin designar</option>
                        @foreach ($arbitros as $arbitro)
                            <option value="{{ $arbitro }}" @selected($partido->referee === $arbitro)>{{ $arbitro }}</option>
                        @endforeach
                    </select>
                    <x-primary-button>Guardar</x-primary-button>
                </form>
            </x-tarjeta>
        @endif

        {{-- Siempre al final: la cuota no participa en ningún cálculo del modelo --}}
        <x-tarjeta titulo="Cuota Bet365 (referencia)" class="border border-dashed border-gray-300">
            @forelse ($cuotas as $c)
                <div class="flex justify-between py-1 text-sm">
                    <span class="text-gray-700">{{ $c['nombre'] }}</span>
                    <span class="font-semibold tabular-nums">{{ number_format($c['cuota'], 2) }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-500">Sin cuota guardada para este partido.</p>
            @endforelse
        </x-tarjeta>
    </div>
</x-app-layout>
