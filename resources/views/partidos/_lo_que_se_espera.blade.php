{{-- "Lo que se espera": cuántos goles, córners, tarjetas, remates y remates al arco se esperan, tal como quedaron
     guardados en el pronóstico (no se calcula nada aquí). Las filas sin dato no se muestran (copas: solo goles). --}}
@php($th = 'pb-2 text-xs font-medium text-secundario')
<div>
    <table class="w-full table-fixed text-sm tabular-nums">
        <thead>
            <tr>
                <th class="w-[36%] text-left {{ $th }}"><span class="sr-only">Dato</span></th>
                <th class="text-right {{ $th }}">Total</th>
                <th class="text-right {{ $th }} truncate" title="{{ $local }}">{{ $local }}</th>
                <th class="text-right {{ $th }} truncate" title="{{ $visita }}">{{ $visita }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-borde">
            @foreach (['goles' => 'Goles', 'corners' => 'Córners', 'tarjetas' => 'Tarjetas', 'remates' => 'Remates', 'remates_a_puerta' => 'Remates al arco'] as $dato => $nombre)
                @if ($c[$dato])
                    <tr>
                        <td class="py-2 text-secundario">{{ $nombre }}</td>
                        <td class="py-2 text-right font-titulo text-base font-bold text-texto">{{ number_format($c[$dato]['total'], 1) }}</td>
                        <td class="py-2 text-right text-texto">{{ number_format($c[$dato]['local'], 1) }}</td>
                        <td class="py-2 text-right text-texto">{{ number_format($c[$dato]['visita'], 1) }}</td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
    <p class="mt-2 text-xs text-secundario">Cuántos se esperan en promedio. El % de cada opción dice qué tan seguro es pasar esa línea.</p>
</div>
