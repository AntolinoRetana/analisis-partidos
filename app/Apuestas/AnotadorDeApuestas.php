<?php

namespace App\Apuestas;

use App\Futbol\Confianza\Nivel;
use App\Models\Bet;
use App\Models\BetSelection;
use App\Models\Prediction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Anota una apuesta (sencilla o fold) con la copia del pronóstico de ese momento. Si después el pronóstico se
// recalcula, la apuesta no cambia. La cuota la escribe el usuario: solo se guarda para medir la ganancia.
// Práctica: Media o más, 1 o 0.5 unidades, bloquea al pasar los límites o el máximo del fold.
// Real (registro): lo que de verdad se apostó; nada bloquea, lo que pasa de las reglas queda marcado.
final class AnotadorDeApuestas
{
    public function __construct(private AjustesDeApuestas $ajustes, private LimitesDePerdida $limites) {}

    /**
     * $selecciones: [['pronostico' => Prediction, 'mercado' => , 'opcion' => , 'cuota' => ], ...]
     * o, sin pronóstico (solo real): [['descripcion' => , 'cuota' => ]].
     * $cuanto: en práctica, unidades (1 o 0.5); en real, el monto apostado.
     */
    public function anotar(User $usuario, string $modo, array $selecciones, float $cuanto): Bet
    {
        return DB::transaction(function () use ($usuario, $modo, $selecciones, $cuanto) {
            // Dos anotaciones a la vez no pasan juntas el límite
            User::whereKey($usuario->id)->lockForUpdate()->first();

            $real = $modo === Bet::REAL;
            $ajustes = $this->ajustes->vigentes($usuario)
                ?? throw self::error('Antes de anotar, guarda tus ajustes de apuestas (banca y límites).');
            $unidad = AjustesDeApuestas::unidad($ajustes, $real)
                ?? throw self::error('Para anotar apuestas reales, pon tu banca real en los ajustes de apuestas.');
            $avisos = [];
            $filas = [];

            foreach ($selecciones as $s) {
                $filas[] = $this->copia($usuario, $s, $real, $avisos);
            }

            $this->revisarFold($filas, $real, $ajustes->fold_max, $avisos);
            [$unidades, $monto] = $this->cuanto($cuanto, $unidad, $real, $avisos);

            foreach (LimitesDePerdida::PERIODOS as $periodo => $campo) {
                $usadas = $this->limites->usadas($usuario, $modo, $periodo);

                if ($usadas + $unidades <= $ajustes->$campo + 1e-9) {
                    continue;
                }

                if (! $real) {
                    throw self::error(self::textoDeLimite($periodo, $ajustes->$campo, $usadas));
                }

                $avisos[] = "limite_{$periodo}";
            }

            $apuesta = Bet::create([
                'user_id' => $usuario->id,
                'mode' => $modo,
                'units' => $unidades,
                'unit_value' => $unidad,
                'stake' => $monto,
                'odd' => round(array_product(array_column($filas, 'odd')), 3),
                'warnings' => $avisos === [] ? null : array_values(array_unique($avisos)),
                'placed_at' => now(),
            ]);
            $apuesta->selections()->createMany($filas);

            return $apuesta;
        });
    }

