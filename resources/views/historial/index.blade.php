@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\NombreDeOpcion;
    use App\Services\Presentacion\TiposDeMercado;

    $url = fn (array $cambios) => route('historial', array_filter(array_merge($filtros, $cambios), fn ($v) => $v !== null));
    $chip = fn (bool $activo) => 'px-3 py-1.5 rounded-full whitespace-nowrap shadow-sm '.($activo ? 'bg-gray-800 text-white' : 'bg-white text-gray-600');
    $nombresDeNivel = collect(Nivel::cases())->mapWithKeys(fn ($n) => [$n->value => $n->nombre()])->all();
    $estadoNombre = ['acierto' => 'aciertos', 'fallo' => 'fallos', 'pendiente' => 'pendientes', 'sin_datos' => 'sin datos', 'anulada' => 'anuladas'];
    $veredicto = [
        'gana' => ['Le gana a lo normal', 'text-emerald-700'],
        'no_se_sabe' => ['Aún no se distingue de lo normal', 'text-amber-700'],
        'no_gana' => ['El modelo NO le gana a lo normal', 'text-red-700 font-semibold'],
    ];
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <h1 class="text-xl font-semibold text-gray-900">Historial de aciertos</h1>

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

        <p class="text-sm text-gray-600">
            @forelse ($estados as $estado => $n)
                <span class="whitespace-nowrap">{{ $n }} {{ $estadoNombre[$estado] ?? $estado }}</span>@if (! $loop->last) · @endif
            @empty
                Todavía no hay partidos jugados con pronóstico guardado.
            @endforelse
        </p>

        <x-tarjeta titulo="Por nivel de confianza">
            @include('historial._tabla', ['grupos' => $porNivel, 'columna' => 'Nivel', 'nombres' => $nombresDeNivel])
            <p class="mt-2 text-xs text-gray-500">
                {{ $filtros['version'] ? "Solo la versión {$filtros['version']}." : 'Total: solo la última versión de cada partido.' }}
                Se corrige el pronóstico que quedó fijo al empezar el partido, con el marcador de los 90 minutos.
                <b>Dijo</b>: promedio de lo que dio el modelo. <b>Pasó</b>: cuántas se cumplieron. <b>Diferencia</b>: pasó − dijo,
                en puntos; ± es el margen de error (las opciones de un mismo partido cuentan juntas). En rojo: falla más de lo que dijo.
            </p>
        </x-tarjeta>

        <x-tarjeta titulo="Sobre lo normal">
            @include('historial._tabla', ['grupos' => $sobre, 'columna' => 'Sobre lo normal', 'nombres' => []])
            <p class="mt-2 text-xs text-gray-500">
                Opciones con nivel Media o más, según cuánto se alejaba el modelo de lo normal en la liga. Si las de
                mucho "sobre lo normal" fallan más de lo que dijo el modelo, se quita del orden de la lista.
            </p>
        </x-tarjeta>

        <x-tarjeta titulo="Modelo contra lo normal (Brier)">
            @if ($brier === [])
                <p class="text-sm text-gray-500">Sin datos todavía.</p>
            @else
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($brier as $nombre => $b)
                        <li class="py-1.5">
                            <div class="flex justify-between gap-2">
                                <span @class(['font-semibold' => $nombre === 'Total'])>{{ $nombre }}</span>
                                <span class="tabular-nums text-gray-600 whitespace-nowrap">
                                    {{ number_format($b['modelo'], 4) }} contra {{ number_format($b['normal'], 4) }}
                                </span>
                            </div>
                            <div class="text-xs {{ $b['pocos'] ? 'text-gray-400' : $veredicto[$b['veredicto']][1] }}">
                                {{ $veredicto[$b['veredicto']][0] }}
                                ({{ $b['opciones'] }} opciones, {{ $b['partidos'] }} partidos{{ $b['pocos'] ? ', pocos datos' : '' }})
                            </div>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-gray-500">
                    Brier: error de las probabilidades (más bajo es mejor). "Lo normal" es dar a cada opción lo que pasa
                    normalmente en la liga. Todas las opciones que tienen lo normal, con nivel o sin él. Sin cuotas.
                </p>
            @endif
        </x-tarjeta>

        <x-tarjeta titulo="Ajuste por bajas: con ajuste contra sin ajuste">
            @if ($ajusteBajas === null)
                <p class="text-sm text-gray-500">Todavía no hay partidos jugados con bajas marcadas.</p>
            @else
                @php($textoBajas = ['gana' => ['El ajuste ayuda', 'text-emerald-700'], 'no_se_sabe' => ['Aún no se distingue', 'text-amber-700'], 'no_gana' => ['El ajuste NO ayuda', 'text-red-700 font-semibold']])
                <div class="flex justify-between gap-2 text-sm">
                    <span>Brier con ajuste contra sin ajuste</span>
                    <span class="tabular-nums text-gray-600 whitespace-nowrap">{{ number_format($ajusteBajas['modelo'], 4) }} contra {{ number_format($ajusteBajas['normal'], 4) }}</span>
                </div>
                <div class="text-xs {{ $ajusteBajas['pocos'] ? 'text-gray-400' : $textoBajas[$ajusteBajas['veredicto']][1] }}">
                    {{ $textoBajas[$ajusteBajas['veredicto']][0] }}
                    ({{ $ajusteBajas['opciones'] }} opciones, {{ $ajusteBajas['partidos'] }} partidos{{ $ajusteBajas['pocos'] ? ', pocos datos' : '' }})
                </div>
            @endif
            <p class="mt-2 text-xs text-gray-500">Solo los partidos con baja marcada y las opciones que cambian con ella (goles, marcador y goleador).</p>
        </x-tarjeta>

        <x-tarjeta titulo="Revisión de bajas">
            @include('historial._tabla', ['grupos' => $porRevision, 'columna' => 'Bajas', 'nombres' => ['sin_revisar' => 'Sin revisar', 'revisadas' => 'Revisadas, sin novedades', 'con_bajas' => 'Con bajas marcadas']])
            <p class="mt-2 text-xs text-gray-500">Opciones con nivel Media o más, según si se revisaron las bajas antes del partido.</p>
        </x-tarjeta>

        <x-tarjeta titulo="Por tipo de mercado">
            @include('historial._tabla', ['grupos' => $porTipo, 'columna' => 'Mercado', 'nombres' => []])
            <p class="mt-2 text-xs text-gray-500">Desde aquí, solo opciones con nivel Media o más.</p>
        </x-tarjeta>

        <x-tarjeta titulo="Por liga">
            @include('historial._tabla', ['grupos' => $porLiga, 'columna' => 'Liga', 'nombres' => []])
        </x-tarjeta>

        <x-tarjeta titulo="Por versión del modelo">
            @include('historial._tabla', ['grupos' => $porVersion, 'columna' => 'Versión', 'nombres' => []])
            <p class="mt-2 text-xs text-gray-500">Cada versión con todos sus partidos.</p>
        </x-tarjeta>

        @if ($ultimas)
            <x-tarjeta titulo="Últimas corregidas">
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($ultimas as $f)
                        <li class="py-1.5 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="truncate">{{ NombreDeOpcion::texto($f['mercado'], $f['opcion'], $f['local'], $f['visita']) }}</div>
                                <div class="text-xs text-gray-500 truncate">{{ $f['local'] }} – {{ $f['visita'] }} · {{ \Illuminate\Support\Carbon::parse($f['inicio'], 'UTC')->local()->format('d/m') }}</div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="tabular-nums text-gray-600">{{ round(100 * $f['p']) }} %</span>
                                <x-nivel :nivel="Nivel::from($f['nivel'])" />
                                <span @class(['font-semibold w-5 text-center', 'text-emerald-700' => $f['paso'], 'text-red-700' => ! $f['paso']])>{{ $f['paso'] ? '✓' : '✗' }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-tarjeta>
        @endif
    </div>
</x-app-layout>
