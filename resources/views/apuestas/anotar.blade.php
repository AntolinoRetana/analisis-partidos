@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\Porcentaje;

    $dinero = fn (?float $x) => $x === null ? '—' : '$'.number_format($x, 2);
    $num = fn (float $x) => rtrim(rtrim(number_format($x, 2), '0'), '.');
    $modo = old('modo', 'practica');
    $elegida = old('opcion', $elegida);
    $etiqueta = fn (array $o) => $o['texto'].' · '.Porcentaje::texto($o['p']).' · '.$o['nivel']->nombre();
    // Las de nivel Baja (solo para real) quedan escondidas detrás de un botón
    $todas = collect($opciones)->flatMap(fn ($g) => $g['opciones']);
    $cuantasBaja = $todas->filter(fn ($o) => $o['nivel'] === Nivel::Baja)->count();
    $conBajas = $modo === 'real' && $todas->contains(fn ($o) => $o['valor'] === $elegida && $o['nivel'] === Nivel::Baja);
    // Lista => [cuándo se ve (Alpine), qué opciones entra]
    $listas = [
        'practica' => ["modo === 'practica'", fn ($o) => $o['nivel'] !== Nivel::Baja, $modo === 'practica'],
        'real' => ["modo === 'real' && ! bajas", fn ($o) => $o['nivel'] !== Nivel::Baja, $modo === 'real' && ! $conBajas],
        'real_bajas' => ["modo === 'real' && bajas", fn ($o) => true, $conBajas],
    ];
@endphp

