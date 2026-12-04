@php
    use App\Evaluacion\ResumenDePracticaAutomatica as Fantasma;

    $marca = [
        'si' => ['✓', 'text-emerald-700'],
        'no' => ['✗', 'text-red-700'],
        'faltan' => ['faltan datos', 'text-amber-700'],
    ];
    $signo = fn (float $x) => $x > 0 ? '+' : ($x < 0 ? '−' : '');
    // Racha perdedora más larga de los exámenes (examen:ganancia): "6 a 9"
    $examenes = config('apuestas.practica_automatica.racha_de_los_examenes', []);
    $rachaDeLosExamenes = $examenes ? (min($examenes) === max($examenes) ? (string) min($examenes) : min($examenes).' a '.max($examenes)) : null;
@endphp

<x-app-layout>
    <div class="max-w-2xl mx-auto px-3 py-4 space-y-3">
        @include('apuestas._menu')
        <h1 class="text-xl font-semibold text-gray-900">Estadísticas</h1>

        <p class="p-3 rounded-md bg-blue-50 text-blue-900 text-sm">
            La decisión se toma en junio de 2027. Revisión de mitad de temporada: fines de enero de 2027.
        </p>

        {{-- 1. Avance hacia dinero_real: la regla de la Fase 4, con lo jugado en vivo --}}
        <section class="bg-white rounded-xl shadow-sm p-4 space-y-3">
            <h2 class="font-semibold text-gray-900">Avance hacia dinero real</h2>
            <p class="text-xs text-gray-500">
                La misma regla de los exámenes, por tipo, con las opciones Alta y Media-alta en vivo desde la versión
                {{ config('apuestas.practica_automatica.version_minima') }}. Las cuatro condiciones tienen que cumplirse. Hasta tener
                {{ config('examenes.reglas.dinero_real.apuestas_minimas') }} apuestas, ninguna se puede dar por cumplida.
            </p>
            @foreach ($avance as $tipo)
                <div class="space-y-2 pt-3 border-t border-gray-100 first-of-type:border-0">
                    <div class="flex items-baseline justify-between">
                        <p class="font-medium text-gray-800">{{ $tipo['nombre'] }}</p>
                        <p class="text-sm text-gray-600 tabular-nums">{{ number_format($tipo['apuestas']) }} de {{ $tipo['minimo'] }}</p>
                    </div>
                    <div class="h-2 rounded-full bg-gray-100 overflow-hidden" role="progressbar" aria-valuenow="{{ $tipo['apuestas'] }}" aria-valuemax="{{ $tipo['minimo'] }}">
                        <div class="h-full bg-gray-700" style="width: {{ min(100, round(100 * $tipo['apuestas'] / $tipo['minimo'])) }}%"></div>
                    </div>
                    <ul class="space-y-1 text-sm">
                        @foreach ($tipo['condiciones'] as $c)
                            <li class="flex gap-2">
                                <span class="shrink-0 w-24 font-semibold {{ $marca[$c['estado']][1] }}">{{ $marca[$c['estado']][0] }}</span>
                                <span><span class="text-gray-800">{{ $c['nombre'] }}</span><br><span class="text-xs text-gray-500">{{ $c['estado'] === 'faltan' ? 'Por ahora: ' : '' }}{{ $c['texto'] }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($tipo['cumple'])
                        <p class="text-xs text-gray-600">Por ahora cumple las cuatro condiciones. No cambia nada hasta la decisión de junio de 2027.</p>
                    @endif
                </div>
            @endforeach
        </section>

        {{-- 2. Apostador fantasma (el sistema solo) --}}
        <section class="bg-white rounded-xl shadow-sm p-4 space-y-2">
            <h2 class="font-semibold text-gray-900">Apostador fantasma (el sistema solo)</h2>
            <p class="text-xs text-gray-500">1 unidad a cada opción de Ganador y de más/menos 2.5 con nivel Media o más, sin elegir a mano. Detalle en
                <a href="{{ route('apuestas.automatica') }}" class="underline">Práctica automática</a>.</p>
            @include('apuestas._medida', ['nombre' => 'Total', 'f' => $fantasma['total'], 'dinero' => false, 'minimo' => $minimo])
            @foreach (Fantasma::MERCADOS as $clave => $nombre)
                @include('apuestas._medida', ['nombre' => $nombre, 'f' => $fantasma['mercados'][$clave], 'dinero' => false, 'minimo' => $minimo])
            @endforeach
            @foreach (Fantasma::NIVELES as $clave => $nombre)
                @include('apuestas._medida', ['nombre' => "Nivel {$nombre}", 'f' => $fantasma['niveles'][$clave], 'dinero' => false, 'minimo' => $minimo])
            @endforeach
            @include('apuestas._meses', ['meses' => $fantasma['meses'], 'dinero' => false])
            @include('apuestas._rachas', ['r' => $fantasma['rachas'], 'apuestas' => $fantasma['total']['apuestas'], 'dinero' => false, 'banca' => 'de una banca de 100 u'])
            @if ($rachaDeLosExamenes)
                <p class="text-xs text-gray-500">En los exámenes, una racha de {{ $rachaDeLosExamenes }} perdidas seguidas fue normal (la más larga de
                    cada temporada, con las opciones Alta y Media-alta).</p>
            @endif
        </section>

        {{-- 3. Mi práctica --}}
        <section class="bg-white rounded-xl shadow-sm p-4 space-y-2">
            <h2 class="font-semibold text-gray-900">Mi práctica</h2>
            <p class="text-xs text-gray-500">Tus apuestas de práctica ya liquidadas, en unidades.@if ($practica['pendientes']) Pendientes: {{ $practica['pendientes'] }} (no cuentan todavía).@endif</p>
            @include('apuestas._medida', ['nombre' => 'Total', 'f' => $practica['total'], 'dinero' => false, 'minimo' => $minimo])

            @php($c = $practica['contra_fantasma'])
            <div class="p-3 rounded-lg bg-gray-50 text-sm space-y-1">
                <p class="font-medium text-gray-800">Tus elecciones contra el fantasma</p>
                <p class="text-xs text-gray-500">Tus sencillas en las mismas semanas ({{ $c['semanas'] }}): ¿elegir a mano suma o resta frente a apostar
                    todo lo del sistema? Los folds van aparte: varían mucho más y ensuciarían la comparación.</p>
                @if ($c['diferencia'] !== null)
                    <p class="text-gray-700 tabular-nums">Tus sencillas: ROI {{ $signo($c['tuyas']['roi']).number_format(abs(100 * $c['tuyas']['roi']), 1) }} % en {{ $c['tuyas']['apuestas'] }} ·
                        fantasma: ROI {{ $signo($c['fantasma']['roi']).number_format(abs(100 * $c['fantasma']['roi']), 1) }} % en {{ $c['fantasma']['apuestas'] }}</p>
                    <p class="text-gray-700 tabular-nums">Diferencia: {{ $signo($c['diferencia']).number_format(abs(100 * $c['diferencia']), 1) }} puntos{{ $c['margen'] !== null ? ' ± '.number_format(100 * $c['margen'], 1) : '' }}</p>
                @endif
                <p class="text-xs text-amber-700">{{ $c['lectura'] }}</p>
            </div>

            <h3 class="pt-2 text-sm font-semibold text-gray-700">Sencillas contra folds</h3>
            @include('apuestas._medida', ['nombre' => 'Sencillas', 'f' => $practica['sencillas'], 'dinero' => false, 'minimo' => $minimo])
            @include('apuestas._medida', ['nombre' => 'Folds', 'f' => $practica['folds'], 'dinero' => false, 'minimo' => $minimo])
            @foreach ($practica['por_tamano'] as $n => $f)
                @include('apuestas._medida', ['nombre' => "Folds de {$n}", 'f' => $f, 'dinero' => false, 'minimo' => $minimo])
            @endforeach

            @include('apuestas._meses', ['meses' => $practica['meses'], 'dinero' => false])
            @include('apuestas._rachas', ['r' => $practica['rachas'], 'apuestas' => $practica['total']['apuestas'], 'dinero' => false, 'banca' => 'de tu banca de práctica'])

            @if ($practica['por_tipo'])
                <h3 class="pt-2 text-sm font-semibold text-gray-700">Sencillas por mercado</h3>
                @foreach ($practica['por_tipo'] as $nombre => $f)
                    @include('apuestas._medida', ['nombre' => $nombre, 'f' => $f, 'dinero' => false, 'minimo' => $minimo])
                @endforeach
                <h3 class="pt-2 text-sm font-semibold text-gray-700">Sencillas por nivel</h3>
                @foreach ($practica['por_nivel'] as $nombre => $f)
                    @include('apuestas._medida', ['nombre' => $nombre, 'f' => $f, 'dinero' => false, 'minimo' => $minimo])
                @endforeach
            @endif
        </section>

        {{-- 4. Mi registro real --}}
        <section class="bg-white rounded-xl shadow-sm p-4 space-y-2">
            <h2 class="font-semibold text-gray-900">Mi registro real</h2>
            <p class="p-2 rounded-md bg-amber-50 text-amber-900 text-xs">
                No cuenta para decidir si el sistema sirve: solo muestra lo que pasó con el dinero que apostaste.
            </p>
            @if ($real['pendientes'])
                <p class="text-xs text-gray-500">Pendientes: {{ $real['pendientes'] }} (no cuentan todavía).</p>
            @endif
            @include('apuestas._medida', ['nombre' => 'Total', 'f' => $real['total'], 'dinero' => true, 'minimo' => $minimo])
            @include('apuestas._medida', ['nombre' => 'Dentro del sistema', 'f' => $real['dentro'], 'dinero' => true, 'minimo' => $minimo])
            @include('apuestas._medida', ['nombre' => 'Fuera del sistema (alguna Baja o sin pronóstico)', 'f' => $real['fuera'], 'dinero' => true, 'minimo' => $minimo])
            <h3 class="pt-2 text-sm font-semibold text-gray-700">Sencillas contra folds</h3>
            @include('apuestas._medida', ['nombre' => 'Sencillas', 'f' => $real['sencillas'], 'dinero' => true, 'minimo' => $minimo])
            @include('apuestas._medida', ['nombre' => 'Folds', 'f' => $real['folds'], 'dinero' => true, 'minimo' => $minimo])
            @foreach ($real['por_tamano'] as $n => $f)
                @include('apuestas._medida', ['nombre' => "Folds de {$n}", 'f' => $f, 'dinero' => true, 'minimo' => $minimo])
            @endforeach
            @include('apuestas._meses', ['meses' => $real['meses'], 'dinero' => true])
            @include('apuestas._rachas', ['r' => $real['rachas'], 'apuestas' => $real['total']['apuestas'], 'dinero' => true, 'banca' => 'de tu banca real'])
        </section>

        <p class="text-xs text-gray-500">
            ROI = ganancia / apostado, ± {{ config('examenes.errores_estandar') }} errores estándar (fantasma: agrupando por partido;
            tus apuestas: por apuesta). Las anuladas no cuentan. Con menos de {{ $minimo }} apuestas no se concluye nada.
        </p>
    </div>
</x-app-layout>
