{{-- Una tabla del rango completo de líneas (RangoDeLineas): Más % y Menos % por línea. Las que el modelo guarda llevan
     su nivel; las demás, "sin nivel" (solo para ver el rango). La fila más pareja va resaltada. En el celular se ven
     solo las líneas alrededor de ella, con un botón para ver todas.
     $tabla, $titulo (columna de la línea), $mercado (para la línea de Bet365 en córners y tarjetas totales) --}}
@php
    use App\Services\Presentacion\LineaDeBet365;
    use App\Services\Presentacion\Porcentaje;

    [$desde, $hasta] = $tabla['en_el_celular'];
    $largas = count($tabla['filas']) > $hasta - $desde + 1;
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
                @php($fuera = $i < $desde || $i > $hasta)
                <tr @class(['bg-acento/[.07]' => $i === $tabla['cercana'], 'hidden md:table-row' => $fuera])
                    @if ($fuera) :class="todas && '!table-row'" @endif>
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
                            @if ($nivel)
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
    @if ($largas)
        <button type="button" @click="todas = ! todas" :aria-expanded="todas"
                class="md:hidden mt-1 inline-flex items-center min-h-boton text-sm font-semibold text-acento"
                x-text="todas ? 'Ver menos líneas' : 'Ver todas las líneas ({{ count($tabla['filas']) }})'">Ver todas las líneas ({{ count($tabla['filas']) }})</button>
    @endif
</div>
