{{-- Una fila de medidas: $nombre, $f (de ResumenDePracticaAutomatica o EstadisticasDeApuestas), $dinero, $minimo --}}
@php
    $signo = fn (float $x) => $x > 0 ? '+' : ($x < 0 ? '−' : '');
    $monto = fn (float $x) => $dinero ? $signo($x).'$'.number_format(abs($x), 2) : $signo($x).number_format(abs($x), 2).' u';
    $pct = fn (float $x) => number_format(100 * $x, 1).' %';
    $aciertos = $f['aciertos'] ?? $f['ganadas'];
    $color = match (true) {
        ! $f['apuestas'] || $f['pocos'] || $f['margen'] === null => 'text-amber-700',
        $f['roi'] - $f['margen'] > 0 => 'text-emerald-700',
        $f['roi'] + $f['margen'] < 0 => 'text-red-700 font-semibold',
        default => 'text-gray-700',
    };
@endphp
<div class="text-sm space-y-0.5 pt-2 border-t border-gray-100 first:border-0 first:pt-0">
    <p class="font-medium text-gray-800">{{ $nombre }}</p>
    @if ($f['apuestas'])
        <p class="text-gray-700 tabular-nums">{{ number_format($f['apuestas']) }} {{ $f['apuestas'] === 1 ? 'apuesta' : 'apuestas' }} · {{ $aciertos }} {{ $aciertos === 1 ? 'ganada' : 'ganadas' }} ({{ $pct($aciertos / $f['apuestas']) }})</p>
        @if ($f['dijo'] !== null)
            <p class="text-gray-700 tabular-nums">El sistema decía {{ $pct($f['dijo']) }}, pasó {{ $pct($f['paso']) }}@if (isset($f['con_dijo']) && $f['con_dijo'] < $f['apuestas']) (en las {{ $f['con_dijo'] }} con pronóstico)@endif</p>
        @endif
        <p class="text-gray-700 tabular-nums">Ganancia: <span class="font-semibold">{{ $monto($f['ganancia']) }}</span> · ROI {{ $signo($f['roi']).number_format(abs(100 * $f['roi']), 1) }} %@if ($f['margen'] !== null) ± {{ number_format(100 * $f['margen'], 1) }}@endif</p>
    @endif
    <p class="text-xs {{ $color }}">{{ \App\Evaluacion\ResumenDePracticaAutomatica::lectura($f, $minimo) }}</p>
</div>
