<?php

namespace App\Evaluacion;

use App\Models\OddsReference;
use App\Services\Historial\PronosticosEnVivo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Fase 5, paso 6: práctica automática (el "apostador fantasma"). Fuera de app/Futbol: el modelo nunca la usa.
// 1. Elige solo con el sistema: cada opción de 1X2 y de más/menos 2.5 con los niveles de la regla de su fecha
//    (ReglasDelFantasma), del pronóstico en vivo de cada partido terminado. Aquí no se lee ninguna cuota.
// 2. Después, a lo ya elegido le busca la cuota Bet365 del CSV (la de antes del partido; si falta, la de cierre) para
//    medir la ganancia con 1 unidad fija. Sin cuota, queda "sin cuota" (no se inventa).
// Lo apostado queda fijo: una fila nunca cambia de partido, opción, pronóstico, versión, nivel ni probabilidad, y nunca
// se borra. Solo cambian el resultado (si el historial lo corrige; "sin datos" o "fuera de tiempo" = anulada) y la cuota
// (si llega la que faltaba o la de antes en vez de la de cierre), y con ellos la ganancia. Cada cambio se anota en
// practica_automatica_cambios. Escribe solo en sus tablas. Correrla otra vez no duplica nada.
final class PracticaAutomatica
{
    // Opción del pronóstico => [mercado, opción] en odds_reference
    private const EN_LAS_CUOTAS = [
        '1x2' => ['local' => ['1x2', 'local'], 'empate' => ['1x2', 'empate'], 'visita' => ['1x2', 'visita']],
        'goles' => ['mas_2.5' => ['goles_2.5', 'mas'], 'menos_2.5' => ['goles_2.5', 'menos']],
    ];

    // Resultado del historial que ya no se puede medir => motivo (la fila queda anulada)
    private const SIN_RESULTADO = ['sin_datos' => 'sin_datos', 'fuera_de_tiempo' => 'fuera_de_tiempo'];

    // Devuelve ['opciones' => cuántas hay ahora, 'nuevas' => cuántas se agregaron, 'cambios' => cuántos cambios se
    // anotaron, 'sin_cuota' => cuántas no tienen]
    public function registrar(?Carbon $ahora = null): array
    {
        $ahora ??= now();

        return DB::transaction(function () use ($ahora) {
            ReglasDelFantasma::comprobar($ahora);
            $elegidas = $this->elegir($ahora);
            $ya = DB::table('practica_automatica')->get()->keyBy(fn ($r) => "{$r->fixture_id}|{$r->market}|{$r->selection}");
            $cuotas = $this->cuotas(array_values(array_unique([...array_column($elegidas, 'fixture_id'), ...$ya->pluck('fixture_id')->all()])));
            // Un partido ya apostado solo suma opciones de su mismo pronóstico (por ejemplo, una que se marcó después)
            $pronosticoDe = $ya->pluck('prediction_id', 'fixture_id');
            $hora = now();
            $nuevas = [];

            foreach ($elegidas as $e) {
                $clave = "{$e['fixture_id']}|{$e['market']}|{$e['selection']}";

                if ($ya->has($clave) || (int) ($pronosticoDe[$e['fixture_id']] ?? $e['prediction_id']) !== (int) $e['prediction_id']) {
                    continue;
                }

                [$cuota, $momento] = $this->cuota($cuotas, $e['fixture_id'], $e['market'], $e['selection']);
                $nuevas[] = $e + ['units' => 1, 'odd' => $cuota, 'odd_moment' => $momento,
                    'profit' => self::ganancia($e['outcome'], $cuota), 'created_at' => $hora, 'updated_at' => $hora];
            }

            foreach (array_chunk($nuevas, 500) as $grupo) {
                DB::table('practica_automatica')->insert($grupo);
            }

            $cambios = $this->corregir($ya, $cuotas, $hora);

            return [
                'opciones' => DB::table('practica_automatica')->count(),
                'nuevas' => count($nuevas),
                'cambios' => $cambios,
                'sin_cuota' => DB::table('practica_automatica')->whereNull('odd')->count(),
            ];
        });
    }

    public function __construct(private PronosticosEnVivo $enVivo) {}

