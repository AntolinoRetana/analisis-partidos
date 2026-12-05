@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\NombreDeOpcion;
    use App\Services\Presentacion\TiposDeMercado;

    $url = fn (array $cambios) => route('historial', array_filter(array_merge($filtros, $cambios), fn ($v) => $v !== null));
    $chip = fn (bool $activo) => 'inline-flex items-center min-h-boton px-4 rounded-full border text-sm font-semibold whitespace-nowrap '.($activo ? 'bg-acento/[.14] border-acento/50 text-acento' : 'bg-tarjeta border-borde text-secundario hover:text-texto');
    $nombresDeNivel = collect(Nivel::cases())->mapWithKeys(fn ($n) => [$n->value => $n->nombre()])->all();
    $estadoNombre = ['acierto' => 'aciertos', 'fallo' => 'fallos', 'pendiente' => 'pendientes', 'sin_datos' => 'sin datos', 'anulada' => 'anuladas', 'fuera_de_tiempo' => 'fuera de tiempo'];
    $hora = fn ($momento) => \Illuminate\Support\Carbon::parse($momento, 'UTC')->local()->format('d/m H:i');
    $veredicto = [
        'gana' => ['Le gana a lo normal', 'text-acento'],
        'no_se_sabe' => ['Aún no se distingue de lo normal', 'text-ambar'],
        'no_gana' => ['El modelo NO le gana a lo normal', 'text-ambar font-semibold'],
    ];
@endphp

<x-app-layout>
    <div class="max-w-3xl mx-auto px-4 py-5 space-y-4">
        <h1 class="text-2xl font-bold text-texto">Historial de aciertos</h1>

        <div class="flex gap-2 overflow-x-auto pb-1 text-sm">
            <a href="{{ $url(['version' => null]) }}" class="{{ $chip($filtros['version'] === null) }}">Total</a>
            @foreach ($versiones as $v)
                <a href="{{ $url(['version' => $v]) }}" class="{{ $chip($filtros['version'] === $v) }}">Versión {{ $v }}</a>
            @endforeach
        </div>

        @if (count($ligas) > 1)
            <div class="flex gap-2 overflow-x-auto pb-1 text-sm">
                <a href="{{ $url(['competicion' => null]) }}" class="{{ $chip($filtros['competicion'] === null) }}">Todas</a>
                @foreach ($ligas as $id => $nombre)
                    <a href="{{ $url(['competicion' => $id]) }}" class="{{ $chip($filtros['competicion'] === $id) }}">{{ $nombre }}</a>
                @endforeach
            </div>
        @endif

        <div class="flex gap-2 overflow-x-auto pb-1 text-sm">
            <a href="{{ $url(['tipo' => null]) }}" class="{{ $chip($filtros['tipo'] === null) }}">Todos los mercados</a>
            @foreach (TiposDeMercado::TIPOS as $clave => $nombre)
                <a href="{{ $url(['tipo' => $clave]) }}" class="{{ $chip($filtros['tipo'] === $clave) }}">{{ $nombre }}</a>
            @endforeach
        </div>

        <p class="text-sm text-secundario">
            @forelse ($estados as $estado => $n)
                <span class="whitespace-nowrap">{{ $n }} {{ $estadoNombre[$estado] ?? $estado }}</span>@if (! $loop->last) · @endif
            @empty
                Todavía no hay partidos jugados con pronóstico guardado.
            @endforelse
        </p>

        <x-tarjeta titulo="Por nivel de confianza">
            @include('historial._tabla', ['grupos' => $porNivel, 'columna' => 'Nivel', 'nombres' => $nombresDeNivel])
            <p class="mt-2 text-xs text-secundario">
                {{ $filtros['version'] ? "Solo la versión {$filtros['version']}." : 'Total: solo la última versión de cada partido.' }}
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

        <x-tarjeta titulo="Por versión del modelo">
            @include('historial._tabla', ['grupos' => $porVersion, 'columna' => 'Versión', 'nombres' => []])
            <p class="mt-2 text-xs text-secundario">Cada versión con todos sus partidos.</p>
        </x-tarjeta>

        @if ($fuera || $cambiosDeHora)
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
        @endif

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
</x-app-layout>
