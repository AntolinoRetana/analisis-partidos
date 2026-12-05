<?php

namespace App\Services\Historial;

use App\Futbol\Patrones\HistorialDePatrones;
use App\Models\Fixture;
use App\Models\Prediction;

// Marca cada opción del pronóstico fijo (el guardado antes del inicio) como acierto, fallo, anulada o sin datos.
// Las que esperan un dato (córners del CSV, tabla de goleadores) quedan pendientes. Candado propio: si el pronóstico se
// guardó desde el inicio (por ejemplo, el inicio se adelantó), todas sus opciones quedan "fuera de tiempo" y no se miden.
final class MarcadorDeAciertos
{
    public const FUERA_DE_TIEMPO = 'fuera_de_tiempo';

    // No se jugó (o se ganó en la mesa)
    private const ANULADO = ['CANC', 'ABD', 'AWD', 'WO'];

    // Aplazado o suspendido: se espera a que se juegue
    private const EN_ESPERA = ['PST', 'SUSP', 'INT'];

    public function __construct(
        private HistorialDePatrones $historial,
        private GolesDelJugador $goleadores,
        private CorrectorDeOpciones $corrector,
    ) {}

    // Devuelve cuántas opciones quedaron en cada estado: ['acierto' => , 'fallo' => , ..., 'pendiente' => ]
    public function marcar(Prediction $p, Fixture $partido): array
    {
        $estado = strtoupper($partido->status);
        $vencido = $partido->kickoff_at->copy()->addDays(config('historial.esperar_dias'))->isPast();
        $cuenta = [];

        if ($p->updated_at->gte($partido->kickoff_at)) {
            $p->markets()->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', '!=', self::FUERA_DE_TIEMPO))
                ->update(['outcome' => self::FUERA_DE_TIEMPO, 'settled_at' => now()]);

            return [self::FUERA_DE_TIEMPO => $p->markets()->count()];
        }

        if (in_array($estado, self::ANULADO, true) || (in_array($estado, self::EN_ESPERA, true) && $vencido)) {
            $p->markets()->update(['outcome' => 'anulada', 'settled_at' => now()]);

            return ['anulada' => $p->markets()->count()];
        }

        $delLocal = $this->historial->delPartido($partido);

        // Aún no termina (o no tiene marcador)
        if (! $delLocal) {
            return ['pendiente' => $p->markets()->count()];
        }

        foreach ($p->markets as $m) {
            // Si el inicio volvió a quedar después del pronóstico, se marca de nuevo
            $antes = $m->outcome === self::FUERA_DE_TIEMPO ? null : $m->outcome;
            $nuevo = $this->resultado($p, $partido, $m->market, $m->selection, $antes, $delLocal, $vencido);

            if ($nuevo !== $m->outcome) {
                $m->update(['outcome' => $nuevo, 'settled_at' => $nuevo === null ? null : now()]);
            }

            $cuenta[$nuevo ?? 'pendiente'] = ($cuenta[$nuevo ?? 'pendiente'] ?? 0) + 1;
        }

        return $cuenta;
    }

    private function resultado(Prediction $p, Fixture $partido, string $mercado, string $opcion, ?string $antes, $delLocal, bool $vencido): ?string
    {
        // Goleador y doblete: se marcan una sola vez (después ya no se puede saber)
        if (preg_match('/^(goleador|doblete)_(local|visita)$/', $mercado, $x)) {
            if ($antes !== null) {
                return $antes;
            }

            $goles = $this->goleadores->goles($p, $partido, $x[2], $opcion);

            return match (true) {
                $goles === 'pendiente' => $vencido ? 'sin_datos' : null,
                $goles === null => 'sin_datos',
                default => $goles >= ($x[1] === 'doblete' ? 2 : 1) ? 'acierto' : 'fallo',
            };
        }

        if (! $this->corrector->corregible($mercado, $opcion)) {
            return 'sin_datos';
        }

        $cumplio = $this->corrector->cumplio($mercado, $opcion, $delLocal);

        return match (true) {
            $cumplio === null => $vencido ? 'sin_datos' : null,
            default => $cumplio ? 'acierto' : 'fallo',
        };
    }
}
