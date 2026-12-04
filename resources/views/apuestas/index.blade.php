@php
    use App\Futbol\Confianza\Nivel;
    use App\Models\Bet;
    use App\Services\Presentacion\NombreDeOpcion;

    $dinero = fn (float $x) => ($x < 0 ? '−' : '').'$'.number_format(abs($x), 2);
    $conSigno = fn (float $x) => ($x > 0 ? '+' : '').$dinero($x);
    $num = fn (float $x) => rtrim(rtrim(number_format($x, 2), '0'), '.');
    $chip = fn (bool $activo) => 'px-3 py-1.5 rounded-full whitespace-nowrap shadow-sm '.($activo ? 'bg-gray-800 text-white' : 'bg-white text-gray-600');
    $estado = [
        'pendiente' => ['Pendiente', 'bg-gray-100 text-gray-700'],
        'ganada' => ['Ganada', 'bg-emerald-100 text-emerald-800'],
        'perdida' => ['Perdida', 'bg-red-100 text-red-800'],
        'anulada' => ['Anulada', 'bg-gray-100 text-gray-600'],
    ];
    $marca = ['ganada' => ['✓', 'text-emerald-700'], 'perdida' => ['✗', 'text-red-700'], 'anulada' => ['—', 'text-gray-500']];
    $nombresTotales = ['todas' => null, 'dentro' => 'Dentro del sistema', 'fuera' => 'Fuera del sistema (alguna Baja o sin pronóstico)'];
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <div class="flex items-baseline justify-between gap-2">
            <h1 class="text-xl font-semibold text-gray-900">Mis apuestas</h1>
            <div class="flex gap-3 text-sm">
                <a href="{{ route('apuestas.automatica') }}" class="text-gray-600 underline">Práctica automática</a>
                <a href="{{ route('apuestas.ajustes') }}" class="text-gray-600 underline">Ajustes</a>
            </div>
        </div>

        @if (session('aviso'))
            <p class="p-3 rounded-md bg-green-100 text-green-800 text-sm">{{ session('aviso') }}</p>
        @endif
        <x-input-error :messages="$errors->all()" />

        <div class="flex gap-2 text-sm">
            <a href="{{ route('apuestas.index', ['modo' => Bet::PRACTICA]) }}" class="{{ $chip($modo === Bet::PRACTICA) }}">Práctica</a>
            <a href="{{ route('apuestas.index', ['modo' => Bet::REAL]) }}" class="{{ $chip($modo === Bet::REAL) }}">Real (registro)</a>
        </div>

        <p class="text-xs text-gray-500">
            @if ($modo === Bet::PRACTICA)
                Sin dinero: sirve para medir si el sistema gana. Para anotar, entra a un partido y toca "Anotar apuesta".
            @else
                Lo que de verdad apostaste en Bet365. No cuenta para decidir si el sistema sirve.
                <a href="{{ route('apuestas.manual') }}" class="underline">Anotar una sin pronóstico</a>.
            @endif
        </p>

        @foreach ($totales as $clave => $t)
            <section class="bg-white rounded-xl shadow-sm p-4">
                @if ($nombresTotales[$clave])
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2">{{ $nombresTotales[$clave] }}</h3>
                @endif
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div><p class="text-xs text-gray-500">Apostado</p><p class="font-semibold tabular-nums">{{ $dinero($t['apostado']) }}</p></div>
                    <div><p class="text-xs text-gray-500">Te pagaron</p><p class="font-semibold tabular-nums">{{ $dinero($t['cobrado']) }}</p></div>
                    <div><p class="text-xs text-gray-500">Saldo</p>
                        <p class="text-lg font-bold tabular-nums {{ $t['saldo'] > 0 ? 'text-emerald-700' : ($t['saldo'] < 0 ? 'text-red-700' : 'text-gray-900') }}">{{ $conSigno($t['saldo']) }}</p></div>
                </div>
                <p class="mt-2 text-xs text-gray-500 text-center">
                    {{ $t['apuestas'] }} {{ $t['apuestas'] === 1 ? 'apuesta liquidada' : 'apuestas liquidadas' }}
                    @if ($clave === 'todas' && $pendientes->isNotEmpty())
                        · {{ $dinero($enJuego) }} en juego en {{ $pendientes->count() }} pendientes
                    @endif
                </p>
            </section>
        @endforeach

        @foreach (['Pendientes' => $pendientes, 'Liquidadas' => $liquidadas] as $titulo => $lista)
            <h2 class="pt-2 text-sm font-semibold uppercase tracking-wide text-gray-500">{{ $titulo }}</h2>
            @forelse ($lista as $b)
                <article class="bg-white rounded-xl shadow-sm p-4 space-y-2">
                    <div class="flex items-center justify-between gap-2 text-xs text-gray-500">
                        <span>{{ ucfirst($b->placed_at->local()->translatedFormat('D j/n, H:i')) }}{{ $b->selections->count() > 1 ? ' · Fold de '.$b->selections->count() : '' }}</span>
                        <span class="rounded-md px-2 py-0.5 font-semibold {{ $estado[$b->status][1] }}">{{ $estado[$b->status][0] }}</span>
                    </div>

                    @foreach ($b->selections as $s)
                        <div class="flex items-start gap-2 text-sm">
                            <span class="w-4 shrink-0 font-bold {{ $marca[$s->outcome][1] ?? 'text-gray-300' }}">{{ $marca[$s->outcome][0] ?? '•' }}</span>
                            <div class="min-w-0 flex-1">
                                @if ($s->fixture)
                                    <p class="text-xs text-gray-500">{{ $s->fixture->homeTeam->name }} vs {{ $s->fixture->awayTeam->name }}</p>
                                    <p class="text-gray-900">{{ NombreDeOpcion::texto($s->market, $s->selection, $s->fixture->homeTeam->name, $s->fixture->awayTeam->name) }}</p>
                                @else
                                    <p class="text-gray-900">{{ $s->description }}</p>
                                @endif
                                <p class="text-xs text-gray-500">
                                    @if ($s->confidence)
                                        <x-nivel :nivel="Nivel::from($s->confidence)" class="!px-1.5 !py-0.5" />
                                        {{ \App\Services\Presentacion\Porcentaje::texto($s->probability) }} ·
                                    @else
                                        Sin pronóstico ·
                                    @endif
                                    cuota {{ $num($s->odd) }}{{ $s->manual ? ' · marcada a mano' : '' }}
                                </p>
                                @if (isset($aMano[$s->id]))
                                    <form method="POST" action="{{ route('apuestas.marcar', $s) }}" class="mt-2 flex gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <span class="text-xs text-gray-600 self-center">¿Cómo terminó?</span>
                                        @foreach (['ganada' => 'Ganó', 'perdida' => 'Perdió', 'anulada' => 'Anulada'] as $valor => $texto)
                                            <button name="resultado" value="{{ $valor }}" class="rounded-md border border-gray-300 px-2 py-1 text-xs">{{ $texto }}</button>
                                        @endforeach
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach

                    <div class="flex items-center justify-between gap-2 border-t border-gray-100 pt-2 text-sm">
                        <span class="text-gray-600">
                            {{ $modo === Bet::PRACTICA ? $num($b->units).' u · ' : '' }}{{ $dinero($b->stake) }} · cuota {{ $num($b->odd) }}
                        </span>
                        <span class="font-semibold tabular-nums">
                            @if ($b->status === 'pendiente')
                                <span class="text-gray-500 font-normal">cobrarías {{ $dinero($b->stake * $b->odd) }}</span>
                            @else
                                <span class="{{ $b->profit > 0 ? 'text-emerald-700' : ($b->profit < 0 ? 'text-red-700' : 'text-gray-700') }}">{{ $conSigno($b->profit) }}</span>
                            @endif
                        </span>
                    </div>

                    @if ($b->warnings)
                        <div class="flex flex-wrap gap-1">
                            @foreach ($b->warnings as $a)
                                <span class="rounded-md bg-amber-100 px-2 py-0.5 text-xs text-amber-900">{{ config("apuestas.avisos.{$a}", $a) }}</span>
                            @endforeach
                        </div>
                    @endif

                    @if (isset($borrables[$b->id]))
                        <form method="POST" action="{{ route('apuestas.borrar', $b) }}" onsubmit="return confirm('¿Borrar esta apuesta?')">
                            @csrf
                            @method('DELETE')
                            <button class="text-xs text-red-700 underline">Borrar (aún no empieza)</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="text-sm text-gray-500">{{ $titulo === 'Pendientes' ? 'No hay apuestas pendientes.' : 'Aún no hay apuestas liquidadas.' }}</p>
            @endforelse
        @endforeach

        {{ $liquidadas->links() }}
    </div>
</x-app-layout>
