@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\Porcentaje;

    $dinero = fn (?float $x) => $x === null ? '—' : '$'.number_format($x, 2);
    $num = fn (float $x) => rtrim(rtrim(number_format($x, 2), '0'), '.');
    $modo = old('modo', 'practica');
    $elegida = old('opcion', $elegida);
    $etiqueta = fn (array $o) => $o['texto'].' · '.Porcentaje::texto($o['p']).' · '.$o['nivel']->nombre();
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <a href="{{ route('partidos.show', $partido) }}" class="text-sm text-gray-600">← Volver al partido</a>
        <h1 class="text-xl font-semibold text-gray-900">Anotar apuesta</h1>
        <p class="text-sm text-gray-700">
            {{ $partido->homeTeam->name }} vs {{ $partido->awayTeam->name }} ·
            {{ ucfirst($partido->kickoff_at->local()->translatedFormat('l j \d\e F, H:i')) }}
        </p>

        <x-input-error :messages="$errors->all()" />

        <form method="POST" action="{{ route('apuestas.guardar', $partido) }}" x-data="{ modo: '{{ $modo }}' }"
              class="bg-white rounded-xl shadow-sm p-4 space-y-4">
            @csrf

            <div class="grid grid-cols-2 gap-2 text-sm">
                <label class="flex items-center justify-center gap-2 rounded-lg border p-2" :class="modo === 'practica' ? 'border-gray-800 bg-gray-800 text-white' : 'border-gray-300'">
                    <input type="radio" name="modo" value="practica" x-model="modo" class="sr-only"> Práctica
                </label>
                <label class="flex items-center justify-center gap-2 rounded-lg border p-2" :class="modo === 'real' ? 'border-gray-800 bg-gray-800 text-white' : 'border-gray-300'">
                    <input type="radio" name="modo" value="real" x-model="modo" class="sr-only"> Real (registro)
                </label>
            </div>
            <p x-show="modo === 'practica'" class="-mt-2 text-xs text-gray-500">Sin dinero: solo para medir. Opciones de nivel Media o más.</p>
            <p x-show="modo === 'real'" style="display: none" class="-mt-2 text-xs text-gray-500">
                Para anotar lo que ya apostaste en Bet365. No se bloquea nada: lo que pase de tus reglas queda marcado.
            </p>

            <div>
                <x-input-label for="opcion" value="Opción" />
                {{-- Dos listas: la de práctica solo con Media o más. La que no se usa queda desactivada y no se envía. --}}
                @foreach (['practica' => fn ($o) => $o['nivel'] !== Nivel::Baja, 'real' => fn ($o) => true] as $m => $entra)
                    <select name="opcion" x-show="modo === '{{ $m }}'" :disabled="modo !== '{{ $m }}'" @if ($m !== $modo) style="display: none" disabled @endif
                            class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm">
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
                <p x-show="modo === 'real'" style="display: none" class="mt-1 text-xs text-gray-500">
                    ¿No está en la lista (marcador exacto, otra liga, otro mercado)?
                    <a href="{{ route('apuestas.manual') }}" class="underline">Anótala sin pronóstico</a>.
                </p>
            </div>

            <div>
                <x-input-label for="cuota" value="Cuota de Bet365" />
                <x-text-input id="cuota" name="cuota" type="number" step="0.01" min="1.01" inputmode="decimal" :value="old('cuota')" required class="mt-1 w-full" />
                <p class="mt-1 text-xs text-gray-500">Solo se guarda para medir tu ganancia. El modelo nunca la lee.</p>
            </div>

            <div x-show="modo === 'practica'">
                <x-input-label value="Cuánto" />
                <div class="mt-1 grid grid-cols-2 gap-2 text-sm">
                    @foreach (['1' => '1 unidad', '0.5' => 'Media unidad'] as $valor => $nombre)
                        <label class="flex items-center gap-2 rounded-lg border border-gray-300 p-2">
                            <input type="radio" name="unidades" value="{{ $valor }}" @checked(old('unidades', '1') === $valor)>
                            {{ $nombre }} ({{ $dinero($unidad * (float) $valor) }})
                        </label>
                    @endforeach
                </div>
            </div>

            <div x-show="modo === 'real'" style="display: none">
                <x-input-label for="monto" value="Monto que apostaste ($)" />
                <x-text-input id="monto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" :value="old('monto', $unidadReal)" class="mt-1 w-full" />
                <p class="mt-1 text-xs text-gray-500">
                    {{ $unidadReal === null ? 'Pon tu banca real en los ajustes para poder anotar apuestas reales.' : 'Tu unidad real es '.$dinero($unidadReal).'.' }}
                </p>
            </div>

            @foreach ([\App\Models\Bet::PRACTICA => 'práctica', \App\Models\Bet::REAL => 'real'] as $m => $nombre)
                <p x-show="modo === '{{ $m }}'" @if ($m !== $modo) style="display: none" @endif class="p-2 rounded-md bg-gray-50 text-xs text-gray-600">
                    Límites ({{ $nombre }}): hoy llevas {{ $num($usadas[$m]['dia']) }} de {{ $num($ajustes->daily_limit) }} u;
                    esta semana, {{ $num($usadas[$m]['semana']) }} de {{ $num($ajustes->weekly_limit) }} u (lo perdido más lo que está en juego).
                </p>
            @endforeach

            <x-primary-button>Anotar</x-primary-button>
        </form>
        <p class="text-xs text-gray-500"><a href="{{ route('apuestas.ajustes') }}" class="underline">Ajustes de apuestas</a></p>
    </div>
</x-app-layout>
