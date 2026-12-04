@php
    use App\Futbol\Confianza\Nivel;
    use App\Services\Presentacion\Porcentaje;
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <a href="{{ route('partidos.show', $partido) }}" class="text-sm text-gray-600">← Volver al partido</a>
        <h1 class="text-xl font-semibold text-gray-900">Agregar al fold</h1>
        <p class="text-sm text-gray-700">
            {{ $partido->homeTeam->name }} vs {{ $partido->awayTeam->name }} ·
            {{ ucfirst($partido->kickoff_at->local()->translatedFormat('l j \d\e F, H:i')) }}
        </p>

        <x-input-error :messages="$errors->all()" />

        <form method="POST" action="{{ route('apuestas.fold.agregar', $partido) }}" class="bg-white rounded-xl shadow-sm p-4 space-y-3">
            @csrf
            <div>
                <x-input-label for="opcion" value="Opción" />
                <select id="opcion" name="opcion" required class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm">
                    <option value="">Elige una opción</option>
                    @foreach ($opciones as $grupo)
                        <optgroup label="{{ $grupo['nombre'] }}">
                            @foreach ($grupo['opciones'] as $o)
                                <option value="{{ $o['valor'] }}">
                                    {{ $o['texto'] }} · {{ Porcentaje::texto($o['p']) }} · {{ $o['nivel']->nombre() }}{{ $o['nivel'] === Nivel::Baja ? ' (solo real)' : '' }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-gray-500">En práctica solo entran opciones de nivel Media o más. Un fold es siempre de partidos distintos.</p>
            </div>
            <x-primary-button>Agregar al fold</x-primary-button>
        </form>

        <p class="text-sm"><a href="{{ route('apuestas.fold') }}" class="underline">Ver mi fold</a> ({{ $enElFold }} {{ $enElFold === 1 ? 'selección' : 'selecciones' }})</p>
    </div>
</x-app-layout>
