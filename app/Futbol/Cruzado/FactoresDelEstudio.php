<?php

namespace App\Futbol\Cruzado;

use App\Models\Competition;
use App\Models\Fixture;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Factores de liga y de competición para pronosticar.
// Se ajustan una sola vez con las copas de 2022/23 y 2023/24 y quedan fijos:
// las copas 2024/25 son examen y nunca entran en el ajuste.
final class FactoresDelEstudio
{
    public function __construct(private HistorialDeCopas $copas, private AjusteCruzado $ajuste) {}

    public function factores(bool $recalcular = false): FactoresCruzados
    {
        $p = ParametrosCruzados::desdeConfig();
        $hasta = self::hasta();
        $llave = $this->llave();

        if ($recalcular) {
            Cache::forget($llave);
        }

        // Se guarda como arreglo: la caché no reconstruye objetos
        $datos = Cache::rememberForever($llave, function () use ($p, $hasta) {
            // Carga los partidos de todas las ligas de los equipos de copa: no cabe en los 128 MB de PHP
            self::masMemoria();
            [$partidos] = $this->copas->partidos($hasta);

            return get_object_vars($this->ajuste->ajustar($partidos, $hasta->getTimestamp(), $p));
        });

        return new FactoresCruzados(...$datos);
    }

    // Cambia si cambia un parámetro o los datos anteriores a los exámenes: así la caché se renueva sola
    public function llave(): string
    {
        return 'modelo.cruzado.'.md5(json_encode([
            get_object_vars(ParametrosCruzados::desdeConfig()),
            self::hasta()->getTimestamp(),
            // También usa la fuerza de cada equipo en su liga y la lista de copas
            config('modelo.cruzado'),
            config('modelo.parametros'),
            config('ligas.copas_cruzado'),
            $this->huellaDeDatos(),
        ]));
    }

    // Resumen de los partidos (copas y ligas) anteriores a los exámenes y de las competiciones.
    // Cambia si se agrega, borra o corrige un partido: la cantidad, la última modificación y unas sumas
    // de equipos, goles y temporadas (por si una corrección no tocó la fecha de modificación).
    public function huellaDeDatos(): array
    {
        $partidos = Fixture::query()->toBase()
            ->where('kickoff_at', '<', self::hasta())
            ->selectRaw('count(*) as partidos, max(updated_at) as modificado, sum(home_team_id) as locales,
                sum(away_team_id) as visitantes, sum(coalesce(home_goals, 0)) as goles_local,
                sum(coalesce(away_goals, 0)) as goles_visita, sum(season_id) as temporadas')
            ->first();
        $competiciones = Competition::query()->toBase()->selectRaw('count(*) as competiciones, max(updated_at) as modificado')->first();

        // Mismo formato en cualquier base (unas devuelven números y otras texto)
        return array_map('strval', [...(array) $partidos, 'competiciones' => $competiciones->competiciones, 'competiciones_modificado' => $competiciones->modificado]);
    }

    // Sube el límite de memoria de PHP a 1 GB (nunca lo baja)
    public static function masMemoria(): void
    {
        $actual = (string) ini_get('memory_limit');
        $unidades = ['K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3];
        $bytes = (int) $actual * ($unidades[strtoupper(substr($actual, -1))] ?? 1);

        if ($actual !== '-1' && $bytes < 1024 ** 3) {
            ini_set('memory_limit', '1G');
        }
    }

    private static function hasta(): Carbon
    {
        return Carbon::parse(config('modelo.examenes_desde'), 'UTC');
    }
}
