{{-- Posiciones antes del partido (solo en liga) --}}
@if ($tabla)
    <x-tarjeta titulo="En la tabla, antes del partido" class="min-w-0">
        @foreach ($tabla as $lado => $fila)
            <div class="py-2 border-b border-borde last:border-0">
                <div class="flex justify-between gap-2 text-sm">
                    <span class="text-texto truncate"><b>{{ $fila['puesto'] }}.º</b> {{ $lados[$lado] }}</span>
                    <span class="whitespace-nowrap tabular-nums text-secundario">{{ $fila['pts'] }} pts en {{ $fila['pj'] }} · {{ $fila['dg'] > 0 ? '+' : '' }}{{ $fila['dg'] }}</span>
                </div>
                @if ($fila['zona'] || $fila['decidido'])
                    <p class="text-xs text-secundario">{{ $fila['zona'] ? 'Zona: '.$fila['zona'] : '' }}{{ $fila['decidido'] ? ' · '.implode(', ', $fila['decidido']) : '' }}</p>
                @endif
            </div>
        @endforeach
    </x-tarjeta>
@endif
