<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// "Lo destacado" del reporte: 3 a 5 frases armadas con reglas fijas (config/presentacion.php, 'destacado') a partir de
// los partidos ya guardados antes de este. Solo presentación: no usa el pronóstico, no cambia nada del modelo.
final class LoDestacado
{
    // Ganados en la mesa: no se jugaron de verdad (como en los patrones)
    private const EN_LA_MESA = ['AWD', 'WO'];

    // dato => [columnas de fixture_stats (null = goles del marcador), singular, plural, verbo]
    private const DATOS = [
        'goles' => [null, 'gol', 'goles', 'marcó'],
        'corners' => [['corners'], 'córner', 'córners', 'tuvo'],
        'tarjetas' => [['yellow_cards', 'red_cards'], 'tarjeta', 'tarjetas', 'recibió'],
        'remates' => [['shots'], 'remate', 'remates', 'hizo'],
        'remates_a_puerta' => [['shots_on_target'], 'remate al arco', 'remates al arco', 'hizo'],
    ];

    // Nombre de cada dato en el ranking: a favor y en contra (las tarjetas del rival no se rankean)
    private const EN_EL_RANKING = [
        'goles' => ['goles marcados', 'goles recibidos'],
        'corners' => ['córners a favor', 'córners en contra'],
        'tarjetas' => ['tarjetas recibidas', null],
        'remates' => ['remates', 'remates en contra'],
        'remates_a_puerta' => ['remates al arco', 'remates al arco en contra'],
    ];

    // Lista de ['tipo' => , 'texto' => , 'detalle' => , 'puntaje' => ], de la más llamativa a la menos; [] si no hay
    public static function de(Fixture $partido): array
    {
        $c = config('presentacion.destacado');
        $antes = $partido->kickoff_at;
        $candidatas = [];

        foreach (['local' => $partido->homeTeam, 'visita' => $partido->awayTeam] as $lado => $equipo) {
            $temporada = self::temporadaDeLiga($equipo, $partido);

            if ($temporada) {
                $filas = self::filas(Fixture::with('stats')->where('season_id', $temporada->id), $antes);
                $candidatas[] = self::frecuencia($equipo, $lado === 'local', $filas, $c['frecuencia']);
                $candidatas[] = self::ranking($equipo, $filas, $c['ranking']);
                $candidatas[] = self::xgPorRemate($equipo, $filas, $c['xg']);
                $candidatas[] = self::medioTiempo($equipo, $temporada, $antes, $c['medio_tiempo']);
            }

            $candidatas[] = self::racha($equipo, $lado === 'local', $antes, $c['racha']);
        }

        return collect($candidatas)->filter()
            ->sortByDesc('puntaje')
            // Una frase por tipo y equipo (ya viene así) y un tope por tipo, para que no se repita lo mismo
            ->groupBy('tipo')->flatMap(fn (Collection $g) => $g->take($c['maximo_por_tipo']))
            ->sortByDesc('puntaje')->take($c['maximo'])->values()->all();
    }

    // Temporada de liga del equipo: la del partido si es de liga; en copa, su liga de la temporada actual
    private static function temporadaDeLiga(Team $equipo, Fixture $partido): ?Season
    {
        if ($partido->season->competition->type === 'liga') {
            return $partido->season;
        }

        return Season::where('current', true)
            ->whereHas('competition', fn ($q) => $q->where('type', 'liga'))
            ->whereHas('fixtures', fn ($q) => $q->where(fn ($w) => $w->where('home_team_id', $equipo->id)->orWhere('away_team_id', $equipo->id))
                ->where('kickoff_at', '<', $partido->kickoff_at))
            ->orderByDesc('year')->first();
    }

    // Una fila por equipo y partido jugado antes del corte, vista desde ese equipo
    private static function filas($consulta, Carbon $antes): Collection
    {
        return $consulta->where('kickoff_at', '<', $antes)
            ->whereNotNull('home_goals')->whereNotNull('away_goals')
            ->whereNotIn('status', self::EN_LA_MESA)
            ->orderBy('kickoff_at')->get()
            ->flatMap(fn (Fixture $f) => [self::fila($f, true), self::fila($f, false)]);
    }

