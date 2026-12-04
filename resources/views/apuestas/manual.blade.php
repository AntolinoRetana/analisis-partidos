<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        <h1 class="text-xl font-semibold text-gray-900">Apuesta real sin pronóstico</h1>
        <p class="text-sm text-gray-600">
            Para lo que apostaste en Bet365 y el sistema no pronostica (otra liga, otro mercado, marcador exacto).
            Queda marcada "sin pronóstico" y tú marcas si ganó, perdió o se anuló.
        </p>

        @if (session('aviso'))
            <p class="p-3 rounded-md bg-green-100 text-green-800 text-sm">{{ session('aviso') }}</p>
        @endif
        <x-input-error :messages="$errors->all()" />

        <form method="POST" action="{{ route('apuestas.manual.guardar') }}" class="bg-white rounded-xl shadow-sm p-4 space-y-3">
            @csrf
            <div>
                <x-input-label for="descripcion" value="Qué apostaste" />
                <x-text-input id="descripcion" name="descripcion" :value="old('descripcion')" required maxlength="200" class="mt-1 w-full"
                              placeholder="Por ejemplo: Boca - River, gana Boca" />
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <x-input-label for="cuota" value="Cuota de Bet365" />
                    <x-text-input id="cuota" name="cuota" type="number" step="0.01" min="1.01" inputmode="decimal" :value="old('cuota')" required class="mt-1 w-full" />
                </div>
                <div>
                    <x-input-label for="monto" value="Monto ($)" />
                    <x-text-input id="monto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" :value="old('monto')" required class="mt-1 w-full" />
                </div>
            </div>
            <p class="text-xs text-gray-500">La cuota solo se guarda para medir tu ganancia. El modelo nunca la lee.</p>
            <x-primary-button>Anotar</x-primary-button>
        </form>
    </div>
</x-app-layout>
