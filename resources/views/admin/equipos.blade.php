<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-texto leading-tight">Nombres de equipos</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            @if (session('aviso'))
                <p class="p-3 rounded-fila bg-acento/[.14] border border-acento/50 text-acento">{{ session('aviso') }}</p>
            @endif
            <x-input-error :messages="$errors->get('equipo')" />

            <p class="text-sm text-secundario">
                Cada fila es un nombre que usa una fuente. Si es el mismo club que otro de la lista, elígelo y guarda.
                Si ya está bien, guarda sin cambiar.
            </p>

            <form method="GET" class="flex gap-2">
                <x-text-input name="buscar" :value="$buscar" placeholder="Buscar nombre" class="flex-1 min-w-0" />
                <x-primary-button>Buscar</x-primary-button>
            </form>

            <a class="text-sm underline text-secundario" href="{{ route('admin.equipos', $todas ? [] : ['todas' => 1]) }}">
                {{ $todas ? 'Ver solo los que faltan revisar' : 'Ver todos' }}
            </a>

            <datalist id="equipos">
                @foreach ($equipos as $equipo)
                    <option value="{{ $equipo->name }} #{{ $equipo->id }}">{{ $equipo->country }}</option>
                @endforeach
            </datalist>

            @forelse ($alias as $fila)
                <form method="POST" action="{{ route('admin.equipos.update', $fila) }}" class="bg-tarjeta border border-borde rounded-fila p-4 space-y-2">
                    @csrf
                    @method('PATCH')
                    <div class="text-texto font-medium">{{ $fila->name }}</div>
                    <div class="text-xs text-secundario">
                        {{ $fila->source === 'api_football' ? 'API-Football' : 'football-data.org' }} ·
                        {{ ['nuevo' => 'por revisar', 'auto' => 'emparejado solo', 'manual' => 'revisado'][$fila->status] }}
                    </div>
                    <div class="flex gap-2">
                        <x-text-input name="equipo" list="equipos" value="{{ $fila->team->name }} #{{ $fila->team_id }}" class="flex-1 min-w-0" />
                        <x-primary-button>Guardar</x-primary-button>
                    </div>
                </form>
            @empty
                <p class="text-secundario">No hay nombres por revisar.</p>
            @endforelse

            {{ $alias->links() }}
        </div>
    </div>
</x-app-layout>
