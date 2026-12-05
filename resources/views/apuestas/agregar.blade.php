@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\Porcentaje;
@endphp

<x-app-layout>
    <div class="max-w-3xl mx-auto px-4 py-5 space-y-4">
        <a href="{{ route('partidos.show', $partido) }}" class="inline-flex items-center min-h-boton text-sm font-semibold text-secundario hover:text-texto">← Volver al partido</a>
        <h1 class="text-2xl font-bold text-texto">Agregar al fold</h1>
        <p class="text-sm text-secundario">
            {{ $partido->homeTeam->name }} vs {{ $partido->awayTeam->name }} ·
            {{ ucfirst($partido->kickoff_at->local()->translatedFormat('l j \d\e F, H:i')) }}
        </p>

        <x-input-error :messages="$errors->all()" />

        @php($cuantasBaja = collect($opciones)->flatMap(fn ($g) => $g['opciones'])->filter(fn ($o) => $o['nivel'] === Nivel::Baja)->count())
        <form method="POST" action="{{ route('apuestas.fold.agregar', $partido) }}" x-data="{ bajas: false }" class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-3">
            @csrf
            <div>
                <x-input-label for="opcion" value="Opción" />
                {{-- Dos listas: sin las de nivel Baja (la que se ve al entrar) y con ellas. Solo se envía la que se ve. --}}
                @foreach (['sin' => '! bajas', 'con' => 'bajas'] as $lista => $cuando)
                    <select @if ($lista === 'sin') id="opcion" @endif name="opcion" required x-show="{{ $cuando }}" :disabled="! ({{ $cuando }})"
                            @if ($lista === 'con') style="display: none" disabled @endif class="mt-1 w-full text-sm">
                        <option value="">Elige una opción</option>
                        @foreach ($opciones as $grupo)
                            @php($suyas = array_filter($grupo['opciones'], fn ($o) => $lista === 'con' || $o['nivel'] !== Nivel::Baja))
                            @if ($suyas)
                                <optgroup label="{{ $grupo['nombre'] }}">
                                    @foreach ($suyas as $o)
                                        <option value="{{ $o['valor'] }}">
                                            {{ $o['texto'] }} · {{ Porcentaje::texto($o['p']) }} · {{ $o['nivel']->nombre() }}{{ $o['nivel'] === Nivel::Baja ? ' (solo real)' : '' }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                @endforeach
                @if ($cuantasBaja)
                    <button type="button" @click="bajas = ! bajas" class="mt-2 w-full min-h-boton rounded-fila border border-borde text-sm font-semibold text-secundario hover:text-texto">
                        <span x-show="! bajas">Ver también las de nivel Baja ({{ $cuantasBaja }})</span>
                        <span x-show="bajas" style="display: none">Esconder las de nivel Baja</span>
                    </button>
                @endif
                <p class="mt-1 text-xs text-secundario">En práctica solo entran opciones de nivel Media o más. Un fold es siempre de partidos distintos.</p>
            </div>
            <x-primary-button>Agregar al fold</x-primary-button>
        </form>

        <p class="text-sm text-secundario"><a href="{{ route('apuestas.fold') }}" class="inline-flex items-center min-h-boton font-semibold text-acento underline">Ver mi fold</a> ({{ $enElFold }} {{ $enElFold === 1 ? 'selección' : 'selecciones' }})</p>
    </div>
</x-app-layout>
