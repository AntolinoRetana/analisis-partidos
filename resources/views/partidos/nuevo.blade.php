<x-app-layout>
    <div class="max-w-3xl mx-auto px-4 py-5 space-y-4">
        <h1 class="text-2xl font-bold text-texto">Ingresar un partido</h1>
        <p class="text-sm text-secundario">Para partidos que ninguna fuente trae. Si ya existe el mismo cruce en esos días, se actualiza.</p>

        <x-input-error :messages="$errors->all()" />

        <datalist id="equipos">
            @foreach ($equipos as $e)
                <option value="{{ $e->name }} #{{ $e->id }}">{{ $e->country }}</option>
            @endforeach
        </datalist>

        <form method="POST" action="{{ route('admin.partidos.store') }}" class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-3">
            @csrf
            <div>
                <x-input-label for="competicion" value="Competición" />
                <select id="competicion" name="competicion" required class="mt-1 w-full border-borde rounded-fila">
                    <option value="">Elige</option>
                    @foreach ($competiciones as $c)
                        <option value="{{ $c->id }}" @selected((int) old('competicion') === $c->id)>{{ $c->name }} ({{ $c->country }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="local" value="Local" />
                <x-text-input id="local" name="local" list="equipos" :value="old('local')" required class="mt-1 w-full" placeholder="Escribe y elige de la lista" />
            </div>
            <div>
                <x-input-label for="visita" value="Visita" />
                <x-text-input id="visita" name="visita" list="equipos" :value="old('visita')" required class="mt-1 w-full" placeholder="Escribe y elige de la lista" />
            </div>
            <div>
                <x-input-label for="fecha" value="Fecha y hora (El Salvador)" />
                <x-text-input id="fecha" name="fecha" type="datetime-local" :value="old('fecha')" required class="mt-1 w-full" />
            </div>
            <div>
                <x-input-label for="ronda" value="Ronda o jornada (opcional)" />
                <x-text-input id="ronda" name="ronda" :value="old('ronda')" class="mt-1 w-full" />
            </div>
            <label class="flex items-center gap-2 text-sm text-secundario">
                <input type="checkbox" name="neutral" value="1" @checked(old('neutral')) class="rounded border-borde"> Campo neutral
            </label>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <x-input-label for="goles_local" value="Goles local" />
                    <x-text-input id="goles_local" name="goles_local" type="number" min="0" inputmode="numeric" :value="old('goles_local')" class="mt-1 w-full" />
                </div>
                <div>
                    <x-input-label for="goles_visita" value="Goles visita" />
                    <x-text-input id="goles_visita" name="goles_visita" type="number" min="0" inputmode="numeric" :value="old('goles_visita')" class="mt-1 w-full" />
                </div>
            </div>
            <p class="text-xs text-secundario">Deja los goles vacíos si aún no se juega. El marcador es el de los 90 minutos.</p>
            <x-primary-button>Guardar</x-primary-button>
        </form>
    </div>
</x-app-layout>
