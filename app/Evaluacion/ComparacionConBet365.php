<?php

namespace App\Evaluacion;

use App\Models\OddsReference;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 5: el modelo contra Bet365, solo como vara de medir. Las cuotas nunca entran al modelo ni a los
// niveles: esta clase está fuera de app/Futbol, solo lee lo ya guardado en examen_opciones y no escribe nada.
// La cuota trae el margen de la casa: 1 / cuota se reparte para que las opciones de cada mercado sumen 1.
// Solo hay cuotas de 1X2 y de más/menos 2.5 (en las ligas de los archivos new/, solo 1X2 y de cierre).
final class ComparacionConBet365
{
    // Mercados con cuota: mercado del modelo => [mercado de la cuota, opciones que debe tener]
    public const MERCADOS = ['1x2' => ['1x2', 3], 'goles_2.5' => ['goles_2.5', 2]];

    // Una fila por partido y mercado con: grupo, periodo, mercado, brier del modelo y de Bet365 (suma de las opciones
    // del 1X2; la opción guardada en más/menos 2.5), si acertó el favorito de cada uno y si tienen el mismo favorito.
    // Solo partidos con el pronóstico del modelo y todas las cuotas de ese mercado.
    // En más/menos 2.5 solo está guardado el lado del modelo: el favorito de Bet365 es el lado de 50 % o más.
    public function porPartido(): array
    {
        return array_map(fn ($f) => (array) $f, DB::select(self::opciones()."
            SELECT grupo, periodo, mercado, fixture_id,
                SUM((probabilidad - paso) * (probabilidad - paso)) AS brier_modelo,
                SUM((casa - paso) * (casa - paso)) AS brier_casa,
                MAX(CASE WHEN orden_modelo = 1 THEN paso END) AS acierto_modelo,
                CASE WHEN mercado = '1x2' THEN MAX(CASE WHEN orden_casa = 1 THEN paso END)
                    ELSE MAX(CASE WHEN casa >= 0.5 THEN paso ELSE 1 - paso END) END AS acierto_casa,
                CASE WHEN mercado = '1x2' THEN MAX(CASE WHEN orden_modelo = 1 AND orden_casa = 1 THEN 1 ELSE 0 END)
                    ELSE MAX(CASE WHEN casa >= 0.5 THEN 1 ELSE 0 END) END AS mismo_favorito
            FROM unidas
            GROUP BY grupo, periodo, mercado, fixture_id"));
    }

    // Opciones con nivel Alta o Media-alta (u otros), cada una con la probabilidad del modelo y la de Bet365.
    // Una fila por partido, mercado y nivel: n, suma de lo que dijo cada uno, de lo que pasó y de los Brier.
    public function porNivel(array $niveles): array
    {
        $lista = implode(', ', array_map(fn ($n) => DB::getPdo()->quote($n), $niveles));

        return array_map(fn ($f) => (array) $f, DB::select(self::opciones()."
            SELECT periodo, mercado, nivel, fixture_id, COUNT(*) AS n,
                SUM(probabilidad) AS dijo_modelo, SUM(casa) AS dijo_casa, SUM(paso) AS paso,
                SUM((probabilidad - paso) * (probabilidad - paso)) AS brier_modelo,
                SUM((casa - paso) * (casa - paso)) AS brier_casa
            FROM unidas
            WHERE nivel IN ({$lista})
            GROUP BY periodo, mercado, nivel, fixture_id"));
    }

    // Opciones del modelo con la probabilidad de Bet365 sin margen, y el orden de cada uno dentro del partido
    private static function opciones(): string
    {
        return "WITH cuotas AS (
                SELECT fixture_id, market, selection,
                    (1.0 / odd) / SUM(1.0 / odd) OVER (PARTITION BY fixture_id, market) AS casa,
                    COUNT(*) OVER (PARTITION BY fixture_id, market) AS cuantas
                FROM odds_reference
                WHERE bookmaker = 'Bet365' AND odd > 1 AND ".OddsReference::preferida()."
            ),
            modelo AS (
                SELECT fixture_id, grupo, periodo, nivel, probabilidad, CASE WHEN paso THEN 1.0 ELSE 0.0 END AS paso,
                    CASE WHEN mercado = '1x2' THEN '1x2' ELSE 'goles_2.5' END AS mercado,
                    CASE WHEN mercado = '1x2' THEN opcion WHEN opcion = 'mas_2.5' THEN 'mas' ELSE 'menos' END AS lado
                FROM examen_opciones
                WHERE variante = 'oficial' AND paso IS NOT NULL
                    AND (mercado = '1x2' OR (mercado = 'goles' AND opcion IN ('mas_2.5', 'menos_2.5')))
            ),
            unidas AS (
                SELECT m.*, c.casa,
                    ROW_NUMBER() OVER (PARTITION BY m.fixture_id, m.mercado ORDER BY m.probabilidad DESC) AS orden_modelo,
                    ROW_NUMBER() OVER (PARTITION BY m.fixture_id, m.mercado ORDER BY c.casa DESC) AS orden_casa
                FROM modelo m
                JOIN cuotas c ON c.fixture_id = m.fixture_id AND c.market = m.mercado AND c.selection = m.lado
                WHERE c.cuantas = CASE WHEN m.mercado = '1x2' THEN 3 ELSE 2 END
            )";
    }

    // Promedio y error estándar de una lista (un valor por partido): [promedio, error estándar]
    public static function promedio(array $valores): array
    {
        $n = count($valores);

        if ($n === 0) {
            return [NAN, NAN];
        }

        $media = array_sum($valores) / $n;
        $varianza = $n > 1 ? array_sum(array_map(fn ($v) => ($v - $media) ** 2, $valores)) / ($n - 1) : NAN;

        return [$media, sqrt($varianza / $n)];
    }
}
