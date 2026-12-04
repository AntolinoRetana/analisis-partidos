@php
    use App\Evaluacion\ResumenDePracticaAutomatica as Resumen;

    $signo = fn (float $x) => $x > 0 ? '+' : ($x < 0 ? '−' : '');
    $unidades = fn (float $x) => $signo($x).number_format(abs($x), 2).' u';
    $roi = fn (array $f) => 'ROI '.$signo($f['roi']).number_format(abs(100 * $f['roi']), 1).' %'
        .($f['margen'] === null ? '' : ' ± '.number_format(100 * $f['margen'], 1));
    $color = fn (array $f) => match (true) {
        $f['pocos'] || $f['margen'] === null => 'text-amber-700',
        $f['roi'] - $f['margen'] > 0 => 'text-emerald-700',
        $f['roi'] + $f['margen'] < 0 => 'text-red-700 font-semibold',
        default => 'text-gray-700',
    };
    $grupos = [
        'Por mercado' => array_map(null, Resumen::MERCADOS, $datos['mercados']),
        'Por nivel' => array_map(null, Resumen::NIVELES, $datos['niveles']),
    ];
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <div class="flex items-baseline justify-between gap-2">
            <h1 class="text-xl font-semibold text-gray-900">Práctica automática</h1>
            <a href="{{ route('apuestas.index') }}" class="text-sm text-gray-600 underline">Mis apuestas</a>
        </div>

        <p class="text-xs text-gray-500">
            Sin dinero. Cada semana el sistema "apuesta" 1 unidad a cada opción de Ganador (1X2) y de más/menos 2.5 goles con
            nivel Media o más, del pronóstico guardado antes del inicio. Elige solo el sistema; la cuota Bet365 del CSV solo
            sirve para medir la ganancia. Es la misma para todos los usuarios y aparte de tus apuestas.
        </p>

        @foreach (['Total' => [['Todas', $datos['total']]]] + $grupos as $titulo => $filas)
            <section class="bg-white rounded-xl shadow-sm p-4 space-y-3">
                <h2 class="font-semibold text-gray-900">{{ $titulo }}</h2>
                @foreach ($filas as [$nombre, $f])
                    <div class="text-sm space-y-0.5 {{ $loop->first ? '' : 'pt-3 border-t border-gray-100' }}">
                        <p class="font-medium text-gray-800">{{ $nombre }}</p>
                        @if ($f['apuestas'])
                            <p class="text-gray-700 tabular-nums">{{ number_format($f['apuestas']) }} {{ $f['apuestas'] === 1 ? 'apuesta' : 'apuestas' }} · {{ $f['aciertos'] }} {{ $f['aciertos'] === 1 ? 'acierto' : 'aciertos' }} ({{ number_format(100 * $f['aciertos'] / $f['apuestas'], 1) }} %)</p>
                            <p class="text-gray-700 tabular-nums">Ganancia: <span class="font-semibold">{{ $unidades($f['ganancia']) }}</span> · {{ $roi($f) }}</p>
                        @endif
                        <p class="text-xs {{ $color($f) }}">{{ Resumen::lectura($f, $datos['minimo']) }}</p>
                    </div>
                @endforeach
            </section>
        @endforeach

        <p class="text-xs text-gray-500">
            ROI = ganancia / apostado, ± {{ config('examenes.errores_estandar') }} errores estándar agrupando por partido. Las
            anuladas devuelven la unidad y no cuentan. Sin cuota: {{ $datos['sin_cuota'] }} (no se cuentan). Con la cuota de
            cierre porque faltaba la de antes: {{ $datos['cierre'] }}.
            @if ($datos['versiones'])
                Versiones del modelo: {{ implode(', ', $datos['versiones']) }}.
            @endif
        </p>
    </div>
</x-app-layout>