    private static function fila(Fixture $f, bool $casa): array
    {
        [$equipo, $rival] = $casa ? [$f->home_team_id, $f->away_team_id] : [$f->away_team_id, $f->home_team_id];
        [$gf, $gc] = $casa ? [$f->home_goals, $f->away_goals] : [$f->away_goals, $f->home_goals];
        [$hf, $hc] = $casa ? [$f->home_goals_ht, $f->away_goals_ht] : [$f->away_goals_ht, $f->home_goals_ht];
        $stats = $f->relationLoaded('stats') ? $f->stats : collect();
        $favor = $contra = [];

        foreach (self::DATOS as $dato => [$columnas]) {
            $favor[$dato] = $columnas === null ? $gf : self::suma($stats, $equipo, $columnas);
            $contra[$dato] = $columnas === null ? $gc : self::suma($stats, $rival, $columnas);
        }

        $propia = $stats->firstWhere('team_id', $equipo);

        return [
            'equipo' => $equipo, 'casa' => $casa, 'temporada' => $f->season_id,
            'favor' => $favor, 'contra' => $contra,
            'resultado' => $gf <=> $gc,
            'descanso' => $hf === null || $hc === null ? null : $hf <=> $hc,
            'xg' => $propia?->xg === null ? null : (float) $propia->xg,
            'remates' => $propia?->shots,
        ];
    }

    private static function suma(Collection $stats, int $equipo, array $columnas): ?int
    {
        $fila = $stats->firstWhere('team_id', $equipo);
        $suma = 0;

        foreach ($columnas as $columna) {
            if ($fila?->{$columna} === null) {
                return null;
            }
            $suma += (int) $fila->{$columna};
        }

        return $suma;
    }

    // "Tottenham hizo 16 remates o más en 6 de sus 8 partidos en casa": líneas del rango por equipo, solo si pasa en
    // 75 % o más (o 25 % o menos) y se aleja de lo que pasa en la liga en la misma condición
    private static function frecuencia(Team $equipo, bool $casa, Collection $filas, array $c): ?array
    {
        $mejor = null;
        $donde = $casa ? 'en casa' : 'fuera';

        foreach (self::DATOS as $dato => [, $uno, $varios, $verbo]) {
            $propios = $filas->where('equipo', $equipo->id)->where('casa', $casa)->pluck("favor.{$dato}")->filter(fn ($v) => $v !== null)->values();
            $liga = $filas->where('casa', $casa)->pluck("favor.{$dato}")->filter(fn ($v) => $v !== null)->values();
            $n = $propios->count();

            if ($n < $c['partidos_minimo'] || $liga->isEmpty()) {
                continue;
            }

            foreach (RangoDeLineas::lineas(config("presentacion.rango_de_lineas.{$dato}.equipo"), $propios->avg()) as $linea) {
                $k = $propios->filter(fn ($v) => $v > $linea)->count();
                $f = $k / $n;
                $fLiga = $liga->filter(fn ($v) => $v > $linea)->count() / $liga->count();
                $puntaje = abs($f - $fLiga);

                // Con el mismo puntaje en el mismo dato, la línea más exigente: la más alta si pasa casi siempre
                $empata = $mejor && $mejor['dato'] === $dato && $f >= $c['alto'] && abs($puntaje - $mejor['puntaje']) < 1e-9;

                if (($f < $c['alto'] && $f > $c['bajo']) || $puntaje < $c['sobre_liga'] || ($puntaje <= ($mejor['puntaje'] ?? 0) && ! $empata)) {
                    continue;
                }

                $cuanto = (int) ceil($linea).' '.((int) ceil($linea) === 1 ? $uno : $varios).' o más';
                $mejor = [
                    'tipo' => 'frecuencia',
                    'dato' => $dato,
                    'texto' => $k === 0
                        ? "{$equipo->name} no {$verbo} {$cuanto} en ninguno de sus {$n} partidos {$donde}"
                        : "{$equipo->name} {$verbo} {$cuanto} ".($f <= $c['bajo'] ? 'solo ' : '')."en {$k} de sus {$n} partidos {$donde}",
                    'detalle' => "{$n} partidos de liga; en la liga, ".Porcentaje::texto($fLiga),
                    'puntaje' => $puntaje,
                ];
            }
        }

        return $mejor;
    }

