{{-- Por condición, por margen y correcciones ($d: practica o real de EstadisticasDeApuestas). Solo aciertos, sin cuotas. --}}
@php
    $pct = fn (?float $x) => $x === null ? '—' : number_format(100 * $x, 1).' %';
    $fila = function (string $nombre, array $f) use ($pct) {
        return ['nombre' => $nombre, 'texto' => "{$f['acertadas']} de {$f['condiciones']} ({$pct($f['paso'])})",
            'dijo' => $f['dijo'] === null ? null : 'decía '.$pct($f['dijo']), 'sin_nivel' => $f['sin_nivel'], 'pocos' => $f['pocos']];
    };
    $correcciones = $d['correcciones'];
@endphp
@if ($d['por_condicion'])
    <h3 class="pt-2 text-sm font-semibold text-secundario">Aciertos por condición</h3>
    <p class="text-xs text-secundario">Cada condición cuenta sola (también las de un fold o de un Crear apuesta), ganada o perdida; las anuladas no cuentan.</p>
    <div class="divide-y divide-borde text-sm" data-por-condicion>
        @foreach ($d['por_condicion'] as $nombre => $f)
            @php($r = $fila($nombre, $f))
            <div class="flex flex-wrap items-baseline justify-between gap-x-3 py-1.5">
                <span class="text-texto">{{ $r['nombre'] }}</span>
                <span class="text-secundario tabular-nums">{{ $r['texto'] }}{{ $r['dijo'] ? ' · '.$r['dijo'] : '' }}{{ $r['sin_nivel'] ? ' · '.$r['sin_nivel'].' sin nivel' : '' }}
                    @if ($r['pocos']) <span class="text-apagado">· pocos datos</span> @endif</span>
            </div>
        @endforeach
    </div>
@endif
@if ($d['por_margen'])
    <h3 class="pt-2 text-sm font-semibold text-secundario">Por margen entre la línea y el esperado</h3>
    <p class="text-xs text-secundario">A favor = la línea queda por debajo del esperado en "Más de" (o por encima en "Menos de"). Ejemplo: esperado 9.6 y "Más de 7": 2.6 a favor.</p>
    @foreach ($d['por_margen'] as $mercado => $tramos)
        <div class="text-sm" data-por-margen>
            <p class="font-medium text-texto pt-1">{{ $mercado }}</p>
            @foreach ($tramos as $clave => $f)
                @php($r = $fila(\App\Apuestas\EstadisticasDeApuestas::tramos()[$clave], $f))
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 py-0.5 pl-2">
                    <span class="text-secundario">{{ $r['nombre'] }}</span>
                    <span class="text-secundario tabular-nums">{{ $r['texto'] }}{{ $r['dijo'] ? ' · '.$r['dijo'] : '' }}
                        @if ($r['pocos']) <span class="text-apagado">· pocos datos</span> @endif</span>
                </div>
            @endforeach
        </div>
    @endforeach
@endif
@if ($correcciones['total'])
    @php($detalle = collect($correcciones['por_mercado'])->map(fn ($n, $m) => mb_strtolower($m).' '.$n)->implode(', '))
    <p class="pt-1 text-xs text-secundario" data-correcciones>Correcciones: {{ $correcciones['total'] }} ({{ $detalle }}) · números corregidos a mano con lo que dijo Bet365.</p>
@endif
