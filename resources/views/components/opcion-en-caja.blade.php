@props(['fila', 'fold' => null])

{{-- Una fila dentro de la caja de un mercado (reporte): el nombre del mercado ya está arriba de la caja. Nivel, opción,
     nota (cuándo se pierde o la línea de Bet365), probabilidad con "sobre lo normal" debajo y, si $fold trae la ruta,
     el botón "+" para agregarla a Mi fold (la acción que ya existe). --}}
<div {{ $attributes->class('flex items-start gap-2 rounded-fila bg-fila px-3 py-2.5') }}>
    <div class="min-w-0 flex-1 leading-snug">
        <x-nivel :nivel="$fila['nivel']" />
        <p class="mt-1.5 text-sm font-semibold text-texto break-words">{{ $fila['opcion'] }}</p>
        @if (! empty($fila['nota']))
            <p class="text-xs text-secundario">{{ $fila['nota'] }}</p>
        @endif
        @if (! empty($fila['bet365']))
            <p class="mt-1"><span class="inline-block rounded-md bg-ambar/15 px-1.5 py-0.5 text-xs font-semibold text-ambar">{{ $fila['bet365'] }}</span></p>
        @endif
    </div>
    <div class="shrink-0 min-w-[3.5rem] text-right leading-tight">
        <span class="font-titulo text-base font-bold tabular-nums text-texto">{{ \App\Services\Presentacion\Porcentaje::texto($fila['probabilidad']) }}</span>
        @if ($fila['sobre'] !== null)
            <span class="block mt-0.5 text-[11px] text-secundario whitespace-nowrap">{{ sprintf('%+d', $fila['sobre']) }} sobre lo normal</span>
        @endif
        @if ($fila['casi_segura'])
            <span class="block text-[11px] text-secundario">casi segura</span>
        @endif
        <x-resultado-de-opcion :resultado="$fila['resultado'] ?? null" />
    </div>
    @if ($fold)
        <form method="POST" action="{{ $fold }}" class="shrink-0 -my-1 -mr-1.5">
            @csrf
            <input type="hidden" name="opcion" value="{{ $fila['valor'] }}">
            <input type="hidden" name="volver_al_reporte" value="1">
            <button type="submit" title="Agregar a Mi fold" class="w-11 h-11 inline-flex items-center justify-center rounded-fila text-xl font-bold text-acento hover:bg-acento/10">
                +<span class="sr-only"> Agregar a Mi fold: {{ $fila['texto'] }}</span>
            </button>
        </form>
    @endif
</div>
