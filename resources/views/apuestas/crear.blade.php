@php
    use App\Apuestas\LineaLibre;
    use App\Futbol\Confianza\Nivel;

    $dinero = fn (?float $x) => $x === null ? '—' : '$'.number_format($x, 2);
    $nombres = collect(LineaLibre::DATOS)->map(fn ($d) => $d[0])->all();
    $niveles = collect(Nivel::cases())->mapWithKeys(fn (Nivel $n) => [$n->value => $n->nombre()])->all();
    $maximo = (int) config('apuestas.condiciones_max');
    // Al volver con errores, las condiciones que tenía; si no, una fila de goles con la línea más cercana al esperado
    $inicio = old('condiciones') ?? [['dato' => 'goles', 'lado' => 'mas', 'linea' => '1.5']];
@endphp

<x-app-layout>
    <div class="max-w-3xl mx-auto px-4 py-5 space-y-4"
         x-data="crearApuesta({{ json_encode(['tabla' => $tabla, 'guardadas' => $guardadas, 'nombres' => $nombres, 'niveles' => $niveles, 'inicio' => array_values($inicio), 'maximo' => $maximo]) }})">
        <a href="{{ route('partidos.show', $partido) }}" class="inline-flex items-center min-h-boton text-sm font-semibold text-secundario hover:text-texto">← Volver al partido</a>
        <div>
            <h1 class="text-2xl font-bold text-texto">Crear apuesta</h1>
            <p class="text-sm text-secundario">
                {{ $partido->homeTeam->name }} vs {{ $partido->awayTeam->name }} ·
                {{ ucfirst($partido->kickoff_at->local()->translatedFormat('l j \d\e F, H:i')) }}
            </p>
        </div>

        <x-input-error :messages="$errors->all()" />

        <p class="text-xs text-secundario">
            Totales del partido con la línea que tú elijas, como el "Crear apuesta" de Bet365. "Más de 6" = 7 o más;
            "Menos de 6" = 5 o menos. Las líneas sin nivel solo muestran lo que calcula el modelo: no están probadas.
        </p>

        <form method="POST" action="{{ route('apuestas.crear.guardar', $partido) }}" class="space-y-3">
            @csrf

            <section class="bg-tarjeta border border-borde rounded-tarjeta divide-y divide-borde" data-condiciones>
                <template x-for="(c, i) in condiciones" :key="c.id">
                    <div class="p-3 space-y-2" data-condicion>
                        <div class="flex flex-wrap items-center gap-2">
                            <select :name="`condiciones[${i}][dato]`" x-model="c.dato" class="flex-1 min-w-[9rem] text-sm" aria-label="Mercado">
                                @foreach ($nombres as $dato => $nombre)
                                    <option value="{{ $dato }}">{{ $nombre }}</option>
                                @endforeach
                            </select>
                            <div class="flex shrink-0 rounded-fila border border-borde overflow-hidden text-sm" role="group" aria-label="Más o Menos">
                                @foreach (LineaLibre::LADOS as $lado => $texto)
                                    <button type="button" @click="c.lado = '{{ $lado }}'" class="min-h-boton px-3"
                                            :class="c.lado === '{{ $lado }}' ? 'bg-acento text-fondo font-semibold' : 'text-secundario'">{{ $texto }}</button>
                                @endforeach
                            </div>
                            <input type="hidden" :name="`condiciones[${i}][lado]`" :value="c.lado">
                            <div class="flex shrink-0 items-center gap-1">
                                <button type="button" @click="mover(c, -0.5)" class="min-h-boton w-10 rounded-fila border border-borde text-texto" aria-label="Bajar la línea">−</button>
                                <input type="number" step="0.5" min="0" max="{{ LineaLibre::LINEA_MAXIMA }}" inputmode="decimal" required
                                       :name="`condiciones[${i}][linea]`" x-model="c.linea" class="w-20 text-sm text-center" aria-label="Línea">
                                <button type="button" @click="mover(c, 0.5)" class="min-h-boton w-10 rounded-fila border border-borde text-texto" aria-label="Subir la línea">+</button>
                            </div>
                            <button type="button" x-show="condiciones.length > 1" @click="quitar(i)" class="shrink-0 min-h-boton px-1 text-xs font-semibold text-peligro underline">Quitar</button>
                        </div>
                        {{-- Lo que dice el modelo de esa línea, al momento --}}
                        <p class="text-sm" data-dato-del-modelo>
                            <template x-if="dato(c)">
                                <span>
                                    <span class="text-secundario">Esperado <b class="text-texto tabular-nums" x-text="dato(c).esperado"></b>
                                        (<span x-text="dato(c).local"></span> – <span x-text="dato(c).visita"></span>) ·</span>
                                    <b class="text-texto tabular-nums" x-text="dato(c).p"></b>
                                    <span x-show="dato(c).nivel" class="text-acento font-semibold" x-text="'· ' + dato(c).nivel"></span>
                                    <span x-show="! dato(c).nivel" class="text-secundario">· sin nivel</span>
                                    <span class="text-secundario" x-text="'· ' + dato(c).rango"></span>
                                </span>
                            </template>
                            <span x-show="! dato(c)" class="text-ambar">Sin dato del modelo (en copas solo hay goles): se anota igual y lo marcas tú al terminar.</span>
                        </p>
                    </div>
                </template>
            </section>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <button type="button" @click="agregar()" x-show="condiciones.length < maximo" class="min-h-boton px-3 rounded-fila border border-acento text-acento text-sm font-semibold">+ Agregar condición</button>
                <p class="text-xs text-secundario" x-text="condiciones.length + ' de ' + maximo + ' condiciones'"></p>
            </div>

            <section class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-1">
                <p class="text-sm text-secundario">Probabilidad del sistema de que se cumplan todas:
                    <span class="text-2xl font-bold text-texto tabular-nums" x-text="todas() ?? 'sin dato'" data-todas></span></p>
                <p class="text-xs text-secundario">Aproximada: multiplica las condiciones como si no dependieran unas de otras (en un mismo partido sí dependen). Es una guía, no una medida.</p>
            </section>

            {{-- Anotarla sola: la cuota de Bet365 de toda la pata (solo para medir la ganancia) --}}
            <section class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-3" x-data="{ modo: '{{ old('modo', 'practica') }}' }">
                <h2 class="text-base font-semibold text-texto">Anotarla sola</h2>
                <div class="grid grid-cols-2 gap-2 text-sm">
                    @foreach (['practica' => 'Práctica', 'real' => 'Real (registro)'] as $valor => $nombre)
                        <label class="flex items-center justify-center rounded-fila border p-2 min-h-boton cursor-pointer" :class="modo === '{{ $valor }}' ? 'border-acento bg-acento text-fondo font-semibold' : 'border-borde'">
                            <input type="radio" name="modo" value="{{ $valor }}" x-model="modo" class="sr-only"> {{ $nombre }}
                        </label>
                    @endforeach
                </div>
                <div class="flex items-center gap-2">
                    <label for="cuota" class="text-sm text-secundario">Cuota Bet365 de la apuesta</label>
                    <input id="cuota" name="cuota" type="number" step="0.01" min="1.01" inputmode="decimal" value="{{ old('cuota') }}" class="w-28 text-sm">
                </div>
                @if ($ajustes)
                    <div x-show="modo === 'practica'" class="grid grid-cols-2 gap-2 text-sm">
                        @foreach (['1' => '1 unidad', '0.5' => 'Media unidad'] as $valor => $nombre)
                            <label class="flex items-center gap-2 rounded-fila border border-borde p-2">
                                <input type="radio" name="unidades" value="{{ $valor }}" @checked(old('unidades', '1') === (string) $valor)> {{ $nombre }} ({{ $dinero($unidad * (float) $valor) }})
                            </label>
                        @endforeach
                    </div>
                    <p x-show="modo === 'practica'" class="text-xs text-secundario">En práctica, las líneas sin nivel se anotan, pero la apuesta va en su propio grupo ("Con líneas libres") y no cuenta para el avance hacia dinero real.</p>
                    <div x-show="modo === 'real'" style="display: none" class="space-y-1">
                        <x-input-label for="monto" value="Monto que apostaste ($)" />
                        <x-text-input id="monto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" :value="old('monto', $unidadReal)" class="w-full" />
                    </div>
                    <button name="accion" value="anotar" class="min-h-boton w-full rounded-fila bg-acento text-fondo font-semibold text-sm">Anotar apuesta</button>
                @else
                    <p class="text-xs text-ambar">Para anotarla, antes guarda tus <a href="{{ route('apuestas.ajustes') }}" class="underline">ajustes de apuestas</a>.</p>
                @endif
            </section>

            <section class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-2">
                <h2 class="text-base font-semibold text-texto">O ponerla en Mi fold</h2>
                <p class="text-xs text-secundario">Va como una pata (este partido) con todas sus condiciones; su cuota la escribes en Mi fold.
                    Si el partido ya está en tu fold, las condiciones se suman a esa pata. Mi fold: {{ $enElFold }}.</p>
                <button name="accion" value="fold" formnovalidate class="min-h-boton w-full rounded-fila border border-acento text-acento font-semibold text-sm">Agregar a Mi fold</button>
            </section>
        </form>
    </div>
</x-app-layout>