    // Copia de una selección: lo que decía el pronóstico guardado al anotarla
    private function copia(User $usuario, array $s, bool $real, array &$avisos): array
    {
        $cuota = self::cuota($s['cuota']);

        if (! isset($s['pronostico'])) {
            if (! $real) {
                throw self::error('En práctica solo se anotan opciones del pronóstico.');
            }

            $avisos[] = 'sin_pronostico';

            return ['description' => mb_substr(trim($s['descripcion']), 0, 200), 'odd' => $cuota];
        }

        /** @var Prediction $p */
        $p = $s['pronostico'];
        $partido = $p->fixture;

        if (! OpcionesParaAnotar::porJugar($partido)) {
            throw self::error('El partido ya empezó: no se puede anotar.');
        }

        $m = $p->markets()->where('market', $s['mercado'])->where('selection', $s['opcion'])->first()
            ?? throw self::error('Esa opción ya no está en el pronóstico: vuelve a cargar la página.');

        if ($m->confidence === null) {
            throw self::error('Esta opción no lleva nivel (marcador exacto o doblete).'
                .($real ? ' Anótala como selección sin pronóstico.' : ''));
        }

        // En práctica, la misma opción del mismo partido no se anota dos veces mientras siga pendiente (inflaría las
        // estadísticas). En real sí: es el registro de lo que se apostó.
        if (! $real && $this->yaAnotada($usuario, $partido->id, $m->market, $m->selection)) {
            throw self::error('Ya anotaste esta opción en práctica.');
        }

        if (Nivel::from($m->confidence) === Nivel::Baja) {
            if (! $real) {
                throw self::error('En práctica solo se anotan opciones de nivel Media o más.');
            }

            $avisos[] = 'nivel_baja';
        }

        return [
            'fixture_id' => $partido->id,
            'prediction_id' => $p->id,
            'market' => $m->market,
            'selection' => $m->selection,
            'probability' => $m->probability,
            'confidence' => $m->confidence,
            'usual' => $m->usual,
            'model_version' => $p->model_version,
            'odd' => $cuota,
        ];
    }

    // ¿Hay una apuesta de práctica pendiente del usuario con esta opción (sola o dentro de un fold)?
    private function yaAnotada(User $usuario, int $partido, string $mercado, string $opcion): bool
    {
        return BetSelection::where(['fixture_id' => $partido, 'market' => $mercado, 'selection' => $opcion])
            ->whereHas('bet', fn ($q) => $q->where('user_id', $usuario->id)->where('mode', Bet::PRACTICA)->whereNull('settled_at'))
            ->exists();
    }

    // Un fold: partidos distintos y, en práctica, no más que el máximo de los ajustes
    private function revisarFold(array $filas, bool $real, int $maximo, array &$avisos): void
    {
        $partidos = array_filter(array_column($filas, 'fixture_id'));

        if (count($partidos) !== count(array_unique($partidos))) {
            throw self::error('Un fold no puede tener dos opciones del mismo partido.');
        }

        $n = count($filas);

        if ($n === 0) {
            throw self::error('Elige al menos una opción.');
        }

        if ($real && $n > config('apuestas.fold_sin_aviso')) {
            $avisos[] = 'fold_grande';
        } elseif (! $real && $n > $maximo) {
            throw self::error("Tu fold de práctica puede tener hasta {$maximo} selecciones.");
        }
    }

    // [unidades, monto]. Práctica: 1 o media unidad, nunca más. Real: el monto que de verdad se apostó.
    private function cuanto(float $cuanto, float $unidad, bool $real, array &$avisos): array
    {
        if (! $real) {
            if (! in_array($cuanto, [1.0, 0.5], true)) {
                throw self::error('En práctica cada apuesta es 1 unidad o media.');
            }

            return [$cuanto, round($cuanto * $unidad, 2)];
        }

        if ($cuanto <= 0) {
            throw self::error('Escribe el monto que apostaste.');
        }

        if ($cuanto > $unidad + 0.005) {
            $avisos[] = 'pasa_unidad';
        }

        return [round($cuanto / $unidad, 2), round($cuanto, 2)];
    }

    private static function cuota(mixed $cuota): float
    {
        [$min, $max] = config('apuestas.cuota');
        $c = round((float) $cuota, 3);

        if ($c < $min || $c > $max) {
            throw self::error("La cuota debe estar entre {$min} y {$max}.");
        }

        return $c;
    }

    private static function textoDeLimite(string $periodo, float $limite, float $usadas): string
    {
        $num = fn (float $x) => rtrim(rtrim(number_format($x, 2), '0'), '.');

        return $periodo === 'dia'
            ? "Llegaste a tu límite del día (−{$num($limite)} u; llevas {$num($usadas)} u entre lo perdido y lo que está en juego). Vuelve mañana."
            : "Llegaste a tu límite de la semana (−{$num($limite)} u; llevas {$num($usadas)} u entre lo perdido y lo que está en juego). Vuelve el lunes.";
    }

    private static function error(string $texto): ValidationException
    {
        return ValidationException::withMessages(['apuesta' => $texto]);
    }
}
