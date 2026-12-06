<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// Duelo directo: los últimos enfrentamientos entre los dos equipos (todas las competiciones guardadas, desde 2021/22),
// la racha y los promedios. También dice si el partido es un derbi (lista de config/presentacion.php, 'derbis').
// Solo presentación: lee partidos ya jugados, no cambia nada del modelo.
final class DueloDirecto
{
    // Ganados en la mesa: no se jugaron de verdad (como en los patrones)
    private const EN_LA_MESA = ['AWD', 'WO'];

    // ¿Es uno de los derbis de la lista? (nombres como están guardados, en cualquier orden)
    public static function esDerbi(string $local, string $visita): bool
    {
        foreach (config('presentacion.derbis') as [$a, $b]) {
            if (($local === $a && $visita === $b) || ($local === $b && $visita === $a)) {
                return true;
            }
        }

        return false;
    }

    // ['partidos' => [...], 'rachas' => [textos], 'promedios' => [...]], o null si nunca se enfrentaron
    public static function de(Fixture $partido): ?array
    {
        $a = $partido->home_team_id;
        $b = $partido->away_team_id;
        $nombres = [$a => $partido->homeTeam->name, $b => $partido->awayTeam->name];

        $duelos = Fixture::with('stats', 'season.competition')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('home_team_id', $a)->where('away_team_id', $b))
                ->orWhere(fn ($w) => $w->where('home_team_id', $b)->where('away_team_id', $a)))
            ->where('kickoff_at', '<', $partido->kickoff_at)
            ->whereNotNull('home_goals')->whereNotNull('away_goals')
            ->whereNotIn('status', self::EN_LA_MESA)
            ->orderByDesc('kickoff_at')->get();

        if ($duelos->isEmpty()) {
            return null;
        }

        $ultimos = $duelos->take(config('presentacion.duelo_directo.mostrar'));

        return [
            'partidos' => $ultimos->map(fn (Fixture $f) => [
                'id' => $f->id,
                'fecha' => $f->kickoff_at->local(),
                'competicion' => $f->season->competition->name,
                'local' => $nombres[$f->home_team_id],
                'visita' => $nombres[$f->away_team_id],
                'marcador' => "{$f->home_goals}-{$f->away_goals}",
                'mt' => $f->home_goals_ht === null || $f->away_goals_ht === null ? null : "{$f->home_goals_ht}-{$f->away_goals_ht}",
                // Quién ganó ese partido: 'local', 'visita' o null si empataron
                'gano' => $f->home_goals === $f->away_goals ? null : ($f->home_goals > $f->away_goals ? 'local' : 'visita'),
            ])->values()->all(),
            'rachas' => self::rachas($duelos, $nombres),
            'promedios' => self::promedios($ultimos),
            'total' => $duelos->count(),
        ];
    }

    // "5 victorias seguidas del Arsenal", "Arsenal no pierde desde mayo de 2022", "3 empates seguidos"
    private static function rachas(Collection $duelos, array $nombres): array
    {
        $minimo = config('presentacion.duelo_directo.racha_minima');
        $ganador = fn (Fixture $f) => $f->home_goals === $f->away_goals ? null : ($f->home_goals > $f->away_goals ? $f->home_team_id : $f->away_team_id);
        $textos = [];

        foreach ($nombres as $id => $nombre) {
            $victorias = $duelos->takeWhile(fn ($f) => $ganador($f) === $id)->count();
            $sinPerder = $duelos->takeWhile(fn ($f) => in_array($ganador($f), [null, $id], true))->count();

            if ($victorias >= 2) {
                $textos[] = "{$victorias} victorias seguidas de {$nombre}";
            }

            // "No pierde" solo si dice algo más que las victorias (hubo empates en medio)
            if ($sinPerder >= $minimo && $sinPerder > $victorias) {
                $derrota = $duelos->get($sinPerder);
                $textos[] = $derrota
                    ? "{$nombre} no pierde desde ".self::mes($derrota->kickoff_at)." ({$sinPerder} duelos)"
                    : "{$nombre} no perdió ninguno de los {$sinPerder} duelos (desde 2021/22)";
            }
        }

        $empates = $duelos->takeWhile(fn ($f) => $ganador($f) === null)->count();

        if ($empates >= 2) {
            $textos[] = "{$empates} empates seguidos";
        }

        return $textos;
    }

    // Promedio por duelo de goles, córners y tarjetas (total del partido), con cuántos duelos tienen el dato
    private static function promedios(Collection $duelos): array
    {
        $salida = ['goles' => ['nombre' => 'Goles', 'promedio' => round($duelos->avg(fn ($f) => $f->home_goals + $f->away_goals), 1), 'partidos' => $duelos->count()]];

        foreach (['corners' => ['Córners', ['corners']], 'tarjetas' => ['Tarjetas', ['yellow_cards', 'red_cards']]] as $dato => [$nombre, $columnas]) {
            $totales = $duelos->map(function (Fixture $f) use ($columnas) {
                if ($f->stats->count() < 2) {
                    return null;
                }

                $suma = 0;

                foreach ($f->stats as $s) {
                    foreach ($columnas as $c) {
                        if ($s->{$c} === null) {
                            return null;
                        }
                        $suma += (int) $s->{$c};
                    }
                }

                return $suma;
            })->filter(fn ($v) => $v !== null);

            $salida[$dato] = $totales->isEmpty() ? null : ['nombre' => $nombre, 'promedio' => round($totales->avg(), 1), 'partidos' => $totales->count()];
        }

        return array_filter($salida);
    }

    private static function mes(Carbon $fecha): string
    {
        return $fecha->copy()->local()->locale('es')->translatedFormat('F \d\e Y');
    }
}
