{{-- Tabla "dijo contra pasó". $grupos: [nombre => grupo de TablasDelHistorial], $columna: título de la primera columna --}}
@php($pct = fn (float $x) => number_format(100 * $x, 1).' %')
@php($puntos = fn (float $x) => ($x >= 0 ? '+' : '−').number_format(abs(100 * $x), 1))
@if (array_filter($grupos) === [])
    <p class="text-sm text-secundario">Sin datos todavía.</p>
@else
<div class="overflow-x-auto -mx-1">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-xs text-secundario text-right">
                <th class="text-left font-medium py-1 px-1">{{ $columna }}</th>
                <th class="font-medium px-1">Opc.</th>
                <th class="font-medium px-1">Part.</th>
                <th class="font-medium px-1">Dijo</th>
                <th class="font-medium px-1">Pasó</th>
                <th class="font-medium px-1">Diferencia</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-borde">
            @foreach ($grupos as $nombre => $g)
                @continue($g === null)
                <tr class="text-right tabular-nums">
                    <td class="text-left py-1.5 px-1">{{ $nombres[$nombre] ?? $nombre }}</td>
                    <td class="px-1">{{ $g['opciones'] }}</td>
                    <td class="px-1">{{ $g['partidos'] }}</td>
                    <td class="px-1 whitespace-nowrap">{{ $pct($g['dijo']) }}</td>
                    <td class="px-1 whitespace-nowrap">{{ $pct($g['paso']) }}</td>
                    <td @class(['px-1 whitespace-nowrap', 'text-secundario' => $g['pocos'],
                        'text-ambar font-semibold' => ! $g['pocos'] && $g['diferencia'] + $g['margen'] < 0])>
                        {{ $puntos($g['diferencia']) }} <span class="text-xs">± {{ number_format(100 * $g['margen'], 1) }}</span>
                        @if ($g['pocos'])<span class="block text-[11px]">pocos datos</span>@endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
