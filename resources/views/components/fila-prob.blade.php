@props(['nombre', 'p'])

{{-- Una opción con su probabilidad y una barra --}}
<div {{ $attributes->class('py-1') }}>
    <div class="flex justify-between gap-3 text-sm">
        <span class="text-gray-700 truncate">{{ $nombre }}</span>
        <span class="font-semibold text-gray-900 whitespace-nowrap tabular-nums">{{ \App\Services\Presentacion\Porcentaje::texto($p) }}</span>
    </div>
    <div class="mt-1 h-1.5 rounded-full bg-gray-100 overflow-hidden">
        <div class="h-full rounded-full bg-emerald-600" style="width: {{ round($p * 100, 1) }}%"></div>
    </div>
</div>
