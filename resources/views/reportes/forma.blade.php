{{-- PDF "Forma reciente" (reporte:forma): partidos de copa de un día. Solo datos de partidos jugados: sin cuotas,
     probabilidades ni niveles. Diseño claro para leer o imprimir (dompdf: tablas y CSS simple). --}}
@php
    $tz = config('app.display_timezone');
    $par = fn (?array $x) => $x ? "{$x['favor']}–{$x['contra']}" : '—';
    // Promedio con el número de partidos chico si faltan datos en alguno
    $prom = fn (?array $x, int $de) => $x ? number_format($x['favor'], 1).'–'.number_format($x['contra'], 1).($x['partidos'] < $de ? " ({$x['partidos']})" : '') : '—';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Forma reciente · {{ $dia }}</title>
<style>
    @page { margin: 28px 30px 36px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1F2937; }
    h1 { font-size: 17px; margin: 0; }
    h2 { font-size: 13px; margin: 0 0 2px; }
    h3 { font-size: 11px; margin: 10px 0 3px; }
    .gris { color: #6B7280; }
    .chico { font-size: 8px; }
    .acento { color: #0F766E; }
    .ambar { color: #92400E; }
    .partido { page-break-before: always; }
    .partido.primero { page-break-before: auto; }
    .cabecera { border-bottom: 2px solid #0F766E; padding-bottom: 4px; margin-bottom: 6px; }
    .equipo { margin-top: 8px; padding-top: 6px; border-top: 1px solid #D1D5DB; }
    table { width: 100%; border-collapse: collapse; margin-top: 2px; }
    th { font-size: 8px; font-weight: normal; color: #6B7280; text-align: center; padding: 2px 3px; border-bottom: 1px solid #D1D5DB; }
    td { text-align: center; padding: 2.5px 3px; border-bottom: 1px solid #F3F4F6; }
    th.izq, td.izq { text-align: left; }
    /* El promedio en un solo renglón: "11.3–13.8 (4)" */
    tr.promedio td { font-weight: bold; font-size: 8.5px; white-space: nowrap; border-top: 1px solid #9CA3AF; border-bottom: none; background: #F3F4F6; }
    .nota { margin-top: 2px; }
    .pie { position: fixed; bottom: -22px; left: 0; right: 0; font-size: 7.5px; color: #9CA3AF; }
</style>
</head>
<body>
<div class="pie">Forma reciente · {{ $dia }} · Generado el {{ $generado }} (hora de El Salvador). Solo datos de partidos jugados: sin cuotas, probabilidades ni niveles.</div>

<h1>Forma reciente · partidos de copa</h1>
<p class="gris" style="margin: 2px 0 10px">{{ ucfirst($dia) }} · {{ count($partidos) }} {{ count($partidos) === 1 ? 'partido' : 'partidos' }} · horas de El Salvador</p>

@foreach ($partidos as $x)
    @php($f = $x['partido'])
    @php($r = $x['forma'])
    <div @class(['partido', 'primero' => $loop->first])>
        <div class="cabecera">
            <h2>{{ $f->homeTeam->name }} – {{ $f->awayTeam->name }}</h2>
            <span class="gris">{{ $f->kickoff_at->timezone($tz)->format('H:i') }} · {{ $r['copa'] }}@if ($f->round) · {{ $f->round }}@endif</span>
        </div>

        @foreach (['local' => 'Local', 'visita' => 'Visita'] as $lado => $rol)
            @php($e = $r[$lado])
            @php($liga = $e['liga'])
            @php($copa = $e['copa'])
            <div class="equipo">
                <h2 class="acento">{{ $e['nombre'] }} <span class="gris chico">({{ strtolower($rol) }})</span></h2>

                {{-- 1. Últimos 5 de liga, como "Cómo llegan" --}}
                <h3>Últimos {{ count($liga['partidos']) ?: 5 }} de liga</h3>
                @if (! $liga['partidos'])
                    <p class="gris">— sin partidos de liga guardados.</p>
                @else
                    <table>
                        <thead>
                            <tr>
                                <th class="izq" style="width: 9%">Fecha</th>
                                <th class="izq">Rival</th>
                                <th style="width: 8%">Dónde</th>
                                <th style="width: 9%">Marcador</th>
                                @foreach (array_keys(\App\Services\Presentacion\FormaReciente::DATOS) as $dato)
                                    <th style="width: 11.5%">{{ $dato }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($liga['partidos'] as $p)
                                <tr>
                                    <td class="izq">{{ $p['fecha']->format('d/m') }}</td>
                                    <td class="izq">{{ $p['rival'] }}</td>
                                    <td>{{ $p['donde'] }}</td>
                                    <td><b>{{ $p['marcador'] }}</b></td>
                                    @foreach (array_keys(\App\Services\Presentacion\FormaReciente::DATOS) as $dato)
                                        <td>{{ $par($p['numeros'][$dato] ?? null) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            @php($n = count($liga['partidos']))
                            <tr class="promedio">
                                <td class="izq" colspan="3">Promedio de {{ $n }}</td>
                                <td>{{ $prom($liga['promedio']['Goles'], $n) }}</td>
                                @foreach (array_keys(\App\Services\Presentacion\FormaReciente::DATOS) as $dato)
                                    <td>{{ $prom($liga['promedio'][$dato], $n) }}</td>
                                @endforeach
                            </tr>
                        </tbody>
                    </table>
                    <p class="nota gris chico">
                        A favor – en contra. En la fila del promedio, los goles van en la columna del marcador; entre paréntesis, partidos con ese dato.
                        @if ($liga['solo_marcador'])<span class="ambar">Córners, tarjetas y remates: — (su liga solo trae el marcador).</span>@endif
                    </p>
                @endif

                {{-- 2. Últimos 5 en esta copa, como "En esta Champions" --}}
                <h3>Últimos {{ count($copa['partidos']) ?: 5 }} en esta {{ $r['copa'] }}</h3>
                @if (! $copa['partidos'])
                    <p class="gris">Todavía no ha jugado en esta {{ $r['copa'] }}.</p>
                @else
                    <table>
                        <thead>
                            <tr>
                                <th class="izq" style="width: 9%">Fecha</th>
                                <th class="izq">Rival</th>
                                <th style="width: 8%">Dónde</th>
                                <th style="width: 9%">Marcador</th>
                                <th style="width: 10%">MT</th>
                                <th style="width: 10%">Córners</th>
                                <th style="width: 10%">Remates</th>
                                <th style="width: 10%">Tarjetas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($copa['partidos'] as $p)
                                <tr>
                                    <td class="izq">{{ $p['fecha']->timezone($tz)->format('d/m') }}</td>
                                    <td class="izq">{{ $p['rival'] }}</td>
                                    <td>{{ $p['donde'] }}</td>
                                    <td><b>{{ $p['favor'] }}-{{ $p['contra'] }}</b></td>
                                    <td>{{ $p['mt_favor'] === null || $p['mt_contra'] === null ? '—' : "{$p['mt_favor']}-{$p['mt_contra']}" }}</td>
                                    <td>—</td><td>—</td><td>—</td>
                                </tr>
                            @endforeach
                            @php($n = count($copa['partidos']))
                            <tr class="promedio">
                                <td class="izq" colspan="3">Promedio de {{ $n }}</td>
                                <td>{{ $prom($copa['promedio']['Goles'], $n) }}</td>
                                <td>—</td><td>—</td><td>—</td><td>—</td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="nota gris chico">Marcador a los 90 minutos, visto desde el equipo. Córners, remates y tarjetas: — (sin datos de copa).</p>
                @endif
            </div>
        @endforeach
    </div>
@endforeach
</body>
</html>
