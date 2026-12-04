<?php

namespace App\Evaluacion;

use App\Models\OddsReference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Fase 5, paso 6: práctica automática (el "apostador fantasma"). Fuera de app/Futbol: el modelo nunca la usa.
// 1. Elige solo con el sistema: cada opción de 1X2 y de más/menos 2.5 con nivel Media o más, del último pronóstico
//    guardado antes del inicio de cada partido terminado. Aquí no se lee ninguna cuota.
// 2. Después, a lo ya elegido le busca la cuota Bet365 del CSV (la de antes del partido; si falta, la de cierre) para
//    medir la ganancia con 1 unidad fija. Sin cuota, queda "sin cuota" (no se inventa).
// Escribe solo en su tabla (practica_automatica). Correrla otra vez no duplica nada.
final class PracticaAutomatica
{
    // Opción del pronóstico => [mercado, opción] en odds_reference
    private const EN_LAS_CUOTAS = [
        '1x2' => ['local' => ['1x2', 'local'], 'empate' => ['1x2', 'empate'], 'visita' => ['1x2', 'visita']],
        'goles' => ['mas_2.5' => ['goles_2.5', 'mas'], 'menos_2.5' => ['goles_2.5', 'menos']],
    ];

    // Devuelve ['opciones' => cuántas hay ahora, 'nuevas' => cuántas se agregaron, 'sin_cuota' => cuántas no tienen]
    public function registrar(?Carbon $ahora = null): array
    {
        $elegidas = $this->elegir($ahora ?? now());
        $cuotas = $this->cuotas(array_values(array_unique(array_column($elegidas, 'fixture_id'))));

        return DB::transaction(function () use ($elegidas, $cuotas) {
            $antes = DB::table('practica_automatica')->count();
            $hora = now();
            $filas = [];

            foreach ($elegidas as $e) {
                [$mercado, $opcion] = self::EN_LAS_CUOTAS[$e['market']][$e['selection']];
                $cuota = $cuotas[$e['fixture_id']][$mercado][$opcion]['antes'] ?? null;
                $momento = $cuota ? 'antes' : null;

                if (! $cuota && isset($cuotas[$e['fixture_id']][$mercado][$opcion]['cierre'])) {
                    $cuota = $cuotas[$e['fixture_id']][$mercado][$opcion]['cierre'];
                    $momento = 'cierre';
                }

                $filas[] = $e + [
                    'units' => 1,
                    'odd' => $cuota,
                    'odd_moment' => $momento,
                    'profit' => self::ganancia($e['outcome'], $cuota),
                    'created_at' => $hora,
                    'updated_at' => $hora,
                ];
            }

            // Lo que ya no cumple la regla (por ejemplo, un resultado corregido) se quita
            $quedan = array_map(fn ($f) => "{$f['fixture_id']}|{$f['market']}|{$f['selection']}", $filas);
            DB::table('practica_automatica')->get(['id', 'fixture_id', 'market', 'selection'])
                ->reject(fn ($r) => in_array("{$r->fixture_id}|{$r->market}|{$r->selection}", $quedan, true))
                ->each(fn ($r) => DB::table('practica_automatica')->where('id', $r->id)->delete());

            foreach (array_chunk($filas, 500) as $grupo) {
                DB::table('practica_automatica')->upsert($grupo, ['fixture_id', 'market', 'selection'], [
                    'prediction_id', 'model_version', 'confidence', 'probability', 'usual', 'outcome', 'units',
                    'odd', 'odd_moment', 'profit', 'updated_at',
                ]);
            }

            $ahoraHay = DB::table('practica_automatica')->count();

            return [
                'opciones' => $ahoraHay,
                'nuevas' => max(0, $ahoraHay - $antes),
                'sin_cuota' => DB::table('practica_automatica')->whereNull('odd')->count(),
            ];
        });
    }

    // Paso 1, solo con el sistema. Partidos ya jugados y marcados por el historial; de cada uno, el último pronóstico
    // guardado antes del inicio (sin mirar el futuro). Las opciones "sin datos" o pendientes no entran.
    public function elegir(Carbon $ahora): array
    {
        $niveles = config('apuestas.practica_automatica.niveles');

        $ultimos = DB::table('predictions as p')
            ->join('fixtures as f', 'f.id', '=', 'p.fixture_id')
            ->whereColumn('p.updated_at', '<', 'f.kickoff_at')
            ->where('f.kickoff_at', '>=', Carbon::parse(config('apuestas.practica_automatica.desde'), 'UTC'))
            ->where('f.kickoff_at', '<', $ahora)
            ->orderBy('p.fixture_id')->orderByDesc('p.updated_at')->orderByDesc('p.id')
            ->get(['p.id', 'p.fixture_id', 'p.model_version'])
            ->unique('fixture_id');

        $elegidas = [];

        foreach ($ultimos->chunk(500) as $grupo) {
            $porId = $grupo->keyBy('id');
            $opciones = DB::table('prediction_markets')
                ->whereIn('prediction_id', $porId->keys())
                ->whereIn('confidence', $niveles)
                ->whereIn('outcome', ['acierto', 'fallo', 'anulada'])
                ->where(fn ($q) => $q->where('market', '1x2')->orWhere(fn ($q) => $q->where('market', 'goles')->whereIn('selection', ['mas_2.5', 'menos_2.5'])))
                ->orderBy('prediction_id')->orderBy('market')->orderBy('selection')
                ->get(['prediction_id', 'market', 'selection', 'confidence', 'probability', 'usual', 'outcome']);

            foreach ($opciones as $o) {
                $pronostico = $porId[$o->prediction_id];
                $elegidas[] = [
                    'fixture_id' => $pronostico->fixture_id,
                    'prediction_id' => $o->prediction_id,
                    'model_version' => $pronostico->model_version,
                    'market' => $o->market,
                    'selection' => $o->selection,
                    'confidence' => $o->confidence,
                    'probability' => $o->probability,
                    'usual' => $o->usual,
                    'outcome' => $o->outcome,
                ];
            }
        }

        return $elegidas;
    }

    // Ganancia de 1 unidad: acierto = cuota − 1, fallo = −1, anulada = 0. Sin cuota no hay ganancia.
    public static function ganancia(string $resultado, ?float $cuota): ?float
    {
        if ($cuota === null) {
            return null;
        }

        return match ($resultado) {
            'acierto' => round($cuota - 1, 3),
            'fallo' => -1.0,
            default => 0.0,
        };
    }

    // Paso 2, después de elegir: [partido][mercado][opción]['antes' | 'cierre'] = cuota Bet365
    private function cuotas(array $partidos): array
    {
        $cuotas = [];

        foreach (array_chunk($partidos, 500) as $grupo) {
            $filas = OddsReference::whereIn('fixture_id', $grupo)->where('bookmaker', 'Bet365')
                ->whereIn('market', ['1x2', 'goles_2.5'])->where('odd', '>', 1)
                ->get(['fixture_id', 'market', 'selection', 'moment', 'odd']);

            foreach ($filas as $c) {
                $cuotas[$c->fixture_id][$c->market][$c->selection][$c->moment] = (float) $c->odd;
            }
        }

        return $cuotas;
    }
}
