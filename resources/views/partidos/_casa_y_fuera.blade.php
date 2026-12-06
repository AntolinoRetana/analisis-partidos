{{-- Esta temporada: el local en casa y la visita fuera (solo liga, antes de este partido). Promedio por partido:
     a favor – en contra. Con menos de 4 partidos, "pocos datos" en gris. --}}
@php
    $cyf = $casaYFuera;
    $columnas = ['local' => [$nombres['local'], 'en casa'], 'visita' => [$nombres['visita'], 'fuera']];
    $menos = collect($cyf)->flatMap(fn ($r) => array_filter(array_map(fn ($d) => $d && $d['partidos'] < $r['partidos'] ? $d['partidos'] : null, $r['datos'])))->isNotEmpty();
@endphp

<x-tarjeta class="min-w-0">
    <h2 class="text-base font-semibold text-texto">Esta temporada · <span class="text-secundario font-normal">{{ $nombres['local'] }} en casa vs {{ $nombres['visita'] }} fuera</span></h2>
    <table class="mt-2 w-full table-fixed tabular-nums text-sm">
        <thead>
            <tr class="text-[11px] text-secundario">
                <th class="w-[28%] py-1 text-left font-medium"><span class="sr-only">Dato</span></th>
                @foreach ($columnas as $lado => [$equipo, $donde])
                    <th class="py-1 text-center font-medium">
                        <span class="block truncate text-texto">{{ $equipo }}</span>
                        <span class="block">{{ $donde }}</span>
                        <span class="block">{{ $cyf[$lado]['partidos'] }} {{ $cyf[$lado]['partidos'] === 1 ? 'partido' : 'partidos' }}</span>
                        @if ($cyf[$lado]['pocos'])
                            <span class="block text-apagado">pocos datos</span>
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach (\App\Services\Presentacion\CasaYFuera::DATOS as $dato => [$nombre])
                <tr class="border-t border-borde">
                    <th scope="row" class="py-1.5 text-left text-xs font-normal text-secundario">{{ $nombre }}</th>
                    @foreach (array_keys($columnas) as $lado)
                        @php($x = $cyf[$lado]['datos'][$dato])
                        <td @class(['py-1.5 text-center whitespace-nowrap', 'text-secundario' => $cyf[$lado]['pocos'], 'text-texto' => ! $cyf[$lado]['pocos']])>
                            @if ($x)
                                <b @class(['font-semibold', 'text-acento' => ! $cyf[$lado]['pocos']])>{{ number_format($x['favor'], 1) }}</b>
                                <span class="text-secundario">–</span> {{ number_format($x['contra'], 1) }}
                                @if ($x['partidos'] < $cyf[$lado]['partidos'])
                                    <sup class="text-[10px] text-secundario">{{ $x['partidos'] }}</sup>
                                @endif
                            @else
                                <span class="text-secundario">—</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="mt-2 text-xs text-apagado">
        Promedio por partido: a favor (turquesa) – en contra. Solo liga, temporada actual, antes de este partido.
        @if ($menos)
            Número chico: partidos con ese dato (los más recientes aún no lo tienen).
        @endif
    </p>
</x-tarjeta>
