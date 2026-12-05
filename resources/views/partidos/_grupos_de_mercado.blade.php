{{-- Grupos de "Confianza por mercado": $grupos = [tipo => ['nombre', 'opciones', 'bajas']]. Los de solo nivel Baja
     se ven con el botón (variable "bajas" de Alpine, en la tarjeta) --}}
@foreach ($grupos as $grupo)
    <div @class(['space-y-2', 'mt-4' => ! $loop->first]) @if (! $grupo['opciones']) x-show="bajas" style="display: none" @endif>
        <h4 class="text-xs font-semibold uppercase tracking-wide text-secundario">{{ $grupo['nombre'] }}</h4>
        <div x-data="{ todas: false }" class="space-y-2">
            @foreach ($grupo['opciones'] as $fila)
                <x-opcion :fila="$fila" x-show="todas || {{ $loop->index }} < 3" />
            @endforeach
            @if (count($grupo['opciones']) > 3)
                <button type="button" x-show="! todas" @click="todas = true" class="min-h-boton text-sm font-semibold text-acento">
                    Ver {{ count($grupo['opciones']) - 3 }} más de este mercado
                </button>
            @endif
            @foreach ($grupo['bajas'] as $fila)
                <x-opcion :fila="$fila" x-show="bajas" style="display: none" />
            @endforeach
        </div>
    </div>
@endforeach
