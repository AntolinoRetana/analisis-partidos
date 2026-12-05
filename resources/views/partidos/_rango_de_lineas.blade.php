{{-- Una tabla del rango completo de líneas (RangoDeLineas): Más % y Menos % por línea. Las que el modelo guarda llevan
     su nivel si es Media o más (Baja va sin chip); las demás, "sin nivel" (solo para ver el rango). La fila más pareja
     va resaltada. Se ven solo las líneas alrededor de ella (5 en el celular, 7 en PC), con un botón para ver todas.
     $tabla, $titulo (columna de la línea), $mercado (para la línea de Bet365 en córners y tarjetas totales) --}}
@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\LineaDeBet365;
    use App\Services\Presentacion\Porcentaje;

    $total = count($tabla['filas']);
    $dentro = fn (int $i, array $v) => $i >= $v[0] && $i <= $v[1];
    $largaCelular = $total > $tabla['en_el_celular'][1] - $tabla['en_el_celular'][0] + 1;
    $largaPc = $total > $tabla['en_pc'][1] - $tabla['en_pc'][0] + 1;
@endphp
<div x-data="{ todas: false }" class="mt-3">
    <table class="w-full text-sm text-center tabular-nums">
        <thead>
            <tr>
                <th class="text-left py-1 text-xs font-medium text-secundario">{{ $titulo }}</th>
                <th class="text-xs font-medium text-secundario">Más</th>
                <th class="text-xs font-medium text-secundario">Menos</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-borde">
            @foreach ($tabla['filas'] as $i => $f)
                @php([$celular, $pc] = [$dentro($i, $tabla['en_el_celular']), $dentro($i, $tabla['en_pc'])])
                <tr @class(['bg-acento/[.07]' => $i === $tabla['cercana'],
                        'hidden md:table-row' => ! $celular && $pc, 'md:hidden' => $celular && ! $pc, 'hidden' => ! $celular && ! $pc])
                    @if (! $celular || ! $pc) :class="todas && '!table-row'" @endif>
                    <td class="text-left py-2 pl-2">
                        <span class="text-texto">{{ $f['linea'] }}</span>
                        @unless ($f['del_modelo'])
                            <span class="block text-[11px] text-secundario">sin nivel</span>
                        @endunless
                    </td>
                    @foreach (['mas' => $f['nivel_mas'], 'menos' => $f['nivel_menos']] as $lado => $nivel)
                        @php($bet365 = LineaDeBet365::traducir($mercado, "{$lado}_{$f['linea']}"))
                        <td class="py-2 align-top">
                            <span class="font-semibold text-texto">{{ Porcentaje::texto($f[$lado]) }}</span>
                            @if ($nivel && $nivel !== Nivel::Baja)
                                <span class="block mt-1"><x-nivel :nivel="$nivel" /></span>
                            @endif
                            @if ($bet365)
                                <span class="block text-[11px] text-secundario">({{ $bet365['rango'] }})</span>
                                <span class="block text-[11px] font-semibold text-ambar">En alternativos: <span class="whitespace-nowrap">{{ $bet365['alternativo'] }}</span></span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($largaCelular || $largaPc)
        <button type="button" @click="todas = ! todas" :aria-expanded="todas"
                @class(['mt-1 inline-flex items-center min-h-boton text-sm font-semibold text-acento', 'md:hidden' => ! $largaPc, 'max-md:hidden' => ! $largaCelular])
                x-text="todas ? 'Ver menos líneas' : 'Ver todas las líneas ({{ count($tabla['filas']) }})'">Ver todas las líneas ({{ count($tabla['filas']) }})</button>
    @endif
</div>
