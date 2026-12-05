{{-- Racha perdedora y peor caída: $r (de ExamenGanancia::rachas), $apuestas, $dinero, $banca (texto de la banca del %) --}}
@php
    $caida = $dinero ? '$'.number_format($r['caida'] ?? 0, 2) : number_format($r['caida'] ?? 0, 2).' u';
    $pct = ($r['caida_pct'] ?? null) === null ? '' : ' ('.number_format(100 * $r['caida_pct'], 1)." % {$banca})";
@endphp
<h3 class="pt-2 text-sm font-semibold text-secundario">Rachas y caídas</h3>
@if ($apuestas)
    <p class="text-sm text-secundario tabular-nums">Racha perdedora más larga: <span class="font-semibold">{{ $r['racha'] }}</span> {{ $r['racha'] === 1 ? 'apuesta' : 'apuestas seguidas' }} · rachas de 5 o más: {{ $r['rachas5'] }}</p>
    <p class="text-sm text-secundario tabular-nums">Peor caída desde el punto más alto: <span class="font-semibold">{{ $caida }}</span>{{ $pct }}</p>
@else
    <p class="text-sm text-secundario">Sin apuestas todavía.</p>
@endif
