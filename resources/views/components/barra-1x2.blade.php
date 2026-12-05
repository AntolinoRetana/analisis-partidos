@props(['local', 'empate', 'visita', 'nombres' => null, 'alto' => 'h-2'])

{{-- Local / empate / visita en una sola barra. $alto: clase de Tailwind (h-1.5 = 6 px en la tarjeta, h-2.5 = 10 px en el reporte) --}}
<div {{ $attributes }}>
    <div class="flex {{ $alto }} rounded-full overflow-hidden bg-fila gap-px">
        <div class="bg-barra-local" style="width: {{ round($local * 100, 1) }}%"></div>
        <div class="bg-barra-empate" style="width: {{ round($empate * 100, 1) }}%"></div>
        <div class="bg-barra-visita" style="width: {{ round($visita * 100, 1) }}%"></div>
    </div>
    <div class="mt-1.5 grid grid-cols-3 gap-1 text-xs tabular-nums text-secundario">
        {{-- Si no cabe, se corta el nombre; el porcentaje siempre se ve --}}
        <span class="flex min-w-0 gap-1"><b class="shrink-0 text-barra-local">{{ \App\Services\Presentacion\Porcentaje::texto($local) }}</b><span class="truncate">{{ $nombres['local'] ?? '1' }}</span></span>
        <span class="flex min-w-0 justify-center gap-1"><b class="shrink-0 text-texto">{{ \App\Services\Presentacion\Porcentaje::texto($empate) }}</b><span class="truncate">{{ $nombres ? 'Empate' : 'X' }}</span></span>
        <span class="flex min-w-0 justify-end gap-1"><span class="truncate">{{ $nombres['visita'] ?? '2' }}</span><b class="shrink-0 text-barra-visita">{{ \App\Services\Presentacion\Porcentaje::texto($visita) }}</b></span>
    </div>
</div>
