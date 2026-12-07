<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use App\Models\ReferenciaLigas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// "Si jugaran como en sus ligas" (partidos de copa). Cada equipo = promedio de lo que hace a favor en su liga (local
// en casa, visita fuera) y lo que recibe el rival en la suya; el total es la suma. Sin ajuste por fuerza de liga: no
// es pronóstico, sin nivel ni probabilidades. Se guarda en referencia_ligas (aparte) para revisar en enero si sirve.
final class ReferenciaDeLigas
{
    public const DATOS = ['goles', 'corners', 'remates', 'remates_a_puerta', 'tarjetas'];

    public function __construct(private EnSuLiga $enSuLiga) {}

    // [dato => ['local' => , 'visita' => ] o null] con lo de EnSuLiga::de; null si a un equipo le falta su liga
    public static function calcular(array $enSuLiga): ?array
    {
        $l = $enSuLiga['local']['vistas']['casa'] ?? null;
        $v = $enSuLiga['visita']['vistas']['fuera'] ?? null;

        if (! $l || ! $v) {
            return null;
        }

        $r = [];

        foreach (self::DATOS as $dato) {
            $a = $l['datos'][$dato];
            $b = $v['datos'][$dato];
            $r[$dato] = $a && $b ? [
                'local' => round(($a['favor'] + $b['contra']) / 2, 2),
                'visita' => round(($b['favor'] + $a['contra']) / 2, 2),
            ] : null;
        }

        return $r;
    }

    // Partidos de copa por jugar en los próximos días: se guarda (o se rehace) su referencia, hasta el inicio
    public function guardarProximos(?Carbon $ahora = null): array
    {
        $ahora ??= now();
        $cuenta = ['guardados' => 0, 'sin_datos' => 0];

        foreach ($this->copasPorJugar($ahora) as $f) {
            $enSuLiga = $this->enSuLiga->de($f);
            $r = self::calcular($enSuLiga);

            if (! $r) {
                $cuenta['sin_datos']++;

                continue;
            }

            $valores = ['partidos_local' => $enSuLiga['local']['vistas']['casa']['partidos'],
                'partidos_visita' => $enSuLiga['visita']['vistas']['fuera']['partidos'],
                'datos_hasta' => $f->kickoff_at, 'calculado_en' => $ahora];

            foreach ($r as $dato => $x) {
                $valores["{$dato}_local"] = $x['local'] ?? null;
                $valores["{$dato}_visita"] = $x['visita'] ?? null;
            }

            ReferenciaLigas::updateOrCreate(['fixture_id' => $f->id], $valores);
            $cuenta['guardados']++;
        }

        return $cuenta;
    }

    // Partidos ya jugados con referencia: lo que pasó, solo con datos reales (lo que falta queda vacío y se completa
    // cuando llegue)
    public function guardarLoQuePaso(): int
    {
        $cambiados = 0;

        ReferenciaLigas::with('fixture.stats')->whereHas('fixture', fn ($q) => $q->whereIn('status', ['FT', 'AET', 'PEN']))
            ->where(fn ($q) => $q->whereNull('real_goles')->orWhereNull('real_corners')->orWhereNull('real_remates')
                ->orWhereNull('real_remates_a_puerta')->orWhereNull('real_tarjetas'))
            ->get()->each(function (ReferenciaLigas $r) use (&$cambiados) {
                $real = self::loQuePaso($r->fixture);
                $nuevos = array_filter($real, fn ($v, $dato) => $v !== null && $r->{"real_{$dato}"} === null, ARRAY_FILTER_USE_BOTH);

                if ($nuevos) {
                    $r->update(array_combine(array_map(fn ($d) => "real_{$d}", array_keys($nuevos)), $nuevos));
                    $cambiados++;
                }
            });

        return $cambiados;
    }

    // [dato => total real del partido o null]: goles del marcador (90 minutos); lo demás de fixture_stats de los dos
    public static function loQuePaso(Fixture $f): array
    {
        $real = [];

        foreach (EnSuLiga::DATOS as $dato => [, $columnas]) {
            $n = CasaYFuera::numeros($f, $f->home_team_id, $columnas);
            $real[$dato] = $n && $f->home_goals !== null && $f->away_goals !== null ? $n['favor'] + $n['contra'] : null;
        }

        return $real;
    }

    private function copasPorJugar(Carbon $ahora): Collection
    {
        return Fixture::with('season.competition')->where('status', 'NS')
            ->whereBetween('kickoff_at', [$ahora, $ahora->copy()->addDays(config('presentacion.referencia_ligas.dias'))])
            ->whereHas('season.competition', fn ($q) => $q->where('type', 'copa'))->orderBy('kickoff_at')->get();
    }
}
