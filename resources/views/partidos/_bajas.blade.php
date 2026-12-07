{{-- Bajas del partido: lo marcado (para todos) y el formulario del administrador (solo antes del inicio) --}}
@php
    $info = $d['bajas'] ?? [];
    $estado = $p->absences;
    $signo = fn (float $x) => ($x >= 0 ? '+' : '−').number_format(abs(100 * $x), 1).' %';
    $puestos = ['ataque' => 'Atacante o mediocampista', 'defensa' => 'Defensa o portero'];
@endphp

<x-tarjeta titulo="Bajas" id="bajas" class="scroll-mt-28">
    {{-- Lo que pasó al guardar o quitar, aquí mismo (la página vuelve a esta tarjeta) --}}
    @if (session('aviso_bajas'))
        <p class="mb-3 p-2 rounded-fila bg-acento/[.14] text-acento text-sm" data-aviso-bajas>{{ session('aviso_bajas') }}</p>
    @endif
    @if ($errors->hasAny(['jugador', 'impacto', 'bajas', 'puesto', 'equipo']))
        <p class="mb-3 p-2 rounded-fila bg-peligro/10 text-peligro text-sm" data-error-bajas>
            {{ $errors->first('jugador') ?: $errors->first('impacto') ?: $errors->first('bajas') ?: $errors->first('puesto') ?: $errors->first('equipo') }}
            No se guardó nada: las bajas de antes siguen igual.
        </p>
    @endif
    @include('partidos._chips_de_bajas', ['chips' => $chipsDeBajas, 'clase' => 'mb-3'])
    @foreach (collect($chipsDeBajas)->where('fuera', true) as $c)
        <p class="mb-2 p-2 rounded-fila bg-ambar/10 text-ambar text-xs">⚠️ {{ $c['nombre'] }} ya no está en la plantilla de su equipo (¿se fue en el mercado?). {{ $c['marca'] === 'baja' ? 'La baja sigue contando: revísala.' : 'Revisa la duda.' }}</p>
    @endforeach
    @if ($estado === 'con_bajas' && ! empty($info['jugadores']))
        <ul class="space-y-1 text-sm">
            @foreach ($info['jugadores'] as $j)
                <li class="flex justify-between gap-2">
                    <span class="min-w-0">
                        {{ $j['nombre'] }} <span class="text-xs text-secundario">({{ $lados[$j['lado']] }})</span>
                        @if ($j['clave'])<span class="ml-1 rounded bg-ambar/15 px-1 text-[11px] font-semibold text-ambar">CLAVE</span>@endif
                    </span>
                    <span class="text-xs text-secundario text-right whitespace-nowrap">
                        @if ($j['puesto'] === 'defensa')
                            recibe {{ $signo($j['efecto']) }} (impacto {{ $j['impacto'] }})
                        @elseif ($j['impacto'])
                            ataque {{ $signo($j['efecto']) }} (impacto {{ $j['impacto'] }})
                        @else
                            ataque {{ $signo($j['efecto']) }} ({{ number_format(100 * ($j['parte'] ?? 0), 1) }} % de G+A)
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 text-sm text-secundario tabular-nums">
            Goles esperados: {{ $local }} {{ number_format($info['esperados_sin'][0], 2) }} → {{ number_format($p->expected_home, 2) }} ·
            {{ $visita }} {{ number_format($info['esperados_sin'][1], 2) }} → {{ number_format($p->expected_away, 2) }}
        </p>
        @if (! empty($info['clave']))
            <p class="mt-2 p-3 rounded-fila bg-ambar/10 text-ambar text-sm">Baja clave: la confianza de todas las opciones del partido baja un nivel.</p>
        @endif
        <p class="mt-2 text-xs text-apagado">Córners, tarjetas y remates no cambian. Los jugadores de baja salen del goleador y su parte se reparte entre los demás.</p>
    @elseif ($estado === 'revisadas')
        <p class="p-3 rounded-fila bg-acento/[.14] text-acento text-sm">Bajas revisadas: sin novedades.</p>
    @elseif (in_array('lesionados', $p->missing ?? [], true))
        <p class="p-3 rounded-fila bg-ambar/10 text-ambar text-sm font-medium">Sin datos de bajas: revisa Sofascore antes de apostar.</p>
    @endif

    @if (auth()->user()->esAdmin())
        @if (! $porJugar)
            <p class="mt-2 text-xs text-apagado">El partido ya empezó: las bajas no se pueden cambiar (el pronóstico quedó fijo).</p>
        @else
            @if ($bajas->isNotEmpty() || $dudas->isNotEmpty())
                <ul class="mt-3 divide-y divide-borde text-sm">
                    @foreach ($bajas as $b)
                        <li class="py-1 flex items-center justify-between gap-2">
                            <span>❌ {{ $b->player_name }} <span class="text-xs text-secundario">({{ $b->team_id === $partido->home_team_id ? $local : $visita }} · {{ $puestos[$b->position] }}{{ $b->impact ? " · {$b->impact}" : '' }})</span></span>
                            <form method="POST" action="{{ route('partidos.bajas.destroy', [$partido, $b]) }}"
                                  onsubmit="return confirm(@js("¿Quitar la baja de {$b->player_name}? El pronóstico se recalcula."))">
                                @csrf
                                @method('DELETE')
                                <button class="min-h-boton px-2 text-xs font-semibold text-peligro underline" aria-label="Quitar la baja de {{ $b->player_name }}">Quitar</button>
                            </form>
                        </li>
                    @endforeach
                    @foreach ($dudas as $duda)
                        <li class="py-1 flex items-center justify-between gap-2">
                            <span>⚠️ {{ $duda->player_name }} <span class="text-xs text-secundario">({{ $duda->team_id === $partido->home_team_id ? $local : $visita }} · en duda, no cambia el pronóstico)</span></span>
                            <form method="POST" action="{{ route('partidos.dudas.destroy', [$partido, $duda]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="min-h-boton px-2 text-xs font-semibold text-peligro underline">Quitar</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif

            {{-- El formulario va plegado: en el celular no tapa la confianza por mercado --}}
            <details class="mt-3 border-t border-borde pt-1" @if ($errors->any()) open @endif>
                <summary class="flex items-center min-h-boton cursor-pointer text-sm font-semibold text-acento">Marcar una baja</summary>
                @foreach (['local' => $local, 'visita' => $visita] as $lado => $equipo)
                    @php
                        $plantilla = $plantillas[$lado] ?? [];
                        $sugerencia = session('sugerencia');
                        $esteLado = old('equipo') === $lado;
                    @endphp
                    <form method="POST" action="{{ route('partidos.bajas.store', $partido) }}" class="mt-3 space-y-2 border-t border-borde pt-3"
                          x-data="buscadorDeJugadores({{ json_encode(['plantilla' => $plantilla, 'nombre' => $esteLado ? old('jugador', '') : '', 'puesto' => $esteLado ? old('puesto', 'ataque') : 'ataque']) }})"
                          data-baja="{{ $lado }}">
                        @csrf
                        <input type="hidden" name="equipo" value="{{ $lado }}">
                        <p class="text-sm font-medium text-texto">Baja de {{ $equipo }}</p>

                        @if ($plantilla)
                            {{-- Buscador con la plantilla: "kan" → "Harry Kane · DEL" --}}
                            <div class="relative">
                                <input name="jugador" x-model="q" @input="id = null; abierto = true" @focus="abierto = true" @keydown.escape="abierto = false"
                                       required autocomplete="off" placeholder="Busca al jugador (por ejemplo: kan)" class="w-full text-sm" aria-label="Jugador de {{ $equipo }}">
                                <input type="hidden" name="jugador_id" :value="id">
                                <ul x-show="abierto && resultados().length" @click.outside="abierto = false" style="display: none"
                                    class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-fila border border-borde bg-menu shadow-lg" data-resultados>
                                    <template x-for="j in resultados()" :key="j.id">
                                        <li>
                                            <button type="button" @click="elegir(j)" class="flex w-full min-h-boton items-center justify-between gap-2 px-3 text-left text-sm hover:bg-fila">
                                                <span class="min-w-0 truncate text-texto" x-text="j.nombre + (j.pos ? ' · ' + j.pos : '')"></span>
                                                <span class="shrink-0 text-xs text-secundario" x-text="parte(j)"></span>
                                            </button>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                            <p x-show="elegido()" class="text-xs text-secundario" style="display: none" data-elegido>
                                <span x-text="elegido() ? elegido().nombre + (elegido().pos ? ' · ' + elegido().pos : '') : ''"></span>
                                <span x-show="elegido() && elegido().parte !== null" class="text-acento" x-text="elegido() ? ' · ' + parte(elegido()) : ''"></span>
                                <span x-show="elegido() && elegido().parte === null"> · no está en la tabla de goleadores: elige el impacto</span>
                            </p>

                            <button type="button" @click="plantillaAbierta = ! plantillaAbierta" class="min-h-boton text-xs font-semibold text-acento underline"
                                    x-text="plantillaAbierta ? 'Ocultar plantilla' : 'Ver plantilla ({{ count($plantilla) }})'"></button>
                            <div x-show="plantillaAbierta" style="display: none" class="space-y-1" data-plantilla>
                                @foreach (\App\Models\SquadPlayer::POSICIONES + ['' => 'Sin posición'] as $pos => $titulo)
                                    @php($dePos = array_values(array_filter($plantilla, fn ($j) => (string) $j['pos'] === (string) $pos)))
                                    @if ($dePos)
                                        <details class="rounded-fila bg-fila/60" @if ($pos !== 'POR') open @endif>
                                            <summary class="flex min-h-boton cursor-pointer items-center px-3 text-xs font-semibold uppercase tracking-wide text-secundario">{{ $pos ?: '—' }} · {{ $titulo }} ({{ count($dePos) }})</summary>
                                            <ul class="grid grid-cols-[repeat(auto-fill,minmax(14rem,1fr))] gap-x-2 px-1 pb-1">
                                                @foreach ($dePos as $j)
                                                    <li>
                                                        <button type="button" @click="elegir(@js($j))" class="flex w-full min-h-boton items-center justify-between gap-2 rounded-fila px-2 text-left text-sm hover:bg-fila"
                                                                :class="id === {{ $j['id'] }} ? 'text-acento font-semibold' : 'text-texto'">
                                                            <span class="min-w-0 truncate">{{ $j['numero'] ? $j['numero'].' · ' : '' }}{{ $j['nombre'] }}</span>
                                                            @if ($j['parte'] !== null)
                                                                <span class="shrink-0 text-xs text-secundario">{{ number_format(100 * $j['parte'], 1) }} % G+A</span>
                                                            @endif
                                                        </button>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif
                                @endforeach
                            </div>
                        @else
                            {{-- Sin plantilla: el campo de texto de siempre, con los nombres de la tabla de goleadores --}}
                            <input name="jugador" x-model="q" list="jugadores-{{ $lado }}" required placeholder="Nombre del jugador" class="w-full text-sm">
                            <datalist id="jugadores-{{ $lado }}">
                                @foreach ($jugadores[$lado] ?? [] as $nombre => $j)
                                    <option value="{{ $nombre }}">{{ number_format(100 * $j['parte'], 1) }} % de G+A ({{ $j['goles'] }} G, {{ $j['asistencias'] }} A)</option>
                                @endforeach
                            </datalist>
                        @endif

                        {{-- El nombre escrito no está en la tabla de goleadores: el administrador elige --}}
                        @if ($sugerencia && $sugerencia['lado'] === $lado)
                            <div class="p-3 rounded-fila bg-ambar/10 text-sm space-y-2" data-sugerencia>
                                <p class="text-ambar">"{{ $sugerencia['escrito'] }}" no está en la tabla de goleadores.@if ($sugerencia['nombre']) ¿Quisiste decir <b>{{ $sugerencia['nombre'] }}</b>?@endif</p>
                                <div class="flex flex-wrap gap-2">
                                    @if ($sugerencia['nombre'])
                                        <button name="usar" value="{{ $sugerencia['nombre'] }}" class="min-h-boton rounded-fila border border-acento px-3 text-sm font-semibold text-acento">Usar {{ $sugerencia['nombre'] }}</button>
                                    @endif
                                    <button name="confirmar" value="1" class="min-h-boton rounded-fila border border-borde px-3 text-sm text-texto">Guardar "{{ $sugerencia['escrito'] }}" así</button>
                                </div>
                            </div>
                        @endif

                        <div class="flex gap-2">
                            <select name="puesto" x-model="puesto" class="flex-1 min-w-0 text-sm" aria-label="Tipo">
                                @foreach ($puestos as $valor => $texto)
                                    <option value="{{ $valor }}">{{ $texto }}</option>
                                @endforeach
                            </select>
                            <select name="impacto" class="flex-1 min-w-0 text-sm" aria-label="Impacto">
                                <option value="">Por su parte (goleadores)</option>
                                @foreach (['bajo', 'medio', 'alto'] as $i)
                                    <option value="{{ $i }}" @selected($esteLado && old('impacto') === $i)>Impacto {{ $i }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <x-primary-button name="marca" value="baja">Marcar baja ❌</x-primary-button>
                            <button name="marca" value="duda" class="inline-flex items-center min-h-boton rounded-fila border border-ambar/60 px-4 text-sm font-semibold text-ambar hover:bg-ambar/10">Duda ⚠️</button>
                        </div>
                    </form>
                @endforeach

                <p class="mt-2 text-xs text-apagado">
                    Atacante de la tabla de goleadores: cuenta su parte de goles + asistencias (deja "Por su parte").
                    Defensa o portero, o atacante fuera de la tabla: elige el impacto. Medio o alto, o 15 % o más de G+A con al menos {{ config('modelo.bajas.clave_minimo_ga') }} G+A, es baja clave.
                    El pronóstico se recalcula al guardar. "Duda" solo se muestra: no entra al cálculo.
                </p>
            </details>

            @if ($estado === 'sin_revisar')
                <form method="POST" action="{{ route('partidos.bajas.revisadas', $partido) }}" class="mt-3">
                    @csrf
                    <x-secondary-button type="submit">Bajas revisadas, sin novedades</x-secondary-button>
                </form>
            @endif
        @endif
    @endif
</x-tarjeta>
