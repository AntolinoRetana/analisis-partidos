{{-- "Kane ❌ · Davies ⚠️": bajas (en el cálculo) y dudas (solo se muestran). $chips de JugadoresDeLaBaja::chips --}}
@if ($chips)
    <div class="flex flex-wrap gap-1 {{ $clase ?? '' }}" data-chips-bajas>
        @foreach ($chips as $c)
            <span title="{{ $c['nombre'] }}{{ $c['marca'] === 'baja' ? ' · baja' : ' · en duda (no cambia el pronóstico)' }}"
                  class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $c['marca'] === 'baja' ? 'bg-fila text-texto' : 'bg-ambar/15 text-ambar' }}">{{ $c['corto'] }} {{ $c['marca'] === 'baja' ? '❌' : '⚠️' }}</span>
        @endforeach
    </div>
@endif
