{{-- Bajas del partido: lo marcado (para todos) y el formulario del administrador (solo antes del inicio) --}}
@php
    $info = $d['bajas'] ?? [];
    $estado = $p->absences;
    $signo = fn (float $x) => ($x >= 0 ? '+' : '−').number_format(abs(100 * $x), 1).' %';
    $puestos = ['ataque' => 'Atacante o mediocampista', 'defensa' => 'Defensa o portero'];
@endphp

<x-tarjeta titulo="Bajas">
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
            @if ($bajas->isNotEmpty())
                <ul class="mt-3 divide-y divide-borde text-sm">
                    @foreach ($bajas as $b)
                        <li class="py-1 flex items-center justify-between gap-2">
                            <span>{{ $b->player_name }} <span class="text-xs text-secundario">({{ $b->team_id === $partido->home_team_id ? $local : $visita }} · {{ $puestos[$b->position] }}{{ $b->impact ? " · {$b->impact}" : '' }})</span></span>
                            <form method="POST" action="{{ route('partidos.bajas.destroy', [$partido, $b]) }}">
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
                    <form method="POST" action="{{ route('partidos.bajas.store', $partido) }}" class="mt-3 space-y-2 border-t border-borde pt-3">
                        @csrf
                        <input type="hidden" name="equipo" value="{{ $lado }}">
                        <p class="text-sm font-medium text-texto">Baja de {{ $equipo }}</p>
                        <input name="jugador" list="jugadores-{{ $lado }}" required placeholder="Nombre del jugador"
                               class="w-full text-sm">
                        <datalist id="jugadores-{{ $lado }}">
                            @foreach ($jugadores[$lado] ?? [] as $nombre => $j)
                                <option value="{{ $nombre }}">{{ number_format(100 * $j['parte'], 1) }} % de G+A ({{ $j['goles'] }} G, {{ $j['asistencias'] }} A)</option>
                            @endforeach
                        </datalist>
                        <div class="flex gap-2">
                            <select name="puesto" class="flex-1 min-w-0 text-sm">
                                @foreach ($puestos as $valor => $texto)
                                    <option value="{{ $valor }}">{{ $texto }}</option>
                                @endforeach
                            </select>
                            <select name="impacto" class="flex-1 min-w-0 text-sm">
                                <option value="">Por su parte (goleadores)</option>
                                <option value="bajo">Impacto bajo</option>
                                <option value="medio">Impacto medio</option>
                                <option value="alto">Impacto alto</option>
                            </select>
                        </div>
                        <x-primary-button>Marcar baja</x-primary-button>
                    </form>
                @endforeach

                <p class="mt-2 text-xs text-apagado">
                    Atacante de la tabla de goleadores: cuenta su parte de goles + asistencias (deja "Por su parte").
                    Defensa o portero, o atacante fuera de la tabla: elige el impacto. Medio o alto, o 15 % o más de G+A con al menos {{ config('modelo.bajas.clave_minimo_ga') }} G+A, es baja clave.
                    El pronóstico se recalcula al guardar.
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
