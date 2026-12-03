<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-4">
        <div class="flex items-center justify-between gap-2">
            <h1 class="text-xl font-semibold text-gray-900">Próximos partidos</h1>
            <div class="flex rounded-lg bg-white shadow-sm text-sm overflow-hidden">
                @foreach ($opcionesDias as $d)
                    <a href="{{ route('dashboard', array_filter(['dias' => $d, 'competicion' => $competicion])) }}"
                       @class(['px-3 py-1.5', 'bg-gray-800 text-white' => $d === $dias, 'text-gray-600' => $d !== $dias])>{{ $d }} días</a>
                @endforeach
            </div>
        </div>

        @if ($competiciones->count() > 1)
            <div class="flex gap-2 overflow-x-auto pb-1 text-sm">
                <a href="{{ route('dashboard', ['dias' => $dias]) }}"
                   @class(['px-3 py-1.5 rounded-full whitespace-nowrap shadow-sm', 'bg-gray-800 text-white' => ! $competicion, 'bg-white text-gray-600' => $competicion])>Todas</a>
                @foreach ($competiciones as $c)
                    <a href="{{ route('dashboard', ['dias' => $dias, 'competicion' => $c->id]) }}"
                       @class(['px-3 py-1.5 rounded-full whitespace-nowrap shadow-sm', 'bg-gray-800 text-white' => $competicion === $c->id, 'bg-white text-gray-600' => $competicion !== $c->id])>{{ $c->name }}</a>
                @endforeach
            </div>
        @endif

        @forelse ($porDia as $partidos)
            <div class="space-y-2">
                <h2 class="text-sm font-semibold text-gray-500">{{ ucfirst($partidos->first()->kickoff_at->local()->translatedFormat('l j \d\e F')) }}</h2>

                @foreach ($partidos as $f)
                    @php($p = $pronosticos[$f->id])
                    <a href="{{ route('partidos.show', $f) }}" class="block bg-white rounded-xl shadow-sm p-3 active:bg-gray-50">
                        <div class="flex justify-between gap-2 text-xs text-gray-500">
                            <span class="truncate">{{ $f->season->competition->name }}</span>
                            <span class="whitespace-nowrap tabular-nums">{{ $f->kickoff_at->local()->format('H:i') }}</span>
                        </div>
                        <div class="mt-1 flex justify-between items-center gap-2">
                            <div class="min-w-0 font-medium text-gray-900">
                                <div class="truncate">{{ $f->homeTeam->name }}</div>
                                <div class="truncate">{{ $f->awayTeam->name }}</div>
                            </div>
                            @if ($f->home_goals !== null)
                                <div class="text-right font-bold text-gray-900 tabular-nums">
                                    <div>{{ $f->home_goals }}</div>
                                    <div>{{ $f->away_goals }}</div>
                                </div>
                            @elseif ($p)
                                <div class="text-right text-xs text-gray-500 whitespace-nowrap">
                                    <div>Más de 2.5: <b class="text-gray-900">{{ \App\Services\Presentacion\Porcentaje::texto($p->probabilidad('goles', 'mas_2.5')) }}</b></div>
                                    <div>Ambos marcan: <b class="text-gray-900">{{ \App\Services\Presentacion\Porcentaje::texto($p->probabilidad('ambos_marcan', 'si')) }}</b></div>
                                </div>
                            @endif
                        </div>
                        @if ($p)
                            <x-barra-1x2 class="mt-2" :local="$p->probabilidad('1x2', 'local')" :empate="$p->probabilidad('1x2', 'empate')" :visita="$p->probabilidad('1x2', 'visita')" />
                        @else
                            <p class="mt-2 text-xs text-gray-400">Sin pronóstico</p>
                        @endif
                    </a>
                @endforeach
            </div>
        @empty
            <x-tarjeta><p class="text-gray-600">No hay partidos guardados en esos días.</p></x-tarjeta>
        @endforelse

        <p class="text-xs text-gray-500">Horas de El Salvador. Por ahora van en orden de hora; el orden por confianza llega en la Fase 3.</p>
    </div>
</x-app-layout>
