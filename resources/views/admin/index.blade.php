<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Administración</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <a href="{{ route('admin.partidos.nuevo') }}" class="block bg-white shadow-sm rounded-lg p-6 text-gray-900 underline">
                Ingresar un partido a mano
            </a>

            <a href="{{ route('admin.equipos') }}" class="block bg-white shadow-sm rounded-lg p-6 text-gray-900 underline">
                Corregir nombres de equipos
            </a>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="text-sm text-gray-500">Consultas a API-Football hoy</h3>
                <p class="mt-1 text-3xl font-semibold text-gray-900">{{ $usadas }} de {{ $limite }}</p>

                <div class="mt-3 h-3 bg-gray-200 rounded-full overflow-hidden">
                    <div class="h-full {{ $porcentaje >= 80 ? 'bg-red-600' : 'bg-green-600' }}" style="width: {{ $porcentaje }}%"></div>
                </div>

                <p class="mt-3 text-sm text-gray-600">
                    Quedan {{ $quedan }}. Se reinicia a las {{ $reinicio->format('H:i') }} (hora de El Salvador).
                </p>
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="text-sm text-gray-500">Consultas a football-data.org hoy</h3>
                <p class="mt-1 text-3xl font-semibold text-gray-900">{{ $fdo['usadas'] }} de {{ $fdo['limite'] }}</p>
                <p class="mt-3 text-sm text-gray-600">Calendario, resultados y goleadores. Máximo 10 por minuto; el tope del día es propio.</p>
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="text-sm text-gray-500">Últimos días con consultas (fecha UTC)</h3>

                @forelse ($historial as $dia)
                    <div class="flex justify-between py-2 border-b border-gray-100 text-gray-900">
                        <span>{{ $dia->date->format('d/m/Y') }}</span>
                        <span>{{ $dia->requests }}</span>
                    </div>
                @empty
                    <p class="mt-2 text-gray-600">Todavía no se ha hecho ninguna consulta.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
