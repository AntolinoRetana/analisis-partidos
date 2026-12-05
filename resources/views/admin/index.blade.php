<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-texto leading-tight">Administración</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <a href="{{ route('admin.partidos.nuevo') }}" class="block bg-tarjeta border border-borde rounded-fila p-6 text-texto underline">
                Ingresar un partido a mano
            </a>

            <a href="{{ route('admin.equipos') }}" class="block bg-tarjeta border border-borde rounded-fila p-6 text-texto underline">
                Corregir nombres de equipos
            </a>

            <div class="bg-tarjeta border border-borde rounded-fila p-6">
                <h3 class="text-sm text-secundario">Consultas a API-Football hoy</h3>
                <p class="mt-1 text-3xl font-semibold text-texto">{{ $usadas }} de {{ $limite }}</p>

                <div class="mt-3 h-3 bg-fila rounded-full overflow-hidden">
                    <div class="h-full {{ $porcentaje >= 80 ? 'bg-peligro' : 'bg-acento' }}" style="width: {{ $porcentaje }}%"></div>
                </div>

                <p class="mt-3 text-sm text-secundario">
                    Quedan {{ $quedan }}. Se reinicia a las {{ $reinicio->format('H:i') }} (hora de El Salvador).
                </p>
            </div>

            <div class="bg-tarjeta border border-borde rounded-fila p-6">
                <h3 class="text-sm text-secundario">Consultas a football-data.org hoy</h3>
                <p class="mt-1 text-3xl font-semibold text-texto">{{ $fdo['usadas'] }} de {{ $fdo['limite'] }}</p>
                <p class="mt-3 text-sm text-secundario">Calendario, resultados y goleadores. Máximo 10 por minuto; el tope del día es propio.</p>
            </div>

            <div class="bg-tarjeta border border-borde rounded-fila p-6">
                <h3 class="text-sm text-secundario">Últimos días con consultas (fecha UTC)</h3>

                @forelse ($historial as $dia)
                    <div class="flex justify-between py-2 border-b border-borde text-texto">
                        <span>{{ $dia->date->format('d/m/Y') }}</span>
                        <span>{{ $dia->requests }}</span>
                    </div>
                @empty
                    <p class="mt-2 text-secundario">Todavía no se ha hecho ninguna consulta.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
