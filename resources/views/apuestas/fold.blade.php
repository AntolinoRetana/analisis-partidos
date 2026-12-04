@php
    use App\Futbol\Confianza\Nivel;
    use App\Models\Bet;
    use App\Services\Presentacion\Porcentaje;

    $dinero = fn (?float $x) => $x === null ? '—' : '$'.number_format($x, 2);
    $modo = old('modo', 'practica');
    $n = count($filas);
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <div class="flex items-baseline justify-between gap-2">
            <h1 class="text-xl font-semibold text-gray-900">Mi fold</h1>
            <a href="{{ route('apuestas.index') }}" class="text-sm text-gray-600 underline">Mis apuestas</a>
        </div>

        @if (session('aviso'))
            <p class="p-3 rounded-md bg-green-100 text-green-800 text-sm">{{ session('aviso') }}</p>
        @endif
        @if ($quitados)
            <p class="p-3 rounded-md bg-amber-100 text-amber-900 text-sm">Se quitó del fold porque ya empezó: {{ implode(', ', $quitados) }}.</p>
        @endif
        <x-input-error :messages="$errors->all()" />

        @if ($n === 0)
            <section class="bg-white rounded-xl shadow-sm p-4 text-sm text-gray-600">
                El fold está vacío. Entra a un partido y toca "Agregar al fold".
                <a href="{{ route('dashboard') }}" class="underline">Ver partidos</a>.
            </section>
        @else
            {{-- Formularios para quitar (los botones viven dentro de la lista, con form="...") --}}
            @foreach ($filas as $f)
                <form id="quitar-{{ $f['clave'] }}" method="POST" action="{{ route('apuestas.fold.quitar', $f['clave']) }}">@csrf @method('DELETE')</form>
            @endforeach

            <form method="POST" action="{{ route('apuestas.fold.anotar') }}" class="space-y-3"
                  x-data="{ modo: '{{ $modo }}', cuotas: {{ json_encode(collect($filas)->mapWithKeys(fn ($f) => [$f['clave'] => old('cuotas.'.$f['clave'], '')])) }},
                            get total() { const v = Object.values(this.cuotas).map(Number); return v.every(x => x > 1) ? v.reduce((a, b) => a * b, 1).toFixed(2) : null } }">
                @csrf

                <section class="bg-white rounded-xl shadow-sm divide-y divide-gray-100">
                    @foreach ($filas as $f)
                        <div class="p-3 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    @if ($f['partido'])
                                        <p class="text-xs text-gray-500">{{ $f['partido']->homeTeam->name }} vs {{ $f['partido']->awayTeam->name }} · {{ $f['partido']->kickoff_at->local()->translatedFormat('D j/n H:i') }}</p>
                                    @endif
                                    <p class="text-sm text-gray-900">{{ $f['texto'] }}</p>
                                    <p class="text-xs text-gray-500">
                                        @if ($f['nivel'])
                                            <x-nivel :nivel="$f['nivel']" class="!px-1.5 !py-0.5" /> {{ Porcentaje::texto($f['p']) }}
                                            @if ($f['nivel'] === Nivel::Baja) · solo para real @endif
                                        @else
                                            Sin pronóstico · solo para real
                                        @endif
                                    </p>
                                </div>
                                <button form="quitar-{{ $f['clave'] }}" class="shrink-0 text-xs text-red-700 underline">Quitar</button>
                            </div>
                            <div class="flex items-center gap-2">
                                <label for="cuota-{{ $f['clave'] }}" class="text-xs text-gray-600">Cuota Bet365</label>
                                <input id="cuota-{{ $f['clave'] }}" name="cuotas[{{ $f['clave'] }}]" type="number" step="0.01" min="1.01" inputmode="decimal" required
                                       x-model="cuotas['{{ $f['clave'] }}']" class="w-28 border-gray-300 rounded-md shadow-sm text-sm">
                            </div>
                        </div>
                    @endforeach
                </section>

                {{-- Dos datos en líneas separadas, que nunca se mezclan: lo que pagaría Bet365 (solo mide la ganancia) y lo que dice el sistema --}}
                <section class="bg-white rounded-xl shadow-sm p-4 space-y-2">
                    <p class="text-sm text-gray-700">Cuota total: <span class="text-lg font-bold text-gray-900 tabular-nums" x-text="total ?? '—'">—</span>
                        <span class="text-xs text-gray-500">(producto de las cuotas)</span></p>
                    <p class="text-sm text-gray-700">Probabilidad del sistema de acertar todas:
                        <span class="text-2xl font-bold text-gray-900 tabular-nums">{{ $todas === null ? 'sin dato' : Porcentaje::texto($todas) }}</span></p>
                    <p class="text-xs text-gray-500">
                        Cada selección que agregas baja la probabilidad de acertar todas.
                        {{ $todas === null ? 'Hay selecciones sin pronóstico.' : 'Es aproximada: supone que las selecciones no dependen unas de otras.' }}
                    </p>
                    <p class="text-xs text-gray-500">
                        En los exámenes (2024/25 y 2025/26) las combinadas ganaron menos de lo que decía este producto:
                        de 3, 28-29 % (decía 34 %); de 5, 12.5-13 % (decía 16.5 %); de 10, la mayoría de las temporadas
                        ninguna (decía 2.8 %). Unas 40 combinadas por examen: es un aviso, no una medida exacta.
                    </p>
                </section>

                <section class="bg-white rounded-xl shadow-sm p-4 space-y-3">
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        @foreach ([Bet::PRACTICA => 'Práctica', Bet::REAL => 'Real (registro)'] as $valor => $nombre)
                            <label class="flex items-center justify-center rounded-lg border p-2" :class="modo === '{{ $valor }}' ? 'border-gray-800 bg-gray-800 text-white' : 'border-gray-300'">
                                <input type="radio" name="modo" value="{{ $valor }}" x-model="modo" class="sr-only"> {{ $nombre }}
                            </label>
                        @endforeach
                    </div>

                    <div x-show="modo === 'practica'" @if ($modo !== 'practica') style="display: none" @endif class="space-y-2">
                        @if ($ajustes)
                            <div class="grid grid-cols-2 gap-2 text-sm">
                                @foreach (['1' => '1 unidad', '0.5' => 'Media unidad'] as $valor => $nombre)
                                    <label class="flex items-center gap-2 rounded-lg border border-gray-300 p-2">
                                        <input type="radio" name="unidades" value="{{ $valor }}" @checked(old('unidades', '1') === $valor)> {{ $nombre }} ({{ $dinero($unidad * (float) $valor) }})
                                    </label>
                                @endforeach
                            </div>
                            <p class="text-xs {{ $n > $ajustes->fold_max ? 'text-red-700 font-semibold' : 'text-gray-500' }}">
                                En práctica: hasta {{ $ajustes->fold_max }} selecciones, solo Media o más. Llevas {{ $n }}.
                            </p>
                        @else
                            <p class="text-xs text-red-700">Antes, guarda tus <a href="{{ route('apuestas.ajustes') }}" class="underline">ajustes de apuestas</a>.</p>
                        @endif
                    </div>

                    <div x-show="modo === 'real'" @if ($modo !== 'real') style="display: none" @endif class="space-y-1">
                        <x-input-label for="monto" value="Monto que apostaste ($)" />
                        <x-text-input id="monto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" :value="old('monto', $unidadReal)" class="w-full" />
                        @if ($n > $sinAviso)
                            <p class="text-xs text-amber-800">Fold de más de {{ $sinAviso }}: se anota igual y queda marcado.</p>
                        @endif
                    </div>

                    <x-primary-button>Anotar fold</x-primary-button>
                </section>
            </form>

            <form method="POST" action="{{ route('apuestas.fold.vaciar') }}" onsubmit="return confirm('¿Vaciar el fold?')">
                @csrf
                @method('DELETE')
                <button class="text-xs text-red-700 underline">Vaciar el fold</button>
            </form>
        @endif

        <form method="POST" action="{{ route('apuestas.fold.sin_pronostico') }}" class="bg-white rounded-xl shadow-sm p-4 space-y-2">
            @csrf
            <x-input-label for="descripcion" value="Agregar una selección sin pronóstico (solo para real)" />
            <div class="flex gap-2">
                <x-text-input id="descripcion" name="descripcion" maxlength="200" required class="flex-1" placeholder="Por ejemplo: Boca - River, gana Boca" />
                <x-secondary-button type="submit">Agregar</x-secondary-button>
            </div>
        </form>
    </div>
</x-app-layout>
