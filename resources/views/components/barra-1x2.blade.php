@props(['local', 'empate', 'visita', 'nombres' => null])

{{-- Local / empate / visita en una sola barra --}}
<div {{ $attributes }}>
    <div class="flex h-2 rounded-full overflow-hidden bg-fila gap-px">
        <div class="bg-barra-local" style="width: {{ round($local * 100, 1) }}%"></div>
        <div class="bg-barra-empate" style="width: {{ round($empate * 100, 1) }}%"></div>
        <div class="bg-barra-visita" style="width: {{ round($visita * 100, 1) }}%"></div>
    </div>
    <div class="mt-1.5 grid grid-cols-3 gap-1 text-xs tabular-nums text-secundario">
        <span class="truncate"><b class="text-barra-local">{{ \App\Services\Presentacion\Porcentaje::texto($local) }}</b> {{ $nombres['local'] ?? '1' }}</span>
        <span class="text-center"><b class="text-texto">{{ \App\Services\Presentacion\Porcentaje::texto($empate) }}</b> {{ $nombres ? 'Empate' : 'X' }}</span>
        <span class="truncate text-right">{{ $nombres['visita'] ?? '2' }} <b class="text-barra-visita">{{ \App\Services\Presentacion\Porcentaje::texto($visita) }}</b></span>
    </div>
</div>
