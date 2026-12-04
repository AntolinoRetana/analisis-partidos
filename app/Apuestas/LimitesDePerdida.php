<?php

namespace App\Apuestas;

use App\Models\Bet;
use App\Models\User;
use Illuminate\Support\Carbon;

// Límites de pérdida del día y de la semana (lunes a domingo), en hora de El Salvador.
// Cuenta, en unidades, lo perdido en las apuestas anotadas en el periodo más lo que sigue en juego.
// Las ganancias compensan pérdidas, pero no dan margen extra: lo perdido nunca baja de 0.
final class LimitesDePerdida
{
    public const PERIODOS = ['dia' => 'daily_limit', 'semana' => 'weekly_limit'];

    // Inicio del día o de la semana en El Salvador, en UTC
    public static function inicio(string $periodo): Carbon
    {
        $ahora = now(config('app.display_timezone'));

        return ($periodo === 'dia' ? $ahora->startOfDay() : $ahora->startOfWeek(Carbon::MONDAY))->utc();
    }

    // Unidades que ya cuentan contra el límite del periodo, en un modo (práctica o real)
    public function usadas(User $usuario, string $modo, string $periodo): float
    {
        $apuestas = Bet::de($usuario)->where('mode', $modo)->where('placed_at', '>=', self::inicio($periodo))
            ->get(['units', 'unit_value', 'profit', 'settled_at']);
        $neto = $apuestas->whereNotNull('settled_at')->sum(fn (Bet $b) => $b->profit / $b->unit_value);
        $enJuego = $apuestas->whereNull('settled_at')->sum('units');

        return round(max(0.0, -$neto) + $enJuego, 4);
    }
}
