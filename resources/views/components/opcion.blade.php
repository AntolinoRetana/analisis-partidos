@props(['fila', 'etiqueta' => null])

{{-- Una opción (lista): nivel y mercado arriba, la opción en negrita, probabilidad a la derecha y, si ya se jugó, ✓ o ✗.
     Nombres de Bet365. --}}
<div {{ $attributes->class('flex items-start gap-3 rounded-fila bg-fila px-3 py-2.5') }}>
    <div class="min-w-0 flex-1 leading-snug">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <x-nivel :nivel="$fila['nivel']" class="shrink-0" />
            <span class="text-xs text-secundario break-words">{{ $fila['mercado'] ?? $etiqueta }}</span>
        </div>
        <p class="mt-1 text-sm font-semibold text-texto">{{ $fila['opcion'] ?? $fila['texto'] }}</p>
        @if (! empty($fila['nota']))
            <p class="text-xs text-secundario">{{ $fila['nota'] }}</p>
        @endif
        @if (! empty($fila['bet365']))
            <p class="mt-1"><span class="inline-block rounded-md bg-ambar/15 px-1.5 py-0.5 text-xs font-semibold text-ambar">{{ $fila['bet365'] }}</span></p>
        @endif
        @if (($fila['sobre'] ?? null) !== null || ! empty($fila['casi_segura']))
            <p class="text-xs text-secundario">
                @if ($fila['sobre'] !== null)
                    <span class="whitespace-nowrap">{{ sprintf('%+d', $fila['sobre']) }} sobre lo normal</span>
                @endif
                @if ($fila['casi_segura'])
                    <span class="whitespace-nowrap">(casi segura)</span>
                @endif
            </p>
        @endif
    </div>
    <div class="shrink-0 text-right">
        <span class="font-titulo text-base font-bold tabular-nums text-texto">{{ \App\Services\Presentacion\Porcentaje::texto($fila['probabilidad']) }}</span>
        <x-resultado-de-opcion :resultado="$fila['resultado'] ?? null" />
    </div>
</div>
