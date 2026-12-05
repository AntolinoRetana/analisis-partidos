{{-- Por mes: $meses ([mes => medidas]), $dinero --}}
@php
    $signo = fn (float $x) => $x > 0 ? '+' : ($x < 0 ? '−' : '');
    $monto = fn (float $x) => $dinero ? $signo($x).'$'.number_format(abs($x), 2) : $signo($x).number_format(abs($x), 2).' u';
@endphp
<h3 class="pt-2 text-sm font-semibold text-secundario">Por mes</h3>
@forelse ($meses as $mes => $f)
    @php
        $texto = $f['apuestas'] ? $f['apuestas'].' '.($f['apuestas'] === 1 ? 'apuesta' : 'apuestas').' · '.$monto($f['ganancia']) : 'solo anuladas';
        // El ROI con su margen no se parte en dos líneas
        $roi = $f['apuestas'] ? 'ROI '.$signo($f['roi']).number_format(abs(100 * $f['roi']), 1).' %'.($f['margen'] !== null ? ' ± '.number_format(100 * $f['margen'], 1) : '') : null;
    @endphp
    <p class="text-sm text-secundario tabular-nums"><span class="font-medium text-texto">{{ ucfirst(\App\Evaluacion\ResumenDePracticaAutomatica::nombreDelMes($mes)) }}:</span> {{ $texto }}@if ($roi) · <span class="whitespace-nowrap">{{ $roi }}</span>@endif</p>
@empty
    <p class="text-sm text-secundario">Sin apuestas todavía.</p>
@endforelse
