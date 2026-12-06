@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\NombreDeOpcion;
    use App\Services\Presentacion\Porcentaje;
    use App\Services\Presentacion\TiposDeMercado;

    // Enlace con los filtros actuales y algún cambio
    $url = fn (array $cambios) => route('historial', array_filter(array_merge($filtros, $cambios), fn ($v) => $v !== null));
    $segmento = fn (bool $activo) => 'inline-flex items-center min-h-boton px-3 2xl:px-4 text-sm font-semibold whitespace-nowrap '
        .($activo ? 'bg-acento text-fondo' : 'text-secundario hover:text-texto');
    $opcionDeMenu = fn (bool $activa) => 'flex items-center min-h-boton px-4 text-sm whitespace-nowrap hover:bg-fila '
        .($activa ? 'font-semibold text-acento' : 'text-texto');
    $chip = fn (bool $activo) => 'inline-flex items-center min-h-boton px-4 rounded-full border text-sm font-semibold whitespace-nowrap '.($activo ? 'bg-acento/[.14] border-acento/50 text-acento' : 'bg-tarjeta border-borde text-secundario hover:text-texto');
    $cuadricula = 'grid gap-3 grid-cols-[repeat(auto-fill,minmax(min(290px,100%),1fr))]';
    $nombresDeNivel = collect(Nivel::cases())->mapWithKeys(fn ($n) => [$n->value => $n->nombre()])->all();
    $estadoNombre = ['acierto' => 'aciertos', 'fallo' => 'fallos', 'pendiente' => 'pendientes', 'sin_datos' => 'sin datos', 'anulada' => 'anuladas', 'fuera_de_tiempo' => 'fuera de tiempo'];
    $hora = fn ($momento) => \Illuminate\Support\Carbon::parse($momento, 'UTC')->local()->format('d/m H:i');
    $veredicto = [
        'gana' => ['Le gana a lo normal', 'text-acento'],
        'no_se_sabe' => ['Aún no se distingue de lo normal', 'text-ambar'],
        'no_gana' => ['El modelo NO le gana a lo normal', 'text-ambar font-semibold'],
    ];
    $nombrePeriodo = ['7' => '7 días', '30' => '30 días', 'temporada' => 'Temporada'];
    $nombreNivel = fn (Nivel $n) => $n === Nivel::Baja ? 'Todos' : $n->nombre().' o más';
    $ligaElegida = $ligas[$competicion] ?? 'Todas';
    $porcentaje = fn (float $x) => number_format(100 * $x, 1).' %';
    $marca = [
        'acierto' => ['✓', 'text-acento font-bold', 'acertó'],
        'fallo' => ['✗', 'text-ambar font-bold', 'falló'],
        'pendiente' => ['⏳', '', 'esperando'],
        'anulada' => ['anulada', 'text-xs text-secundario', 'anulada'],
        'sin_datos' => ['sin datos', 'text-xs text-secundario', 'sin datos'],
    ];
    $porTarjeta = (int) config('presentacion.historial.opciones_por_tarjeta');
@endphp

