@php
    use App\Evaluacion\ResumenDePracticaAutomatica as Fantasma;

    $marca = [
        'si' => ['✓', 'text-acento'],
        'no' => ['✗', 'text-ambar'],
        'faltan' => ['faltan datos', 'text-ambar'],
    ];
    $signo = fn (float $x) => $x > 0 ? '+' : ($x < 0 ? '−' : '');
    // Racha perdedora más larga de los exámenes (examen:ganancia): "6 a 9"
    $examenes = config('apuestas.practica_automatica.racha_de_los_examenes', []);
    $rachaDeLosExamenes = $examenes ? (min($examenes) === max($examenes) ? (string) min($examenes) : min($examenes).' a '.max($examenes)) : null;
@endphp

<x-app-layout>
    <div class="max-w-3xl mx-auto px-4 py-5 space-y-4">
        @include('apuestas._menu')
        <h1 class="text-2xl font-bold text-texto">Estadísticas</h1>

        <p class="p-3 rounded-fila bg-fila border border-borde text-texto text-sm">
            La decisión se toma en junio de 2027. Revisión de mitad de temporada: fines de enero de 2027.
        </p>

        {{-- 1. Avance hacia dinero_real: la regla de la Fase 4, con lo jugado en vivo --}}
        <section class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-3">
            <h2 class="font-semibold text-texto">Avance hacia dinero real</h2>
            <p class="text-xs text-secundario">
                La misma regla de los exámenes, por tipo, con las opciones Alta y Media-alta en vivo desde la versión
                {{ \App\Evaluacion\ReglasDelFantasma::todas()[0]['version_minima'] }}. Las cuatro condiciones tienen que cumplirse. Hasta tener
                {{ config('examenes.reglas.dinero_real.apuestas_minimas') }} apuestas, ninguna se puede dar por cumplida.
            </p>
            @foreach ($avance as $tipo)
                <div class="space-y-2 pt-3 border-t border-borde first-of-type:border-0">
                    <div class="flex items-baseline justify-between">
                        <p class="font-medium text-texto">{{ $tipo['nombre'] }}</p>
                        <p class="text-sm text-secundario tabular-nums">{{ number_format($tipo['apuestas']) }} de {{ $tipo['minimo'] }}</p>
                    </div>
                    <div class="h-2 rounded-full bg-fila overflow-hidden" role="progressbar" aria-valuenow="{{ $tipo['apuestas'] }}" aria-valuemax="{{ $tipo['minimo'] }}">
                        <div class="h-full bg-acento" style="width: {{ min(100, round(100 * $tipo['apuestas'] / $tipo['minimo'])) }}%"></div>
                    </div>
                    <ul class="space-y-1 text-sm">
                        @foreach ($tipo['condiciones'] as $c)
                            <li class="flex gap-2">
                                <span class="shrink-0 w-24 font-semibold {{ $marca[$c['estado']][1] }}">{{ $marca[$c['estado']][0] }}</span>
                                <span><span class="text-texto">{{ $c['nombre'] }}</span><br><span class="text-xs text-secundario">{{ $c['estado'] === 'faltan' ? 'Por ahora: ' : '' }}{{ $c['texto'] }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($tipo['cumple'])
                        <p class="text-xs text-secundario">Por ahora cumple las cuatro condiciones. No cambia nada hasta la decisión de junio de 2027.</p>
                    @endif
                </div>
            @endforeach
        </section>

        {{-- 2. Apostador fantasma (el sistema solo) --}}
        <section class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-2">
            <h2 class="font-semibold text-texto">Apostador fantasma (el sistema solo)</h2>
            <p class="text-xs text-secundario">1 unidad a cada opción de Ganador y de más/menos 2.5 con nivel Media o más, sin elegir a mano. Detalle en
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
                <p class="text-xs text-secundario">En los exámenes, una racha de {{ $rachaDeLosExamenes }} perdidas seguidas fue normal (la más larga de
                    cada temporada, con las opciones Alta y Media-alta).</p>
            @endif
        </section>

        {{-- 3. Mi práctica --}}
        <section class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-2">
            <h2 class="font-semibold text-texto">Mi práctica</h2>
            <p class="text-xs text-secundario">Tus apuestas de práctica ya liquidadas, en unidades.@if ($practica['pendientes']) Pendientes: {{ $practica['pendientes'] }} (no cuentan todavía).@endif</p>
            @include('apuestas._medida', ['nombre' => 'Total', 'f' => $practica['total'], 'dinero' => false, 'minimo' => $minimo])

            @php($c = $practica['contra_fantasma'])
            <div class="p-3 rounded-fila bg-fila text-sm space-y-1">
                <p class="font-medium text-texto">Tus elecciones contra el fantasma</p>
                <p class="text-xs text-secundario">Tus sencillas en las mismas semanas ({{ $c['semanas'] }}): ¿elegir a mano suma o resta frente a apostar
                    todo lo del sistema? Los folds van aparte: varían mucho más y ensuciarían la comparación.</p>
                @if ($c['diferencia'] !== null)
                    <p class="text-secundario tabular-nums">Tus sencillas: ROI {{ $signo($c['tuyas']['roi']).number_format(abs(100 * $c['tuyas']['roi']), 1) }} % en {{ $c['tuyas']['apuestas'] }} ·
                        fantasma: ROI {{ $signo($c['fantasma']['roi']).number_format(abs(100 * $c['fantasma']['roi']), 1) }} % en {{ $c['fantasma']['apuestas'] }}</p>
                    <p class="text-secundario tabular-nums">Diferencia: {{ $signo($c['diferencia']).number_format(abs(100 * $c['diferencia']), 1) }} puntos{{ $c['margen'] !== null ? ' ± '.number_format(100 * $c['margen'], 1) : '' }}</p>
                @endif
                <p class="text-xs text-ambar">{{ $c['lectura'] }}</p>
            </div>

            <h3 class="pt-2 text-sm font-semibold text-secundario">Sencillas contra folds</h3>
            @include('apuestas._medida', ['nombre' => 'Sencillas', 'f' => $practica['sencillas'], 'dinero' => false, 'minimo' => $minimo])
            @include('apuestas._medida', ['nombre' => 'Folds', 'f' => $practica['folds'], 'dinero' => false, 'minimo' => $minimo])
            @foreach ($practica['por_tamano'] as $n => $f)
                @include('apuestas._medida', ['nombre' => "Folds de {$n}", 'f' => $f, 'dinero' => false, 'minimo' => $minimo])
            @endforeach
            @if ($practica['crear_apuesta']['apuestas'] || $practica['lineas_libres']['apuestas'])
                <h3 class="pt-2 text-sm font-semibold text-secundario">En su propio grupo</h3>
                <p class="text-xs text-secundario">No entran en las sencillas, los folds, la comparación con el fantasma ni el avance hacia dinero real.</p>
                @include('apuestas._medida', ['nombre' => 'Crear apuesta (varias condiciones en un partido)', 'f' => $practica['crear_apuesta'], 'dinero' => false, 'minimo' => $minimo])
                @include('apuestas._medida', ['nombre' => 'Con líneas libres (sin nivel)', 'f' => $practica['lineas_libres'], 'dinero' => false, 'minimo' => $minimo])
            @endif
            @include('apuestas._condiciones', ['d' => $practica])

            @include('apuestas._meses', ['meses' => $practica['meses'], 'dinero' => false])
            @include('apuestas._rachas', ['r' => $practica['rachas'], 'apuestas' => $practica['total']['apuestas'], 'dinero' => false, 'banca' => 'de tu banca de práctica'])

            @if ($practica['por_tipo'])
                <h3 class="pt-2 text-sm font-semibold text-secundario">Sencillas por mercado</h3>
                @foreach ($practica['por_tipo'] as $nombre => $f)
                    @include('apuestas._medida', ['nombre' => $nombre, 'f' => $f, 'dinero' => false, 'minimo' => $minimo])
                @endforeach
                <h3 class="pt-2 text-sm font-semibold text-secundario">Sencillas por nivel</h3>
                @foreach ($practica['por_nivel'] as $nombre => $f)
                    @include('apuestas._medida', ['nombre' => $nombre, 'f' => $f, 'dinero' => false, 'minimo' => $minimo])
                @endforeach
            @endif
        </section>

        {{-- 4. Mi registro real --}}
        <section class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-2">
            <h2 class="font-semibold text-texto">Mi registro real</h2>
            <p class="p-2 rounded-fila bg-ambar/10 text-ambar text-xs">
                No cuenta para decidir si el sistema sirve: solo muestra lo que pasó con el dinero que apostaste.
            </p>
            @if ($real['pendientes'])
                <p class="text-xs text-secundario">Pendientes: {{ $real['pendientes'] }} (no cuentan todavía).</p>
            @endif
            @include('apuestas._medida', ['nombre' => 'Total', 'f' => $real['total'], 'dinero' => true, 'minimo' => $minimo])
            @include('apuestas._medida', ['nombre' => 'Dentro del sistema', 'f' => $real['dentro'], 'dinero' => true, 'minimo' => $minimo])
            @include('apuestas._medida', ['nombre' => 'Fuera del sistema (alguna Baja o sin pronóstico)', 'f' => $real['fuera'], 'dinero' => true, 'minimo' => $minimo])
            <h3 class="pt-2 text-sm font-semibold text-secundario">Sencillas contra folds</h3>
            @include('apuestas._medida', ['nombre' => 'Sencillas', 'f' => $real['sencillas'], 'dinero' => true, 'minimo' => $minimo])
            @include('apuestas._medida', ['nombre' => 'Folds', 'f' => $real['folds'], 'dinero' => true, 'minimo' => $minimo])
            @foreach ($real['por_tamano'] as $n => $f)
                @include('apuestas._medida', ['nombre' => "Folds de {$n}", 'f' => $f, 'dinero' => true, 'minimo' => $minimo])
            @endforeach
            @if ($real['crear_apuesta']['apuestas'] || $real['lineas_libres']['apuestas'])
                <h3 class="pt-2 text-sm font-semibold text-secundario">En su propio grupo</h3>
                @include('apuestas._medida', ['nombre' => 'Crear apuesta (varias condiciones en un partido)', 'f' => $real['crear_apuesta'], 'dinero' => true, 'minimo' => $minimo])
                @include('apuestas._medida', ['nombre' => 'Con líneas libres (sin nivel)', 'f' => $real['lineas_libres'], 'dinero' => true, 'minimo' => $minimo])
            @endif
            @include('apuestas._condiciones', ['d' => $real])
            @include('apuestas._meses', ['meses' => $real['meses'], 'dinero' => true])
            @include('apuestas._rachas', ['r' => $real['rachas'], 'apuestas' => $real['total']['apuestas'], 'dinero' => true, 'banca' => 'de tu banca real'])
        </section>

        <p class="text-xs text-secundario">
            ROI = ganancia / apostado, ± {{ config('examenes.errores_estandar') }} errores estándar (fantasma: agrupando por partido;
            tus apuestas: por apuesta). Las anuladas no cuentan. Con menos de {{ $minimo }} apuestas no se concluye nada.
        </p>
    </div>
</x-app-layout>
