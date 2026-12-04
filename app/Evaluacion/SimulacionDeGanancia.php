<?php

namespace App\Evaluacion;

use App\Models\OddsReference;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 10: simulación de ganancia con las cuotas Bet365 guardadas. Las cuotas nunca entran al modelo ni a los
// niveles: esta clase está fuera de app/Futbol, solo lee lo ya guardado (examen_opciones y odds_reference) y no
// escribe nada. Solo hay cuotas de 1X2 y de más/menos 2.5 (y solo en ligas: las copas no tienen).
final class SimulacionDeGanancia
{
    // Opciones del modelo con esos niveles que tienen cuota, en orden de fecha. Cada una: fixture_id, kickoff_at,
    // periodo, grupo, mercado ('1x2', 'mas_2.5' o 'menos_2.5'), opcion, nivel, probabilidad, paso (1 o 0),
    // cuota y casa (probabilidad de Bet365 sin margen).
    public function apuestas(array $niveles): array
    {
        $lista = implode(', ', array_map(fn ($n) => DB::getPdo()->quote($n), $niveles));

        return array_map(fn ($f) => (array) $f, DB::select(self::cuotas()."
            SELECT e.fixture_id, f.kickoff_at, e.periodo, e.grupo,
                CASE WHEN e.mercado = '1x2' THEN '1x2' ELSE e.opcion END AS mercado, e.opcion, e.nivel, e.probabilidad,
                CASE WHEN e.paso THEN 1 ELSE 0 END AS paso, c.odd AS cuota, c.casa
            FROM examen_opciones e
            JOIN fixtures f ON f.id = e.fixture_id
            JOIN cuotas c ON c.fixture_id = e.fixture_id
                AND c.market = CASE WHEN e.mercado = '1x2' THEN '1x2' ELSE 'goles_2.5' END
                AND c.selection = CASE WHEN e.mercado = '1x2' THEN e.opcion WHEN e.opcion = 'mas_2.5' THEN 'mas' ELSE 'menos' END
            WHERE e.variante = 'oficial' AND e.paso IS NOT NULL AND e.nivel IN ({$lista})
                AND (e.mercado = '1x2' OR (e.mercado = 'goles' AND e.opcion IN ('mas_2.5', 'menos_2.5')))
            ORDER BY f.kickoff_at, e.fixture_id, e.mercado, e.opcion"));
    }

    // El favorito de Bet365 (la cuota más baja) de cada partido de liga del estudio y los exámenes, en 1X2 y en
    // más/menos 2.5. Cada uno: fixture_id, kickoff_at, periodo, grupo, mercado ('1x2' o 'goles_2.5'), opcion,
    // cuota, casa y paso (con el marcador del partido: en liga no hay prórroga).
    public function favoritosDeBet365(): array
    {
        return array_map(fn ($f) => (array) $f, DB::select(self::cuotas().",
            partidos AS (
                SELECT DISTINCT fixture_id, periodo, grupo FROM examen_opciones
                WHERE variante = 'oficial' AND modelo = 'liga' AND mercado = '1x2' AND paso IS NOT NULL
            ),
            favoritos AS (
                SELECT c.*, ROW_NUMBER() OVER (PARTITION BY c.fixture_id, c.market ORDER BY c.odd, c.selection) AS orden
                FROM cuotas c
            )
            SELECT p.fixture_id, f.kickoff_at, p.periodo, p.grupo, x.market AS mercado, x.selection AS opcion,
                x.odd AS cuota, x.casa,
                CASE
                    WHEN x.market = '1x2' AND x.selection = 'local' THEN CASE WHEN f.home_goals > f.away_goals THEN 1 ELSE 0 END
                    WHEN x.market = '1x2' AND x.selection = 'empate' THEN CASE WHEN f.home_goals = f.away_goals THEN 1 ELSE 0 END
                    WHEN x.market = '1x2' THEN CASE WHEN f.home_goals < f.away_goals THEN 1 ELSE 0 END
                    WHEN x.selection = 'mas' THEN CASE WHEN f.home_goals + f.away_goals > 2.5 THEN 1 ELSE 0 END
                    ELSE CASE WHEN f.home_goals + f.away_goals < 2.5 THEN 1 ELSE 0 END
                END AS paso
            FROM partidos p
            JOIN fixtures f ON f.id = p.fixture_id
            JOIN favoritos x ON x.fixture_id = p.fixture_id AND x.orden = 1
            WHERE f.home_goals IS NOT NULL AND f.away_goals IS NOT NULL
            ORDER BY f.kickoff_at, p.fixture_id, x.market"));
    }

    // Cuotas Bet365 con todas las opciones del mercado, y la probabilidad de Bet365 sin margen
    private static function cuotas(): string
    {
        return "WITH todas AS (
                SELECT fixture_id, market, selection, odd,
                    (1.0 / odd) / SUM(1.0 / odd) OVER (PARTITION BY fixture_id, market) AS casa,
                    COUNT(*) OVER (PARTITION BY fixture_id, market) AS cuantas
                FROM odds_reference
                WHERE bookmaker = 'Bet365' AND odd > 1 AND market IN ('1x2', 'goles_2.5') AND ".OddsReference::preferida()."
            ),
            cuotas AS (
                SELECT * FROM todas WHERE cuantas = CASE WHEN market = '1x2' THEN 3 ELSE 2 END
            )";
    }
}
