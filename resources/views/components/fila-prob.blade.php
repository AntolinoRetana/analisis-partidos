@props(['nombre', 'p'])

{{-- Una opción con su probabilidad y una barra --}}
<div {{ $attributes->class('py-1.5') }}>
    <div class="flex justify-between gap-3 text-sm">
        <span class="text-secundario truncate">{{ $nombre }}</span>
        <span class="font-semibold text-texto whitespace-nowrap tabular-nums">{{ \App\Services\Presentacion\Porcentaje::texto($p) }}</span>
    </div>
    <div class="mt-1 h-1.5 rounded-full bg-fila overflow-hidden">
        <div class="h-full rounded-full bg-acento" style="width: {{ round($p * 100, 1) }}%"></div>
    </div>
</div>
