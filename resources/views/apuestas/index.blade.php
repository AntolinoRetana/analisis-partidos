@php
    use App\Futbol\Confianza\Nivel;
    use App\Models\Bet;
    use App\Services\Presentacion\NombreDeOpcion;

    $dinero = fn (float $x) => ($x < 0 ? '−' : '').'$'.number_format(abs($x), 2);
    $conSigno = fn (float $x) => ($x > 0 ? '+' : '').$dinero($x);
    $num = fn (float $x) => rtrim(rtrim(number_format($x, 2), '0'), '.');
    $chip = fn (bool $activo) => 'inline-flex items-center min-h-boton px-4 rounded-full border text-sm font-semibold whitespace-nowrap '.($activo ? 'bg-acento/[.14] border-acento/50 text-acento' : 'bg-tarjeta border-borde text-secundario hover:text-texto');
    $estado = [
        'pendiente' => ['Pendiente', 'bg-nivel-baja-fondo text-secundario'],
        'ganada' => ['Ganada', 'bg-acento/[.14] text-acento'],
        'perdida' => ['Perdida', 'bg-ambar/15 text-ambar'],
        'anulada' => ['Anulada', 'bg-nivel-baja-fondo text-secundario'],
    ];
    $marca = ['ganada' => ['✓', 'text-acento'], 'perdida' => ['✗', 'text-ambar'], 'anulada' => ['—', 'text-secundario']];
    $nombresTotales = ['todas' => null, 'dentro' => 'Dentro del sistema', 'fuera' => 'Fuera del sistema (alguna Baja o sin pronóstico)'];
@endphp

