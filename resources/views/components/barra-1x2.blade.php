@props(['local', 'empate', 'visita'])

{{-- Local / empate / visita en una sola barra --}}
<div {{ $attributes }}>
    <div class="flex h-2 rounded-full overflow-hidden bg-gray-100">
        <div class="bg-emerald-600" style="width: {{ round($local * 100, 1) }}%"></div>
        <div class="bg-gray-300" style="width: {{ round($empate * 100, 1) }}%"></div>
        <div class="bg-sky-600" style="width: {{ round($visita * 100, 1) }}%"></div>
    </div>
    <div class="mt-1 grid grid-cols-3 text-xs tabular-nums text-gray-600">
        <span>1 · <b class="text-gray-900">{{ \App\Services\Presentacion\Porcentaje::texto($local) }}</b></span>
        <span class="text-center">X · <b class="text-gray-900">{{ \App\Services\Presentacion\Porcentaje::texto($empate) }}</b></span>
        <span class="text-right">2 · <b class="text-gray-900">{{ \App\Services\Presentacion\Porcentaje::texto($visita) }}</b></span>
    </div>
</div>
