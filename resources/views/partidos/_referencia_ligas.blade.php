{{-- "Si jugaran como en sus ligas" (copas): promedio de lo que hace cada equipo a favor en su liga (local en casa,
     visita fuera) y lo que recibe el rival en la suya. Solo para ver: sin nivel, sin probabilidades, sin "+". --}}
@php
    $filas = ['goles' => 'Goles', 'corners' => 'Córners', 'remates' => 'Remates', 'remates_a_puerta' => 'Al arco', 'tarjetas' => 'Tarjetas'];
    $esp = $referencia['esperado'] ?? [];
    $real = $referencia['real'] ?? null;
    $hay = collect($esp)->filter()->isNotEmpty();
@endphp

<x-tarjeta class="min-w-0 scroll-mt-28" id="referencia-ligas" data-referencia-ligas>
    <h2 class="text-base font-semibold text-texto">Si jugaran como en sus ligas</h2>
    @if (! $hay)
        <p class="mt-2 text-sm text-secundario">— sin datos de su liga.</p>
    @else
        <table class="mt-2 w-full table-fixed tabular-nums text-sm">
            <thead>
                <tr class="text-[11px] text-secundario">
                    <th class="w-[28%] py-1 text-left font-medium"><span class="sr-only">Dato</span></th>
                    <th class="py-1 text-center font-medium">Total</th>
                    <th class="py-1 text-center font-medium truncate">{{ $nombres['local'] }}</th>
                    <th class="py-1 text-center font-medium truncate">{{ $nombres['visita'] }}</th>
                    @if ($real)
                        <th class="py-1 text-center font-medium">Pasó</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($filas as $dato => $nombre)
                    @php($x = $esp[$dato] ?? null)
                    <tr class="border-t border-borde">
                        <th scope="row" class="py-1.5 text-left text-xs font-normal text-secundario">{{ $nombre }}</th>
                        @if ($x)
                            <td class="py-1.5 text-center font-semibold text-texto">{{ number_format($x['local'] + $x['visita'], 1) }}</td>
                            <td class="py-1.5 text-center text-secundario">{{ number_format($x['local'], 1) }}</td>
                            <td class="py-1.5 text-center text-secundario">{{ number_format($x['visita'], 1) }}</td>
                        @else
                            <td colspan="3" class="py-1.5 text-center text-secundario">— <span class="text-xs">sin datos de su liga</span></td>
                        @endif
                        @if ($real)
                            <td class="py-1.5 text-center text-texto">{{ $real[$dato] ?? '—' }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <p class="mt-2 text-xs text-ambar">Referencia sin ajuste por fuerza de liga: no es pronóstico.</p>
    {{-- Las bajas solo ajustan el pronóstico; esta referencia sale de los promedios de liga --}}
    @if ($bajas->isNotEmpty())
        <p class="mt-1 text-xs text-secundario" data-referencia-sin-bajas>No cuenta las bajas marcadas.</p>
    @endif
    <p class="mt-1 text-xs text-apagado">Promedio de lo que hace cada equipo en su liga (local en casa, visita fuera) y lo que recibe el rival en la suya. Se guarda para revisar en enero si sirve.</p>
</x-tarjeta>