<x-app-layout>
    <div class="max-w-3xl mx-auto px-4 py-5 space-y-4">
        @include('apuestas._menu')
        <h1 class="text-2xl font-bold text-texto">Mis apuestas</h1>

        @if (session('aviso'))
            <p class="p-3 rounded-fila bg-acento/[.14] border border-acento/50 text-acento text-sm">{{ session('aviso') }}</p>
        @endif
        <x-input-error :messages="$errors->all()" />

        <div class="flex gap-2 text-sm">
            <a href="{{ route('apuestas.index', ['modo' => Bet::PRACTICA]) }}" class="{{ $chip($modo === Bet::PRACTICA) }}">Práctica</a>
            <a href="{{ route('apuestas.index', ['modo' => Bet::REAL]) }}" class="{{ $chip($modo === Bet::REAL) }}">Real (registro)</a>
        </div>

        <p class="text-xs text-secundario">
            @if ($modo === Bet::PRACTICA)
                Sin dinero: sirve para medir si el sistema gana. Para anotar, entra a un partido y toca "Anotar apuesta".
            @else
                Lo que de verdad apostaste en Bet365. No cuenta para decidir si el sistema sirve.
                <a href="{{ route('apuestas.manual') }}" class="underline">Anotar una sin pronóstico</a>.
            @endif
        </p>

        @foreach ($totales as $clave => $t)
            <section class="bg-tarjeta border border-borde rounded-tarjeta p-4">
                @if ($nombresTotales[$clave])
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-secundario mb-2">{{ $nombresTotales[$clave] }}</h3>
                @endif
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div><p class="text-xs text-secundario">Apostado</p><p class="font-semibold tabular-nums">{{ $dinero($t['apostado']) }}</p></div>
                    <div><p class="text-xs text-secundario">Te pagaron</p><p class="font-semibold tabular-nums">{{ $dinero($t['cobrado']) }}</p></div>
                    <div><p class="text-xs text-secundario">Saldo</p>
                        <p class="text-lg font-bold tabular-nums {{ $t['saldo'] > 0 ? 'text-acento' : ($t['saldo'] < 0 ? 'text-ambar' : 'text-texto') }}">{{ $conSigno($t['saldo']) }}</p></div>
                </div>
                <p class="mt-2 text-xs text-secundario text-center">
                    {{ $t['apuestas'] }} {{ $t['apuestas'] === 1 ? 'apuesta liquidada' : 'apuestas liquidadas' }}
                    @if ($clave === 'todas' && $pendientes->isNotEmpty())
                        · {{ $dinero($enJuego) }} en juego en {{ $pendientes->count() }} pendientes
                    @endif
                </p>
            </section>
        @endforeach

        @foreach (['Pendientes' => $pendientes, 'Liquidadas' => $liquidadas] as $titulo => $lista)
            <h2 class="pt-2 text-sm font-semibold uppercase tracking-wide text-secundario">{{ $titulo }}</h2>
            @forelse ($lista as $b)
                <article class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-2">
                    <div class="flex items-center justify-between gap-2 text-xs text-secundario">
                        <span>{{ ucfirst($b->placed_at->local()->translatedFormat('D j/n, H:i')) }}{{ $b->legs->count() > 1 ? ' · Fold de '.$b->legs->count() : '' }}</span>
                        <span class="rounded-fila px-2 py-0.5 font-semibold {{ $estado[$b->status][1] }}">{{ $estado[$b->status][0] }}</span>
                    </div>

                    @foreach ($b->legs as $leg)
                        @php($varias = $leg->conditions->count() > 1)
                        <div class="{{ $b->legs->count() > 1 || $varias ? 'rounded-fila bg-fila/60 p-2 space-y-1' : '' }}" data-pata>
                            @if ($leg->fixture)
                                <p class="flex items-center justify-between gap-2 text-xs text-secundario">
                                    <span>
                                        @if ($b->legs->count() > 1 || $varias)<span class="font-bold {{ $marca[$leg->outcome][1] ?? 'text-secundario' }}">{{ $marca[$leg->outcome][0] ?? '•' }}</span>@endif
                                        {{ $leg->fixture->homeTeam->name }} vs {{ $leg->fixture->awayTeam->name }}
                                        @if ($leg->fixture->home_goals !== null && in_array($leg->fixture->status, \App\Models\Fixture::TERMINADO, true)) · {{ $leg->fixture->home_goals }}-{{ $leg->fixture->away_goals }} @endif
                                        @if ($varias) · Crear apuesta ({{ $leg->conditions->count() }}) @endif
                                    </span>
                                    @if ($b->legs->count() > 1 || $varias)
                                        <span class="shrink-0 tabular-nums">cuota {{ $num($leg->odd) }}{{ $leg->settled_odd ? ' · pagó '.$num($leg->settled_odd) : '' }}{{ $leg->manual ? ' · marcada a mano' : '' }}</span>
                                    @endif
                                </p>
                            @endif
                            @foreach ($leg->conditions as $s)
                                @include('apuestas._condicion', ['s' => $s, 'conCuota' => ! ($b->legs->count() > 1 || $varias)])
                            @endforeach
                            @if (isset($patasAMano[$leg->id]))
                                <form method="POST" action="{{ route('apuestas.pata', $leg) }}" class="mt-2 space-y-2" x-data="{ gano: false }">
                                    @csrf
                                    @method('PATCH')
                                    <p class="text-xs text-ambar">Una condición se anuló y las demás ganaron: Bet365 recalcula la cuota de esta pata. ¿Cómo quedó?</p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" @click="gano = true" class="min-h-boton rounded-fila border border-borde px-3 text-sm font-semibold text-texto">Ganó</button>
                                        <button name="resultado" value="perdida" class="min-h-boton rounded-fila border border-borde px-3 text-sm font-semibold text-texto">Perdió</button>
                                        <button name="resultado" value="anulada" class="min-h-boton rounded-fila border border-borde px-3 text-sm font-semibold text-texto">Anulada</button>
                                    </div>
                                    <div x-show="gano" style="display: none" class="flex items-center gap-2">
                                        <label for="cuota-pata-{{ $leg->id }}" class="text-xs text-secundario">Cuota que pagó</label>
                                        <input id="cuota-pata-{{ $leg->id }}" name="cuota" type="number" step="0.01" min="1.01" inputmode="decimal" class="w-24 flex-1 min-w-0 text-sm">
                                        <button name="resultado" value="ganada" class="shrink-0 min-h-boton rounded-fila bg-acento px-3 text-sm font-semibold text-fondo">Guardar</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endforeach

                    <div class="flex items-center justify-between gap-2 border-t border-borde pt-2 text-sm">
                        <span class="text-secundario">
                            {{ $modo === Bet::PRACTICA ? $num($b->units).' u · ' : '' }}{{ $dinero($b->stake) }} · cuota {{ $num($b->odd) }}
                        </span>
                        <span class="font-semibold tabular-nums">
                            @if ($b->status === 'pendiente')
                                <span class="text-secundario font-normal">cobrarías {{ $dinero($b->stake * $b->odd) }}</span>
                            @else
                                <span class="{{ $b->profit > 0 ? 'text-acento' : ($b->profit < 0 ? 'text-ambar' : 'text-secundario') }}">{{ $conSigno($b->profit) }}</span>
                            @endif
                        </span>
                    </div>

                    @if ($b->warnings)
                        <div class="flex flex-wrap gap-1">
                            @foreach ($b->warnings as $a)
                                <span class="rounded-fila bg-ambar/10 px-2 py-0.5 text-xs text-ambar">{{ config("apuestas.avisos.{$a}", $a) }}</span>
                            @endforeach
                        </div>
                    @endif

                    @if (isset($borrables[$b->id]))
                        <form method="POST" action="{{ route('apuestas.borrar', $b) }}" onsubmit="return confirm('¿Borrar esta apuesta?')">
                            @csrf
                            @method('DELETE')
                            <button class="min-h-boton px-1 text-xs font-semibold text-peligro underline">Borrar (aún no empieza)</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="text-sm text-secundario">{{ $titulo === 'Pendientes' ? 'No hay apuestas pendientes.' : 'Aún no hay apuestas liquidadas.' }}</p>
            @endforelse
        @endforeach

        {{ $liquidadas->links() }}
    </div>
</x-app-layout>
