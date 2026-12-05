<?php

namespace App\Apuestas;

use App\Models\Bet;
use App\Models\BetSelection;
use App\Models\PredictionMarket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Liquida las apuestas con el resultado que historial:marcar ya puso en el pronóstico guardado.
// Cada selección: ganada, perdida o anulada. Las que no se pueden saber (sin pronóstico, o el historial dice "sin datos")
// esperan a que el usuario las marque. Una apuesta liquidada no se vuelve a tocar: correrlo dos veces no cambia nada.
final class LiquidadorDeApuestas
{
    // Resultado del historial => resultado de la selección
    private const DEL_HISTORIAL = ['acierto' => 'ganada', 'fallo' => 'perdida', 'anulada' => 'anulada'];

    public const RESULTADOS = ['ganada', 'perdida', 'anulada'];

    // Revisa las apuestas pendientes (y las selecciones sin resultado de las ya liquidadas). Devuelve cuántas quedaron
    // de cada estado: ['ganada' => , 'perdida' => , 'anulada' => , 'pendiente' => , 'a_mano' => ]
    public function liquidarTodas(): array
    {
        $cuenta = array_fill_keys(['ganada', 'perdida', 'anulada', 'pendiente', 'a_mano'], 0);
        $apuestas = Bet::whereNull('settled_at')
            ->orWhereHas('selections', fn ($q) => $q->whereNull('outcome')->whereNotNull('prediction_id'))
            ->with('selections')->orderBy('id')->get();

        foreach ($apuestas as $apuesta) {
            $estaba = $apuesta->settled_at;
            $this->liquidar($apuesta);

            if ($estaba === null) {
                $cuenta[$apuesta->status]++;

                if ($apuesta->status === 'pendiente' && $apuesta->selections->contains(fn ($s) => $this->esperaAlUsuario($s))) {
                    $cuenta['a_mano']++;
                }
            }
        }

        return $cuenta;
    }

    // Pone el resultado a las selecciones que ya lo tienen y liquida la apuesta si ya se sabe
    public function liquidar(Bet $apuesta): void
    {
        DB::transaction(function () use ($apuesta) {
            foreach ($apuesta->selections as $s) {
                if ($s->outcome === null && ($nuevo = self::DEL_HISTORIAL[$this->delHistorial($s)] ?? null)) {
                    $s->update(['outcome' => $nuevo]);
                }
            }

            if ($apuesta->settled_at === null) {
                $this->cerrar($apuesta);
            }
        });
    }

    // El usuario marca una selección que el sistema no puede saber
    public function marcarAMano(BetSelection $s, string $resultado): void
    {
        $apuesta = $s->bet;

        if ($apuesta->settled_at !== null || $s->outcome !== null || ! $this->esperaAlUsuario($s)) {
            throw ValidationException::withMessages(['apuesta' => 'Esa selección no se marca a mano: el sistema la liquida solo.']);
        }

        if (! in_array($resultado, self::RESULTADOS, true)) {
            throw ValidationException::withMessages(['apuesta' => 'Resultado desconocido.']);
        }

        $s->update(['outcome' => $resultado, 'manual' => true]);
        $this->liquidar($apuesta->fresh('selections'));
    }

    // Sin pronóstico, o con pronóstico pero el historial no lo pudo saber ("sin datos") o el mercado ya no está
    public function esperaAlUsuario(BetSelection $s): bool
    {
        if ($s->outcome !== null) {
            return false;
        }

        if ($s->prediction_id === null) {
            return true;
        }

        $historial = $this->delHistorial($s);

        // Sin datos o fuera de tiempo (el pronóstico quedó después del inicio): lo marca el usuario
        return in_array($historial, ['sin_datos', 'fuera_de_tiempo'], true) || ($historial === null && $this->mercado($s) === null && $s->fixture?->kickoff_at->isPast());
    }

    // Ganada: cuota de las ganadas (las anuladas cuentan con cuota 1). Perdida en cuanto una selección pierde.
    private function cerrar(Bet $apuesta): void
    {
        $resultados = $apuesta->selections->pluck('outcome');

        if ($resultados->contains('perdida')) {
            [$estado, $ganancia] = ['perdida', -$apuesta->stake];
        } elseif ($resultados->contains(null)) {
            return;
        } elseif ($resultados->every(fn ($r) => $r === 'anulada')) {
            [$estado, $ganancia] = ['anulada', 0.0];
        } else {
            $cuota = $apuesta->selections->where('outcome', 'ganada')->reduce(fn ($c, BetSelection $s) => $c * $s->odd, 1.0);
            [$estado, $ganancia] = ['ganada', round($apuesta->stake * ($cuota - 1), 2)];
        }

        $apuesta->update(['status' => $estado, 'profit' => $ganancia, 'settled_at' => now()]);
    }

    private function delHistorial(BetSelection $s): ?string
    {
        return $s->prediction_id === null ? null : $this->mercado($s)?->outcome;
    }

    private function mercado(BetSelection $s): ?PredictionMarket
    {
        return PredictionMarket::where('prediction_id', $s->prediction_id)
            ->where('market', $s->market)->where('selection', $s->selection)->first();
    }
}