    // Puesto del equipo entre los de su liga por promedio por partido: solo top 3, top 5 o los 3 últimos
    private static function ranking(Team $equipo, Collection $filas, array $c): ?array
    {
        $mejor = null;

        foreach (self::EN_EL_RANKING as $dato => $nombres) {
            foreach (['favor' => $nombres[0], 'contra' => $nombres[1]] as $lado => $nombre) {
                if ($nombre === null) {
                    continue;
                }

                $promedios = $filas->groupBy('equipo')
                    ->map(fn (Collection $g) => $g->pluck("{$lado}.{$dato}")->filter(fn ($v) => $v !== null))
                    ->filter(fn (Collection $v) => $v->count() >= $c['partidos_minimo'])
                    ->map(fn (Collection $v) => ['promedio' => $v->avg(), 'partidos' => $v->count()])
                    ->sortByDesc('promedio');
                $puesto = $promedios->keys()->search($equipo->id);

                if ($puesto === false) {
                    continue;
                }

                $puesto++;
                $total = $promedios->count();
                [$grupo, $puntaje] = match (true) {
                    $puesto <= 3 => ['top 3', $c['puntaje']['top_3']],
                    $puesto <= 5 => ['top 5', $c['puntaje']['top_5']],
                    $puesto > $total - 3 => ['de los 3 con menos', $c['puntaje']['ultimos_3']],
                    default => [null, 0],
                };

                if ($grupo === null || $puntaje <= ($mejor['puntaje'] ?? 0)) {
                    continue;
                }

                $x = $promedios[$equipo->id];
                $mejor = [
                    'tipo' => 'ranking',
                    'texto' => ($puesto <= 5 ? ucfirst($grupo)." de la liga en {$nombre}" : "De los 3 con menos {$nombre} de la liga")
                        .": {$equipo->name}, {$puesto}.º de {$total} (".number_format($x['promedio'], 1).' por partido)',
                    'detalle' => "{$x['partidos']} partidos de liga",
                    'puntaje' => $puntaje,
                ];
            }
        }

        return $mejor;
    }

    // Goles esperados (xG) por remate, si hay xG: solo los 3 más altos o los 3 más bajos de la liga
    private static function xgPorRemate(Team $equipo, Collection $filas, array $c): ?array
    {
        $porEquipo = $filas->filter(fn ($f) => $f['xg'] !== null && $f['remates'])
            ->groupBy('equipo')
            ->filter(fn (Collection $g) => $g->count() >= $c['partidos_minimo'])
            ->map(fn (Collection $g) => ['valor' => $g->sum('xg') / $g->sum('remates'), 'partidos' => $g->count()])
            ->sortByDesc('valor');
        $puesto = $porEquipo->keys()->search($equipo->id);

        if ($puesto === false) {
            return null;
        }

        $puesto++;
        $total = $porEquipo->count();
        $alto = $puesto <= 3;

        if (! $alto && $puesto <= $total - 3) {
            return null;
        }

        $x = $porEquipo[$equipo->id];

        return [
            'tipo' => 'xg',
            'texto' => "{$equipo->name} genera ".number_format($x['valor'], 2).' goles esperados (xG) por remate: de los más '
                .($alto ? 'altos' : 'bajos')." de la liga ({$puesto}.º de {$total})",
            'detalle' => "{$x['partidos']} partidos de liga",
            'puntaje' => $c['puntaje'],
        ];
    }

