{{-- Caja de un mercado en "Confianza por mercado": el nombre una sola vez arriba (con lo esperado en goles, córners y
     tarjetas), las 3 mejores filas, "Ver N más" y las de nivel Baja escondidas (variable "bajas" de Alpine, en la
     tarjeta). Una caja con solo nivel Baja aparece con el botón. $caja: de ConfianzaDelPartido::porMercado; $fold: ruta
     para el botón "+" o null --}}
<div class="min-w-0 rounded-fila border border-borde p-3 space-y-2" @if (! $caja['opciones']) x-show="bajas" style="display: none" @endif>
    <div class="flex items-baseline justify-between gap-2">
        <h4 class="text-sm font-semibold text-texto">{{ $caja['nombre'] }}</h4>
        @if ($caja['esperados'])
            <span class="text-xs text-secundario whitespace-nowrap tabular-nums">{{ $caja['esperados'] }} esperados</span>
        @endif
    </div>
    <div x-data="{ todas: false }" class="space-y-2">
        @foreach ($caja['opciones'] as $fila)
            <x-opcion-en-caja :fila="$fila" :fold="$fold" x-show="todas || {{ $loop->index }} < 3" />
        @endforeach
        @if (count($caja['opciones']) > 3)
            <button type="button" x-show="! todas" @click="todas = true" class="min-h-boton text-sm font-semibold text-acento">
                Ver {{ count($caja['opciones']) - 3 }} más
            </button>
        @endif
        @foreach ($caja['bajas'] as $fila)
            <x-opcion-en-caja :fila="$fila" :fold="$fold" x-show="bajas" style="display: none" />
        @endforeach
    </div>
</div>