<x-app-layout>
    <div class="max-w-pagina mx-auto px-4 md:px-8 py-5 space-y-4">
        <h1 class="font-titulo text-2xl font-bold text-texto">Historial de aciertos</h1>
        @if ($version)
            <p class="text-sm text-ambar">Solo la versión {{ $version }} del modelo. <a href="{{ $url(['version' => null]) }}" class="underline">Ver el total</a></p>
        @endif

        {{-- 1. ¿Le está atinando el modelo? --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <section class="rounded-tarjeta border border-borde bg-tarjeta p-4">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-secundario">Opciones marcadas</h2>
                <p class="mt-2 font-titulo text-4xl font-bold tabular-nums text-texto">{{ number_format($marcadas) }}</p>
                <p class="mt-1 text-xs text-secundario">con ✓ o ✗ · {{ $nombreNivel($nivel) }} · {{ $nombrePeriodo[$periodo] }}</p>
            </section>

            @foreach (['Alta' => $alta, 'Media-alta' => $mediaAlta] as $titulo => $a)
                <section class="rounded-tarjeta border border-borde bg-tarjeta p-4">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-secundario">Acierto en {{ $titulo }}</h2>
                    @if ($a)
                        <p class="mt-2 font-titulo text-4xl font-bold tabular-nums text-texto">{{ $porcentaje($a['real']) }}</p>
                        <p class="mt-1 text-sm text-secundario">el modelo esperaba {{ $porcentaje($a['esperado']) }}</p>
                        <p class="mt-1 text-xs text-secundario">{{ number_format($a['opciones']) }} opciones{{ $a['estado'] === 'pocos' ? ' · pocos datos' : '' }}</p>
                    @else
                        <p class="mt-2 font-titulo text-4xl font-bold text-secundario">—</p>
                        <p class="mt-1 text-sm text-secundario">sin opciones marcadas todavía</p>
                    @endif
                </section>
            @endforeach

            <section class="rounded-tarjeta border border-borde bg-tarjeta p-4">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-secundario">Avance hacia dinero real</h2>
                <div class="mt-2 space-y-2">
                    @foreach ($avance as $t)
                        <div>
                            <div class="flex items-baseline justify-between gap-2 text-sm">
                                <span class="text-texto">{{ $t['nombre'] }}</span>
                                <span class="tabular-nums text-secundario whitespace-nowrap">{{ number_format($t['apuestas']) }} de {{ $t['minimo'] }}</span>
                            </div>
                            <div class="mt-1 h-2 rounded-full bg-fila overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $t['minimo'] }}" aria-valuenow="{{ $t['apuestas'] }}" aria-label="{{ $t['nombre'] }}">
                                <div class="h-full bg-acento" style="width: {{ min(100, round(100 * $t['apuestas'] / max(1, $t['minimo']), 1)) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-secundario">
                    Alta + Media-alta. Pide {{ config('examenes.reglas.dinero_real.apuestas_minimas') }} apuestas del fantasma por tipo,
                    ganarle a lo normal, ±{{ round(100 * config('examenes.reglas.dinero_real.puntos')) }} puntos y ganancia de 0 o más.
                    Se decide en junio de 2027.
                </p>
                <a href="{{ route('apuestas.estadisticas') }}" class="mt-1 inline-flex items-center min-h-boton text-sm font-semibold text-acento">Ver las condiciones</a>
            </section>
        </div>
        <p class="text-sm text-secundario">Si el % real se parece al que esperaba el modelo, el modelo está bien medido.</p>

        {{-- 2. Filtros en una sola fila (en el celular se acomodan en varias) --}}
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex rounded-fila border border-borde bg-tarjeta overflow-hidden">
                @foreach ($nombrePeriodo as $clave => $texto)
                    <a href="{{ $url(['periodo' => $clave === 'temporada' ? null : $clave]) }}" class="{{ $segmento($periodo === (string) $clave) }}">{{ $texto }}</a>
                @endforeach
            </div>

            @foreach ([
                ['Liga', $ligaElegida, array_merge(
                    [['Todas', $url(['competicion' => null]), ! $competicion]],
                    collect($ligas)->map(fn ($n, $id) => [$n, $url(['competicion' => $id]), $competicion === $id])->values()->all())],
                ['Mercado', $tipo ? TiposDeMercado::EN_PANTALLA[$tipo] : 'Todos', array_merge(
                    [['Todos', $url(['tipo' => null]), $tipo === null]],
                    collect(TiposDeMercado::EN_PANTALLA)->map(fn ($n, $clave) => [$n, $url(['tipo' => $clave]), $tipo === $clave])->values()->all())],
                ['Nivel', $nombreNivel($nivel), array_map(fn (Nivel $n) => [$nombreNivel($n),
                    $url(['nivel' => $n === Nivel::Media ? null : ($n === Nivel::Baja ? 'todos' : $n->value)]), $nivel === $n], array_reverse(Nivel::cases()))],
            ] as [$titulo, $elegido, $opcionesMenu])
                <div class="relative" x-data="{ abierto: false }" @click.outside="abierto = false" @keydown.escape="abierto = false">
                    <button type="button" @click="abierto = ! abierto" :aria-expanded="abierto" aria-haspopup="true"
                            class="inline-flex items-center gap-1.5 min-h-boton px-3 2xl:px-4 rounded-fila border border-borde bg-tarjeta text-sm whitespace-nowrap hover:border-acento/50">
                        <span class="text-secundario">{{ $titulo }}:</span> <span class="font-semibold text-texto">{{ $elegido }}</span> <span aria-hidden="true" class="text-secundario">▾</span>
                    </button>
                    <div x-show="abierto" x-transition style="display: none"
                         class="absolute left-0 top-full z-30 mt-1 min-w-[12rem] max-h-80 overflow-y-auto rounded-tarjeta border border-borde bg-tarjeta py-1 shadow-xl">
                        @foreach ($opcionesMenu as [$texto, $enlace, $activa])
                            <a href="{{ $enlace }}" class="{{ $opcionDeMenu($activa) }}" @if ($activa) aria-current="true" @endif>{{ $texto }}</a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        {{-- 3 y 4. ¿En qué le atina más y en qué menos? --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2 xl:items-start">
            <x-tarjeta titulo="Por nivel" class="min-w-0 max-sm:px-3">
                @include('historial._aciertos', ['grupos' => $nivelesArriba, 'columna' => 'Nivel', 'nivel' => true])
            </x-tarjeta>
            <x-tarjeta titulo="Por mercado" class="min-w-0 max-sm:px-3">
                @include('historial._aciertos', ['grupos' => $mercadosArriba, 'columna' => 'Mercado', 'nivel' => false])
            </x-tarjeta>
        </div>
        <p class="text-xs text-secundario">
            <b>Diferencia</b> = % real − % esperado, en puntos. <span class="text-acento">Turquesa</span>: igual o arriba.
            <span class="text-ambar">Ámbar</span>: hasta {{ round(100 * config('presentacion.historial.abajo')) }} puntos abajo.
            <span class="text-peligro">Rojo</span>: más abajo. Con menos de {{ config('presentacion.historial.pocas_opciones') }}
            opciones, "pocos datos". El margen de error está en "Más detalles".
        </p>

        {{-- 5. ¿Qué pasó en los últimos partidos? --}}
        <section class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-titulo text-lg font-semibold text-texto">Últimos partidos</h2>
                {{-- El mismo interruptor de la lista: solo cambia estas tarjetas, no los números de arriba --}}
                <a href="{{ $url(['casi' => $ocultar ? '0' : null]) }}" role="checkbox" aria-checked="{{ $ocultar ? 'true' : 'false' }}"
                   class="inline-flex items-center gap-2 min-h-boton px-2 text-sm text-texto whitespace-nowrap">
                    <span @class(['inline-flex items-center justify-center w-5 h-5 rounded border text-xs font-bold',
                        'bg-acento border-acento text-fondo' => $ocultar, 'border-secundario bg-fila' => ! $ocultar])>{{ $ocultar ? '✓' : '' }}</span>
                    Ocultar casi seguras
                </a>
            </div>
            {{-- Una sola rejilla, como la lista (sin huecos entre días): el día va en cada tarjeta, del más nuevo al más viejo --}}
            @if ($ultimosPartidos === [])
                <x-tarjeta><p class="text-sm text-secundario">Todavía no hay partidos jugados con pronóstico en este periodo.</p></x-tarjeta>
            @else
                <div class="{{ $cuadricula }}">
                    @foreach ($ultimosPartidos as $partidos)
                        @foreach ($partidos as ['partido' => $f, 'opciones' => $opciones, 'espera' => $espera, 'numeros' => $numeros, 'faltan_numeros' => $faltanNumeros])
                            {{-- Toda la tarjeta lleva al reporte (enlace estirado); "Ver N más" se abre sin salir --}}
                            <article class="relative min-w-0 flex flex-col gap-2 rounded-tarjeta border border-borde bg-tarjeta p-4 hover:border-acento/50">
                                <div class="flex items-center justify-between gap-2 text-xs text-secundario">
                                    <span class="truncate">{{ ucfirst($f->kickoff_at->local()->translatedFormat('D j/n H:i')) }} · {{ $f->season->competition->name }}</span>
                                    @if ($final = $f->textoFinal())
                                        <span class="rounded-full bg-white px-2.5 py-1 text-xs font-bold text-fondo tabular-nums whitespace-nowrap">{{ $final }}</span>
                                    @else
                                        <span class="whitespace-nowrap">Sin resultado todavía</span>
                                    @endif
                                </div>
                                <h4 class="font-titulo text-base font-semibold leading-tight text-texto">
                                    <a href="{{ route('partidos.show', $f) }}" class="after:absolute after:inset-0 after:rounded-tarjeta">{{ $f->homeTeam->name }} – {{ $f->awayTeam->name }}</a>
                                </h4>

                                {{-- Lo real y, entre paréntesis, lo esperado: turquesa si pasó de lo esperado, gris si no (no es un error) --}}
                                @if ($numeros !== [])
                                    <p class="flex flex-wrap gap-x-1.5 gap-y-0.5 text-xs text-secundario">
                                        @foreach ($numeros as $n)
                                            <span class="whitespace-nowrap">{{ $n['nombre'] }}
                                                <b @class(['tabular-nums', 'text-acento' => $n['esperado'] !== null && $n['real'] > $n['esperado'],
                                                    'text-texto' => $n['esperado'] === null])>{{ $n['real'] }}</b>@if ($n['esperado'] !== null) <span class="tabular-nums">({{ number_format($n['esperado'], 1) }})</span>@endif{{ $loop->last ? '' : ' ·' }}</span>
                                        @endforeach
                                    </p>
                                @elseif ($faltanNumeros)
                                    <p class="text-xs text-secundario">⏳ córners, tarjetas y remates llegan 1 o 2 días después</p>
                                @endif

                                @if ($opciones === [])
                                    <p class="text-sm text-secundario">Ninguna opción de {{ mb_strtolower($nombreNivel($nivel)) }} con estos filtros.</p>
                                @else
                                    @foreach ([array_slice($opciones, 0, $porTarjeta), array_slice($opciones, $porTarjeta)] as $i => $grupo)
                                        @continue($grupo === [])
                                        @if ($i === 1)
                                            <details class="relative z-10">
                                                <summary class="inline-flex items-center min-h-boton cursor-pointer text-sm font-semibold text-acento">Ver {{ count($grupo) }} más</summary>
                                        @endif
                                        <ul class="space-y-1.5">
                                            @foreach ($grupo as $o)
                                                {{-- Como en la lista: nivel arriba, la opción debajo; a la derecha el % y ✓ / ✗ / ⏳ --}}
                                                <li class="flex items-start gap-2 rounded-fila bg-fila px-3 py-2">
                                                    <div class="min-w-0 flex-1 leading-snug">
                                                        <x-nivel :nivel="$o['nivel']" />
                                                        <p class="mt-1 text-sm text-texto break-words">{{ $o['texto'] }}</p>
                                                    </div>
                                                    @php([$simbolo, $clase, $leer] = $marca[$o['estado']] ?? [$o['estado'], 'text-xs text-secundario', $o['estado']])
                                                    <div class="shrink-0 text-right leading-tight">
                                                        <span class="block text-sm font-semibold tabular-nums text-texto">{{ Porcentaje::texto($o['p']) }}</span>
                                                        <span class="block mt-1 {{ $clase }}" title="{{ $leer }}">{{ $simbolo }}<span class="sr-only"> {{ $leer }}</span></span>
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                        @if ($i === 1)
                                            </details>
                                        @endif
                                    @endforeach
                                @endif

                                @foreach ($espera as $nota)
                                    <p class="text-xs text-secundario">⏳ {{ $nota }}</p>
                                @endforeach
                            </article>
                        @endforeach
                    @endforeach
                </div>
            @endif
            <p class="text-xs text-apagado">
                Orden, como en la lista: nivel de confianza y después cuánto pasa "sobre lo normal". Casi seguras: pasan en el
                {{ round(config('presentacion.casi_segura') * 100) }} % o más de los partidos de la liga. El interruptor solo
                cambia estas tarjetas: los números de arriba cuentan todas las opciones.
            </p>
        </section>

        {{-- 6. Todo lo demás, plegado --}}
        <details class="rounded-tarjeta border border-borde bg-tarjeta">
            <summary class="flex items-center min-h-boton px-4 cursor-pointer font-titulo text-sm font-semibold uppercase tracking-wide text-texto">Más detalles</summary>
            <div class="space-y-4 p-4 pt-0">
                <p class="text-xs text-secundario">
                    Las cuentas de siempre, con margen de error, para el periodo, la liga y el mercado elegidos (todos los niveles).
                </p>
                <div class="flex gap-2 overflow-x-auto pb-1 text-sm">
                    <a href="{{ $url(['version' => null]) }}" class="{{ $chip($version === null) }}">Total</a>
                    @foreach ($versiones as $v)
                        <a href="{{ $url(['version' => $v]) }}" class="{{ $chip($version === $v) }}">Versión {{ $v }}</a>
                    @endforeach
                </div>

                <p class="text-sm text-secundario">
                    @forelse ($estados as $estado => $n)
                        <span class="whitespace-nowrap">{{ $n }} {{ $estadoNombre[$estado] ?? $estado }}</span>@if (! $loop->last) · @endif
                    @empty
                        Todavía no hay partidos jugados con pronóstico guardado.
                    @endforelse
                </p>

                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 2xl:grid-cols-3 lg:items-start">
                    <x-tarjeta titulo="Por nivel de confianza">
                        @include('historial._tabla', ['grupos' => $porNivel, 'columna' => 'Nivel', 'nombres' => $nombresDeNivel])
                        <p class="mt-2 text-xs text-secundario">
                            {{ $version ? "Solo la versión {$version}." : 'Total: un pronóstico por partido (el último guardado antes del inicio, de la versión más alta).' }}
                            Se corrige el pronóstico que quedó fijo al empezar el partido, con el marcador de los 90 minutos.
                            <b>Dijo</b>: promedio de lo que dio el modelo. <b>Pasó</b>: cuántas se cumplieron. <b>Diferencia</b>: pasó − dijo,
                            en puntos; ± es el margen de error (las opciones de un mismo partido cuentan juntas). En ámbar: falla más de lo que dijo.
                        </p>
                    </x-tarjeta>

                    <x-tarjeta titulo="Sobre lo normal">
                        @include('historial._tabla', ['grupos' => $sobre, 'columna' => 'Sobre lo normal', 'nombres' => []])
                        <p class="mt-2 text-xs text-secundario">
                            Opciones con nivel Media o más, según cuánto se alejaba el modelo de lo normal en la liga. Si las de
                            mucho "sobre lo normal" fallan más de lo que dijo el modelo, se quita del orden de la lista.
                        </p>
                    </x-tarjeta>

                    <x-tarjeta titulo="Modelo contra lo normal (Brier)">
                        @if ($brier === [])
                            <p class="text-sm text-secundario">Sin datos todavía.</p>
                        @else
                            <ul class="divide-y divide-borde text-sm">
                                @foreach ($brier as $nombre => $b)
                                    <li class="py-1.5">
                                        <div class="flex justify-between gap-2">
                                            <span @class(['font-semibold' => $nombre === 'Total'])>{{ $nombre }}</span>
                                            <span class="tabular-nums text-secundario whitespace-nowrap">
                                                {{ number_format($b['modelo'], 4) }} contra {{ number_format($b['normal'], 4) }}
                                            </span>
                                        </div>
                                        <div class="text-xs {{ $b['pocos'] ? 'text-secundario' : $veredicto[$b['veredicto']][1] }}">
                                            {{ $veredicto[$b['veredicto']][0] }}
                                            ({{ $b['opciones'] }} opciones, {{ $b['partidos'] }} partidos{{ $b['pocos'] ? ', pocos datos' : '' }})
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="mt-2 text-xs text-secundario">
                                Brier: error de las probabilidades (más bajo es mejor). "Lo normal" es dar a cada opción lo que pasa
                                normalmente en la liga. Todas las opciones que tienen lo normal, con nivel o sin él. Sin cuotas.
                            </p>
                        @endif
                    </x-tarjeta>

                    <x-tarjeta titulo="Ajuste por bajas: con ajuste contra sin ajuste">
                        @if ($ajusteBajas === null)
                            <p class="text-sm text-secundario">Todavía no hay partidos jugados con bajas marcadas.</p>
                        @else
                            @php($textoBajas = ['gana' => ['El ajuste ayuda', 'text-acento'], 'no_se_sabe' => ['Aún no se distingue', 'text-ambar'], 'no_gana' => ['El ajuste NO ayuda', 'text-ambar font-semibold']])
                            <div class="flex justify-between gap-2 text-sm">
                                <span>Brier con ajuste contra sin ajuste</span>
                                <span class="tabular-nums text-secundario whitespace-nowrap">{{ number_format($ajusteBajas['modelo'], 4) }} contra {{ number_format($ajusteBajas['normal'], 4) }}</span>
                            </div>
                            <div class="text-xs {{ $ajusteBajas['pocos'] ? 'text-secundario' : $textoBajas[$ajusteBajas['veredicto']][1] }}">
                                {{ $textoBajas[$ajusteBajas['veredicto']][0] }}
                                ({{ $ajusteBajas['opciones'] }} opciones, {{ $ajusteBajas['partidos'] }} partidos{{ $ajusteBajas['pocos'] ? ', pocos datos' : '' }})
                            </div>
                        @endif
                        <p class="mt-2 text-xs text-secundario">Solo los partidos con baja marcada y las opciones que cambian con ella (goles, marcador y goleador).</p>
                    </x-tarjeta>

                    <x-tarjeta titulo="Revisión de bajas">
                        @include('historial._tabla', ['grupos' => $porRevision, 'columna' => 'Bajas', 'nombres' => ['sin_revisar' => 'Sin revisar', 'revisadas' => 'Revisadas, sin novedades', 'con_bajas' => 'Con bajas marcadas']])
                        <p class="mt-2 text-xs text-secundario">Opciones con nivel Media o más, según si se revisaron las bajas antes del partido.</p>
                    </x-tarjeta>

                    <x-tarjeta titulo="Por tipo de mercado">
                        @include('historial._tabla', ['grupos' => $porTipo, 'columna' => 'Mercado', 'nombres' => []])
                        <p class="mt-2 text-xs text-secundario">Desde aquí, solo opciones con nivel Media o más.</p>
                    </x-tarjeta>

                    <x-tarjeta titulo="Por liga">
                        @include('historial._tabla', ['grupos' => $porLiga, 'columna' => 'Liga', 'nombres' => []])
                    </x-tarjeta>

                    <x-tarjeta titulo="Derbis y los demás">
                        @include('historial._tabla', ['grupos' => $porDerbi, 'columna' => 'Partidos', 'nombres' => []])
                        <p class="mt-2 text-xs text-secundario">Derbis y clásicos de la lista (config/presentacion.php). Solo para medir: el modelo no los trata distinto.</p>
                    </x-tarjeta>

                    <x-tarjeta titulo="Posibles rotaciones y los demás">
                        @include('historial._tabla', ['grupos' => $porRotaciones, 'columna' => 'Partidos', 'nombres' => []])
                        <p class="mt-2 text-xs text-secundario">Partidos con "posibles rotaciones" por calendario (a 4 días o menos de otra competición; solo ligas y Champions). Solo para medir: el modelo no los trata distinto.</p>
                    </x-tarjeta>

                    <x-tarjeta titulo="Por versión del modelo">
                        @include('historial._tabla', ['grupos' => $porVersion, 'columna' => 'Versión', 'nombres' => []])
                        <p class="mt-2 text-xs text-secundario">Cada versión con todos sus partidos.</p>
                    </x-tarjeta>
                    @if ($ultimas)
                        <x-tarjeta titulo="Últimas corregidas">
                            <ul class="divide-y divide-borde text-sm">
                                @foreach ($ultimas as $f)
                                    <li class="py-1.5 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="truncate">{{ NombreDeOpcion::texto($f['mercado'], $f['opcion'], $f['local'], $f['visita']) }}</div>
                                            <div class="text-xs text-secundario truncate">{{ $f['local'] }} – {{ $f['visita'] }} · {{ \Illuminate\Support\Carbon::parse($f['inicio'], 'UTC')->local()->format('d/m') }}</div>
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <span class="tabular-nums text-secundario">{{ round(100 * $f['p']) }} %</span>
                                            <x-nivel :nivel="Nivel::from($f['nivel'])" />
                                            <span @class(['font-semibold w-5 text-center', 'text-acento' => $f['paso'], 'text-ambar' => ! $f['paso']])>{{ $f['paso'] ? '✓' : '✗' }}</span>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </x-tarjeta>
                    @endif
                </div>
            </div>
        </details>

        <x-tarjeta titulo="Fuera de tiempo">
            <p class="text-xs text-secundario">
                Pronósticos guardados desde el inicio del partido (por ejemplo, si el inicio se adelantó). No cuentan en
                ningún número de esta página.
            </p>
            @if ($fuera)
                <ul class="mt-2 divide-y divide-borde text-sm">
                    @foreach ($fuera as $f)
                        <li class="py-1.5">
                            <div class="truncate">{{ $f['local'] }} – {{ $f['visita'] }}</div>
                            <div class="text-xs text-secundario">
                                Versión {{ $f['version'] }} · guardado {{ $hora($f['guardado']) }} · inicio {{ $hora($f['inicio']) }} · {{ $f['opciones'] }} opciones
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-2 text-sm text-secundario">Ninguno.</p>
            @endif

            @if ($cambiosDeHora)
                <h3 class="mt-4 text-sm font-semibold text-texto">Cambios de hora de partidos con pronóstico</h3>
                <ul class="mt-1 divide-y divide-borde text-sm">
                    @foreach ($cambiosDeHora as $c)
                        <li class="py-1.5">
                            <div class="truncate">{{ $c['local'] }} – {{ $c['visita'] }}</div>
                            <div class="text-xs text-secundario tabular-nums">
                                {{ $hora($c['antes']) }} → {{ $hora($c['despues']) }} · anotado {{ $hora($c['anotado']) }}
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-tarjeta>
    </div>
</x-app-layout>
