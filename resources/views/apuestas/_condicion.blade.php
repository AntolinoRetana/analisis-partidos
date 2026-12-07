{{-- Una condición de una pata: resultado, texto, nivel o "sin nivel", número real y lo que se puede marcar a mano --}}
@php
    use App\Apuestas\LineaLibre;
    use App\Apuestas\LiquidadorDeApuestas;
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\NombreDeOpcion;
    use App\Services\Presentacion\Porcentaje;

    $marcas = ['ganada' => ['✓', 'text-acento'], 'perdida' => ['✗', 'text-ambar'], 'anulada' => ['—', 'text-secundario']];
    $numero = fn (float $x) => rtrim(rtrim(number_format($x, 2), '0'), '.');
    $texto = match (true) {
        // Las de Crear apuesta, cortas: "Goles: Más de 1.5"
        $s->dato !== null => LineaLibre::texto($s->dato, $s->side, $s->line),
        $s->fixture !== null => NombreDeOpcion::texto($s->market, $s->selection, $s->fixture->homeTeam->name, $s->fixture->awayTeam->name),
        default => $s->description,
    };
@endphp
<div class="flex items-start gap-2 text-sm" data-condicion>
    <span class="w-4 shrink-0 font-bold {{ $marcas[$s->outcome][1] ?? 'text-secundario' }}">{{ $marcas[$s->outcome][0] ?? '•' }}</span>
    <div class="min-w-0 flex-1">
        @if ($s->fixture && ! ($s->leg?->fixture_id))
            <p class="text-xs text-secundario">{{ $s->fixture->homeTeam->name }} vs {{ $s->fixture->awayTeam->name }}</p>
        @endif
        <p class="text-texto">{{ $texto }}
            @if ($s->actual !== null)
                <span class="text-secundario">· hubo <b class="text-texto tabular-nums">{{ $s->actual }}</b></span>
            @endif
        </p>
        <p class="text-xs text-secundario">
            @if ($s->confidence)
                <x-nivel :nivel="Nivel::from($s->confidence)" class="!px-1.5 !py-0.5" />
                {{ Porcentaje::texto($s->probability) }}
            @elseif ($s->free_line)
                Sin nivel · {{ $s->probability === null ? 'sin dato del modelo' : Porcentaje::texto($s->probability) }}
            @else
                Sin pronóstico
            @endif
            @if ($s->expected !== null) · esperado {{ number_format($s->expected, 1) }} @endif
            @if ($conCuota && $s->leg) · cuota {{ $numero($s->leg->odd) }} @endif
            @if ($s->manual) · marcada a mano @endif
            @if ($s->corrected)
                <span class="text-ambar">· corregido a mano{{ $s->actual_source !== null ? ' (la fuente decía '.$s->actual_source.')' : '' }}</span>
            @endif
        </p>

        @if (LiquidadorDeApuestas::puedeEscribirNumero($s) || LiquidadorDeApuestas::puedeCorregir($s))
            <details class="mt-1" @if ($errors->has('numero') && old('seleccion') == $s->id) open @endif>
                <summary class="inline-flex items-center min-h-boton cursor-pointer text-xs font-semibold text-secundario underline">
                    {{ $s->actual === null ? 'Escribir el número (lo que dijo Bet365)' : 'Corregir número' }}
                </summary>
                <form method="POST" action="{{ route('apuestas.corregir', $s) }}" class="flex items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="seleccion" value="{{ $s->id }}">
                    <label for="numero-{{ $s->id }}" class="text-xs text-secundario">{{ LineaLibre::nombre($s->dato) }} del partido</label>
                    <input id="numero-{{ $s->id }}" name="numero" type="number" min="0" max="999" step="1" inputmode="numeric" required value="{{ $s->actual }}" class="w-20 flex-1 min-w-0 text-sm">
                    <button class="shrink-0 min-h-boton rounded-fila border border-acento px-3 text-sm font-semibold text-acento">Guardar</button>
                </form>
            </details>
        @endif

        @if (isset($aMano[$s->id]))
            <form method="POST" action="{{ route('apuestas.marcar', $s) }}" class="mt-2 flex flex-wrap gap-2">
                @csrf
                @method('PATCH')
                <span class="text-xs text-secundario self-center">¿Cómo terminó?</span>
                @foreach (['ganada' => 'Ganó', 'perdida' => 'Perdió', 'anulada' => 'Anulada'] as $valor => $nombre)
                    <button name="resultado" value="{{ $valor }}" class="min-h-boton rounded-fila border border-borde px-3 text-sm font-semibold text-texto hover:border-acento/50">{{ $nombre }}</button>
                @endforeach
            </form>
        @endif
    </div>
</div>
