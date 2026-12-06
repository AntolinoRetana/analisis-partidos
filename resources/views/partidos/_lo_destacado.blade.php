{{-- Lo destacado: frases armadas con reglas fijas (LoDestacado) con partidos ya jugados; sin ninguna, no sale --}}
@if ($destacado)
    <x-tarjeta titulo="Lo destacado" class="min-w-0">
        <ul class="space-y-2.5">
            @foreach ($destacado as $x)
                <li class="flex gap-2.5 text-sm leading-snug">
                    <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-acento" aria-hidden="true"></span>
                    <span class="min-w-0">
                        <span class="text-texto">{{ $x['texto'] }}.</span>
                        <span class="block text-xs text-secundario">{{ $x['detalle'] }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-xs text-apagado">Con partidos ya jugados y reglas fijas (frecuencia, puesto en la liga, rachas, medio tiempo y xG). Solo información: no cambia las probabilidades ni el nivel.</p>
    </x-tarjeta>
@endif