<x-app-layout>
    <div class="max-w-3xl mx-auto px-4 py-5 space-y-4">
        <a href="{{ route('partidos.show', $partido) }}" class="inline-flex items-center min-h-boton text-sm font-semibold text-secundario hover:text-texto">← Volver al partido</a>
        <h1 class="text-2xl font-bold text-texto">Anotar apuesta</h1>
        <p class="text-sm text-secundario">
            {{ $partido->homeTeam->name }} vs {{ $partido->awayTeam->name }} ·
            {{ ucfirst($partido->kickoff_at->local()->translatedFormat('l j \d\e F, H:i')) }}
        </p>

        <x-input-error :messages="$errors->all()" />

        <form method="POST" action="{{ route('apuestas.guardar', $partido) }}" x-data="{ modo: '{{ $modo }}', bajas: {{ $conBajas ? 'true' : 'false' }} }"
              class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-4">
            @csrf

            <div class="grid grid-cols-2 gap-2 text-sm">
                <label class="flex items-center justify-center gap-2 min-h-boton rounded-fila border p-2 cursor-pointer" :class="modo === 'practica' ? 'border-acento bg-acento text-fondo font-semibold' : 'border-borde'">
                    <input type="radio" name="modo" value="practica" x-model="modo" class="sr-only"> Práctica
                </label>
                <label class="flex items-center justify-center gap-2 min-h-boton rounded-fila border p-2 cursor-pointer" :class="modo === 'real' ? 'border-acento bg-acento text-fondo font-semibold' : 'border-borde'">
                    <input type="radio" name="modo" value="real" x-model="modo" class="sr-only"> Real (registro)
                </label>
            </div>
            <p x-show="modo === 'practica'" class="-mt-2 text-xs text-secundario">Sin dinero: solo para medir. Opciones de nivel Media o más.</p>
            <p x-show="modo === 'real'" style="display: none" class="-mt-2 text-xs text-secundario">
                Para anotar lo que ya apostaste en Bet365. No se bloquea nada: lo que pase de tus reglas queda marcado.
            </p>

            <div>
                <x-input-label for="opcion" value="Opción" />
                {{-- Tres listas: práctica y real sin las de nivel Baja, y real con ellas. Solo se envía la que se ve. --}}
                @foreach ($listas as $m => [$cuando, $entra, $seVe])
                    <select name="opcion" x-show="{{ $cuando }}" :disabled="! ({{ $cuando }})" @if (! $seVe) style="display: none" disabled @endif
                            class="mt-1 w-full text-sm">
                        <option value="">Elige una opción</option>
                        @foreach ($opciones as $grupo)
                            @php($suyas = array_filter($grupo['opciones'], $entra))
                            @if ($suyas)
                                <optgroup label="{{ $grupo['nombre'] }}">
                                    @foreach ($suyas as $o)
                                        <option value="{{ $o['valor'] }}" @selected($elegida === $o['valor'])>{{ $etiqueta($o) }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                @endforeach
                @if ($cuantasBaja)
                    <button type="button" x-show="modo === 'real'" @if ($modo !== 'real') style="display: none" @endif @click="bajas = ! bajas"
                            class="mt-2 w-full min-h-boton rounded-fila border border-borde text-sm font-semibold text-secundario hover:text-texto">
                        <span x-show="! bajas">Ver también las de nivel Baja ({{ $cuantasBaja }})</span>
                        <span x-show="bajas" style="display: none">Esconder las de nivel Baja</span>
                    </button>
                @endif
                <p x-show="modo === 'real'" style="display: none" class="mt-1 text-xs text-secundario">
                    ¿No está en la lista (marcador exacto, otra liga, otro mercado)?
                    <a href="{{ route('apuestas.manual') }}" class="underline">Anótala sin pronóstico</a>.
                </p>
            </div>

            <div>
                <x-input-label for="cuota" value="Cuota de Bet365" />
                <x-text-input id="cuota" name="cuota" type="number" step="0.01" min="1.01" inputmode="decimal" :value="old('cuota')" required class="mt-1 w-full" />
                <p class="mt-1 text-xs text-secundario">Solo se guarda para medir tu ganancia. El modelo nunca la lee.</p>
            </div>

            <div x-show="modo === 'practica'">
                <x-input-label value="Cuánto" />
                <div class="mt-1 grid grid-cols-2 gap-2 text-sm">
                    @foreach (['1' => '1 unidad', '0.5' => 'Media unidad'] as $valor => $nombre)
                        <label class="flex items-center gap-2 rounded-fila border border-borde p-2">
                            <input type="radio" name="unidades" value="{{ $valor }}" @checked(old('unidades', '1') === (string) $valor)>
                            {{ $nombre }} ({{ $dinero($unidad * (float) $valor) }})
                        </label>
                    @endforeach
                </div>
            </div>

            <div x-show="modo === 'real'" style="display: none">
                <x-input-label for="monto" value="Monto que apostaste ($)" />
                <x-text-input id="monto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" :value="old('monto', $unidadReal)" class="mt-1 w-full" />
                <p class="mt-1 text-xs text-secundario">
                    {{ $unidadReal === null ? 'Pon tu banca real en los ajustes para poder anotar apuestas reales.' : 'Tu unidad real es '.$dinero($unidadReal).'.' }}
                </p>
            </div>

            @foreach ([\App\Models\Bet::PRACTICA => 'práctica', \App\Models\Bet::REAL => 'real'] as $m => $nombre)
                <p x-show="modo === '{{ $m }}'" @if ($m !== $modo) style="display: none" @endif class="p-2 rounded-fila bg-fila text-xs text-secundario">
                    Límites ({{ $nombre }}): hoy llevas {{ $num($usadas[$m]['dia']) }} de {{ $num($ajustes->daily_limit) }} u;
                    esta semana, {{ $num($usadas[$m]['semana']) }} de {{ $num($ajustes->weekly_limit) }} u (lo perdido más lo que está en juego).
                </p>
            @endforeach

            <x-primary-button>Anotar</x-primary-button>
        </form>
        <p class="text-xs text-secundario"><a href="{{ route('apuestas.ajustes') }}" class="underline">Ajustes de apuestas</a></p>
    </div>
</x-app-layout>
