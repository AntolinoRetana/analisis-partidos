@props(['fila', 'etiqueta' => null])

{{-- Una opción con su probabilidad, su nivel y cuánto pasa sobre lo normal en la liga --}}
<div {{ $attributes->class('flex items-center justify-between gap-2 py-1.5 text-sm') }}>
    <div class="min-w-0">
        @if ($etiqueta)
            <span class="text-xs text-gray-500">{{ $etiqueta }} ·</span>
        @endif
        <span class="text-gray-900">{{ $fila['texto'] }}</span>
        @if ($fila['sobre'] !== null)
            <span class="text-xs text-gray-500 whitespace-nowrap">{{ sprintf('%+d', $fila['sobre']) }} sobre lo normal</span>
        @endif
        @if ($fila['casi_segura'])
            <span class="text-xs text-gray-400 whitespace-nowrap">(casi segura)</span>
        @endif
    </div>
    <div class="flex items-center gap-2 shrink-0">
        <span class="font-semibold tabular-nums">{{ \App\Services\Presentacion\Porcentaje::texto($fila['probabilidad']) }}</span>
        <x-nivel :nivel="$fila['nivel']" />
    </div>
</div>
