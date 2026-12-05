{{-- Tabla "Por nivel" / "Por mercado": Opciones | Acertó | % real | % esperado | Diferencia.
     $grupos: [clave => aciertos de ResumenDelHistorial], $columna: título de la primera columna,
     $nivel: true si la clave es un nivel (se pinta su chip) --}}
@php
    $pct = fn (float $x) => number_format(100 * $x, 1).' %';
    $color = ['bien' => 'text-acento', 'abajo' => 'text-ambar', 'muy_abajo' => 'text-peligro', 'pocos' => 'text-secundario'];
@endphp
@if ($grupos === [])
    <p class="text-sm text-secundario">Todavía no hay opciones marcadas con estos filtros.</p>
@else
    <div class="overflow-x-auto">
        <table class="w-full text-xs sm:text-sm">
            <thead>
                <tr class="text-[11px] sm:text-xs text-secundario text-right align-bottom">
                    <th class="text-left font-medium py-1 pr-1 max-sm:hidden">{{ $columna }}</th>
                    <th class="font-medium px-1">Opciones</th>
                    <th class="font-medium px-1">Acertó</th>
                    <th class="font-medium px-1">% real</th>
                    <th class="font-medium px-1">% esperado</th>
                    <th class="font-medium pl-1">Diferencia</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($grupos as $clave => $g)
                    @php($nombre = $nivel ? '' : $clave)
                    {{-- En el celular el nombre va en su propia línea, arriba de los números (así la tabla cabe) --}}
                    <tr class="sm:hidden border-t border-borde">
                        <td colspan="5" class="pt-2.5 text-left">
                            @if ($nivel)
                                <x-nivel :nivel="\App\Futbol\Confianza\Nivel::from($clave)" />
                            @else
                                <span class="font-semibold text-texto">{{ $nombre }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr class="text-right tabular-nums sm:border-t sm:border-borde max-sm:[&>td]:pb-2.5">
                        <td class="text-left py-2 pr-1 max-sm:hidden">
                            @if ($nivel)
                                <x-nivel :nivel="\App\Futbol\Confianza\Nivel::from($clave)" />
                            @else
                                <span class="text-texto">{{ $nombre }}</span>
                            @endif
                        </td>
                        <td class="px-1">{{ number_format($g['opciones']) }}</td>
                        <td class="px-1">{{ number_format($g['acerto']) }}</td>
                        <td class="px-1 whitespace-nowrap font-semibold text-texto">{{ $pct($g['real']) }}</td>
                        <td class="px-1 whitespace-nowrap text-secundario">{{ $pct($g['esperado']) }}</td>
                        <td class="pl-1 font-semibold {{ $color[$g['estado']] }}">
                            <span class="whitespace-nowrap">{{ $g['diferencia'] >= 0 ? '+' : '−' }}{{ number_format(abs($g['diferencia']), 1) }}</span>
                            @if ($g['estado'] === 'pocos')
                                <span class="block text-[11px] font-normal leading-tight">pocos datos</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