    // Racha actual (todas las competiciones guardadas): victorias, sin perder, derrotas o sin ganar, de 4 o más
    private static function racha(Team $equipo, bool $casa, Carbon $antes, array $c): ?array
    {
        $filas = self::filas(Fixture::with('season')->where(fn ($q) => $q->where('home_team_id', $equipo->id)->orWhere('away_team_id', $equipo->id)), $antes)
            ->where('equipo', $equipo->id)->reverse()->values();
        $mejor = null;

        foreach (['' => $filas, $casa ? ' de local' : ' de visita' => $filas->where('casa', $casa)->values()] as $donde => $lista) {
            foreach ([
                'victorias seguidas' => fn ($r) => $r === 1,
                'partidos sin perder' => fn ($r) => $r >= 0,
                'derrotas seguidas' => fn ($r) => $r === -1,
                'partidos sin ganar' => fn ($r) => $r <= 0,
            ] as $nombre => $cumple) {
                $seguidos = $lista->takeWhile(fn ($f) => $cumple($f['resultado']));
                $n = $seguidos->count();
                // Con el mismo largo gana la primera (victorias antes que "sin perder"): la otra no dice nada nuevo
                $puntaje = $c['puntaje'] + $c['por_partido'] * ($n - $c['minimo']) + ($donde === '' ? 0 : $c['por_condicion']);

                if ($n < $c['minimo'] || $puntaje <= ($mejor['puntaje'] ?? 0)) {
                    continue;
                }

                $mejor = [
                    'tipo' => 'racha',
                    'texto' => "{$equipo->name}: {$n} {$nombre}{$donde}: {$seguidos->sum('favor.goles')} goles a favor y {$seguidos->sum('contra.goles')} en contra",
                    'detalle' => $donde === '' ? "{$n} partidos, todas las competiciones" : "{$n} partidos{$donde}, todas las competiciones",
                    'puntaje' => min($puntaje, $c['puntaje_maximo']),
                ];
            }
        }

        return $mejor;
    }

    // Qué hace cuando va perdiendo o ganando al descanso (liga, esta temporada y la anterior), si se aleja de la liga
    private static function medioTiempo(Team $equipo, Season $temporada, Carbon $antes, array $c): ?array
    {
        $anos = [$temporada->year - 1, $temporada->year];
        $deLiga = fn ($q) => $q->where('type', 'liga');
        $propias = self::filas(Fixture::query()->where(fn ($q) => $q->where('home_team_id', $equipo->id)->orWhere('away_team_id', $equipo->id))
            ->whereHas('season', fn ($q) => $q->whereIn('year', $anos)->whereHas('competition', $deLiga)), $antes)
            ->where('equipo', $equipo->id);
        $liga = self::filas(Fixture::query()->whereHas('season', fn ($q) => $q->whereIn('year', $anos)->where('competition_id', $temporada->competition_id)), $antes);
        $temporadas = implode(' y ', array_map(fn ($a) => $a.'/'.substr((string) ($a + 1), -2), $anos));
        $mejor = null;

        // situación => [resultado al descanso, qué se compara con la liga, cómo se dice]
        foreach ([
            'perdiendo' => [-1, fn ($r) => $r >= 0, 'no pierde'],
            'ganando' => [1, fn ($r) => $r === 1, 'gana'],
        ] as $situacion => [$descanso, $cuenta, $verbo]) {
            $casos = $propias->where('descanso', $descanso);
            $enLiga = $liga->where('descanso', $descanso);
            $n = $casos->count();

            if ($n < $c['casos_minimo'] || $enLiga->isEmpty()) {
                continue;
            }

            $tasa = $casos->filter(fn ($f) => $cuenta($f['resultado']))->count() / $n;
            $tasaLiga = $enLiga->filter(fn ($f) => $cuenta($f['resultado']))->count() / $enLiga->count();
            $puntaje = abs($tasa - $tasaLiga);

            if ($puntaje < $c['sobre_liga'] || $puntaje <= ($mejor['puntaje'] ?? 0)) {
                continue;
            }

            $g = $casos->where('resultado', 1)->count();
            $e = $casos->where('resultado', 0)->count();
            $mejor = [
                'tipo' => 'medio_tiempo',
                'texto' => "{$equipo->name}, cuando va {$situacion} al descanso: {$g} G · {$e} E · ".($n - $g - $e).' P',
                'detalle' => "{$n} partidos de liga, {$temporadas}; en la liga {$verbo} el ".Porcentaje::texto($tasaLiga),
                'puntaje' => $puntaje,
            ];
        }

        return $mejor;
    }
}