    // Lo ya apostado: solo el resultado (el del historial en su propio pronóstico) y la cuota pueden cambiar, y con ellos
    // la ganancia. Cada campo que cambia se anota con su motivo. Devuelve cuántos cambios se anotaron.
    private function corregir(Collection $ya, array $cuotas, Carbon $hora): int
    {
        $historial = DB::table('prediction_markets')->whereIn('prediction_id', $ya->pluck('prediction_id')->unique()->values())
            ->get(['prediction_id', 'market', 'selection', 'outcome'])
            ->keyBy(fn ($m) => "{$m->prediction_id}|{$m->market}|{$m->selection}");
        $anotados = 0;

        foreach ($ya as $fila) {
            $cambios = [];
            $marca = $historial->get("{$fila->prediction_id}|{$fila->market}|{$fila->selection}");
            // Sin marcar todavía (pendiente): se espera
            [$resultado, $motivo] = match (true) {
                $marca === null => ['anulada', 'opcion_quitada'],
                $marca->outcome === null => [$fila->outcome, null],
                isset(self::SIN_RESULTADO[$marca->outcome]) => ['anulada', self::SIN_RESULTADO[$marca->outcome]],
                default => [$marca->outcome, 'resultado_corregido'],
            };

            if ($resultado !== $fila->outcome) {
                $cambios['outcome'] = [$fila->outcome, $resultado, $motivo];
            }

            // La cuota que faltaba, o la de antes del partido en lugar de la de cierre
            [$cuota, $momento] = $this->cuota($cuotas, $fila->fixture_id, $fila->market, $fila->selection);
            $odd = $fila->odd === null ? null : (float) $fila->odd;

            if ($cuota !== null && ($fila->odd_moment === null || ($fila->odd_moment === 'cierre' && $momento === 'antes'))) {
                $porQue = $fila->odd_moment === null ? 'llego_la_cuota' : 'llego_la_de_antes';
                $cambios['odd'] = [$odd, $cuota, $porQue];
                $cambios['odd_moment'] = [$fila->odd_moment, $momento, $porQue];
                $odd = $cuota;
            }

            if ($cambios === []) {
                continue;
            }

            $ganancia = self::ganancia($resultado, $odd);
            $antes = $fila->profit === null ? null : (float) $fila->profit;

            if ($ganancia !== $antes) {
                $cambios['profit'] = [$antes, $ganancia, ($cambios['outcome'] ?? $cambios['odd'])[2]];
            }

            DB::table('practica_automatica')->where('id', $fila->id)->update(['outcome' => $resultado, 'odd' => $odd,
                'odd_moment' => $cambios['odd_moment'][1] ?? $fila->odd_moment, 'profit' => $ganancia, 'updated_at' => $hora]);

            foreach ($cambios as $campo => [$de, $a, $porQue]) {
                DB::table('practica_automatica_cambios')->insert(['practica_automatica_id' => $fila->id, 'campo' => $campo,
                    'antes' => $de === null ? null : (string) $de, 'despues' => $a === null ? null : (string) $a,
                    'motivo' => $porQue, 'created_at' => $hora]);
                $anotados++;
            }
        }

        return $anotados;
    }

    // Paso 1, solo con el sistema. Partidos ya jugados y marcados por el historial; de cada uno, su pronóstico en vivo
    // (PronosticosEnVivo) y las opciones con los niveles de la regla de su fecha. Las opciones "sin datos" o pendientes
    // no entran (entran cuando el historial las marque). Cada una lleva la regla con la que se eligió.
    public function elegir(Carbon $ahora): array
    {
        $ultimos = $this->enVivo->ultimos($ahora);

        $elegidas = [];

        foreach ($ultimos->chunk(500) as $grupo) {
            $porId = $grupo->keyBy('id');
            $opciones = DB::table('prediction_markets')
                ->whereIn('prediction_id', $porId->keys())
                ->whereIn('outcome', ['acierto', 'fallo', 'anulada'])
                ->where(fn ($q) => $q->where('market', '1x2')->orWhere(fn ($q) => $q->where('market', 'goles')->whereIn('selection', ['mas_2.5', 'menos_2.5'])))
                ->orderBy('prediction_id')->orderBy('market')->orderBy('selection')
                ->get(['prediction_id', 'market', 'selection', 'confidence', 'probability', 'usual', 'outcome']);

            foreach ($opciones as $o) {
                $pronostico = $porId[$o->prediction_id];
                $regla = ReglasDelFantasma::para($pronostico->kickoff_at);

                if (! in_array($o->confidence, $regla['niveles'], true)) {
                    continue;
                }

                $elegidas[] = [
                    'fixture_id' => $pronostico->fixture_id,
                    'prediction_id' => $o->prediction_id,
                    'model_version' => $pronostico->model_version,
                    'market' => $o->market,
                    'selection' => $o->selection,
                    'confidence' => $o->confidence,
                    'probability' => $o->probability,
                    'usual' => $o->usual,
                    'regla' => json_encode($regla),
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

    // [cuota, 'antes' | 'cierre'] de una opción: la de antes del partido; si falta, la de cierre; si no hay, [null, null]
    private function cuota(array $cuotas, int $partido, string $mercado, string $opcion): array
    {
        [$m, $o] = self::EN_LAS_CUOTAS[$mercado][$opcion];

        foreach (['antes', 'cierre'] as $momento) {
            if (isset($cuotas[$partido][$m][$o][$momento])) {
                return [$cuotas[$partido][$m][$o][$momento], $momento];
            }
        }

        return [null, null];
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
