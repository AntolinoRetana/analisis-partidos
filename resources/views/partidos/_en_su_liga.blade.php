{{-- En su liga (partidos de copa): cada equipo en su propia liga, temporada actual, antes de este partido. El local en
     casa y la visita fuera ("Ver todos" cambia a todos sus partidos), al lado del promedio de su liga. --}}
@php
    $esl = $enSuLiga;
    $donde = ['casa' => 'en casa', 'fuera' => 'fuera', 'todos' => 'en total'];
@endphp

<x-tarjeta class="min-w-0" data-en-su-liga>
    <h2 class="text-base font-semibold text-texto">En su liga · <span class="text-secundario font-normal">esta temporada, antes de este partido</span></h2>
    @if ($esl['distintas'])
        <p class="mt-2 inline-block rounded-fila bg-ambar/10 px-2 py-1 text-xs font-medium text-ambar" data-ligas-distintas>Ligas distintas: los números no se comparan directo</p>
    @endif

    @foreach (['local', 'visita'] as $lado)
        @php($e = $esl[$lado])
        <div class="mt-3 border-t border-borde pt-3" x-data="{ todos: false }">
            @if (! $e)
                <p class="text-sm text-texto">{{ $nombres[$lado] }}</p>
                <p class="text-xs text-secundario">— sin datos de su liga</p>
            @else
                <div class="flex items-start justify-between gap-2">
                    <p class="min-w-0 text-sm text-texto">
                        <span class="font-semibold">{{ $nombres[$lado] }}</span>
                        <span class="text-secundario">· {{ $e['liga'] }}</span>
                    </p>
                    <button type="button" @click="todos = ! todos" class="shrink-0 min-h-boton -my-3 text-xs font-semibold text-acento underline"
                            x-text="todos ? 'Solo {{ $donde[$e['principal']] }}' : 'Ver todos'"></button>
                </div>
                @foreach ([$e['principal'], 'todos'] as $vista)
                    @php($v = $e['vistas'][$vista])
                    <div @if ($vista === 'todos') x-show="todos" style="display: none" @else x-show="! todos" @endif>
                        <p class="text-xs text-secundario">{{ $v['partidos'] }} {{ $v['partidos'] === 1 ? 'partido' : 'partidos' }} {{ $donde[$vista] }}</p>
                        <table class="mt-1 w-full table-fixed tabular-nums text-sm">
                            <thead>
                                <tr class="text-[11px] text-secundario">
                                    <th class="w-[30%] py-1 text-left font-medium"><span class="sr-only">Dato</span></th>
                                    <th class="py-1 text-center font-medium">a favor – en contra</th>
                                    <th class="py-1 text-center font-medium truncate" title="Promedio de {{ $e['liga'] }}">{{ $e['liga'] }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (\App\Services\Presentacion\EnSuLiga::DATOS as $dato => [$nombre])
                                    @php($x = $v['datos'][$dato])
                                    @php($l = $v['liga'][$dato])
                                    <tr class="border-t border-borde">
                                        <th scope="row" class="py-1.5 text-left text-xs font-normal text-secundario">{{ $nombre }}</th>
                                        <td class="py-1.5 text-center whitespace-nowrap text-texto">
                                            @if ($x)
                                                <b class="font-semibold text-acento">{{ number_format($x['favor'], 1) }}</b>
                                                <span class="text-secundario">–</span> {{ number_format($x['contra'], 1) }}
                                                @if ($x['partidos'] < $v['partidos'])
                                                    <sup class="text-[10px] text-secundario">{{ $x['partidos'] }}</sup>
                                                @endif
                                            @else
                                                <span class="text-secundario" title="Sin datos de su liga">—</span>
                                            @endif
                                        </td>
                                        <td class="py-1.5 text-center whitespace-nowrap text-secundario">
                                            {{ $l ? number_format($l['favor'], 1).' – '.number_format($l['contra'], 1) : '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if (collect($v['datos'])->contains(null))
                            <p class="mt-1 text-xs text-apagado">—: sin datos de su liga (su fuente solo trae el marcador).</p>
                        @endif
                    </div>
                @endforeach
            @endif
        </div>
    @endforeach
    <p class="mt-2 text-xs text-apagado">
        Promedio por partido: a favor (turquesa) – en contra. Al lado, el promedio de su liga
        ({{ $esl['local'] ? 'locales en casa' : '' }}{{ $esl['local'] && $esl['visita'] ? ' y ' : '' }}{{ $esl['visita'] ? 'visitas fuera' : '' }};
        con "Ver todos", cada equipo en todos sus partidos). Número chico: partidos con ese dato.
    </p>
</x-tarjeta>
