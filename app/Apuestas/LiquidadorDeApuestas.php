<?php

namespace App\Apuestas;

use App\Models\Bet;
use App\Models\BetLeg;
use App\Models\BetSelection;
use App\Models\Fixture;
use App\Models\PredictionMarket;
use App\Services\Historial\MarcadorDeAciertos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Liquida las apuestas: cada condición, cada pata y la apuesta.
// - Condición de una opción guardada: el resultado que historial:marcar puso en el pronóstico.
// - Condición de línea libre: el número real del partido (marcador o fixture_stats), o el que corrigió el usuario.
// - Las que no se pueden saber (sin pronóstico, "sin datos") esperan a que el usuario las marque.
// Pata: ganada si ganan todas sus condiciones, perdida si pierde una, anulada si se anulan todas; si se anula alguna y
// las demás ganan, la marca el usuario (Bet365 recalcula esa cuota). Apuesta: perdida si pierde una pata; ganada con
// el producto de las cuotas de las patas ganadas (las anuladas cuentan con cuota 1).
// Una apuesta liquidada solo cambia si el usuario corrige un número o marca algo a mano.
final class LiquidadorDeApuestas
{
    // Resultado del historial => resultado de la condición
    private const DEL_HISTORIAL = ['acierto' => 'ganada', 'fallo' => 'perdida', 'anulada' => 'anulada'];

    public const RESULTADOS = ['ganada', 'perdida', 'anulada'];

    // Revisa las apuestas pendientes (y las condiciones sin resultado de las ya liquidadas). Devuelve cuántas quedaron
    // de cada estado: ['ganada' => , 'perdida' => , 'anulada' => , 'pendiente' => , 'a_mano' => ]
    public function liquidarTodas(): array
    {
        $cuenta = array_fill_keys(['ganada', 'perdida', 'anulada', 'pendiente', 'a_mano'], 0);
        $apuestas = Bet::whereNull('settled_at')
            ->orWhereHas('selections', fn ($q) => $q->whereNull('outcome')->where(fn ($q) => $q->whereNotNull('prediction_id')->orWhere('free_line', true)))
            ->with('legs.conditions.fixture', 'selections')->orderBy('id')->get();

        foreach ($apuestas as $apuesta) {
            $estaba = $apuesta->settled_at;
            $this->liquidar($apuesta);

            if ($estaba === null) {
                $cuenta[$apuesta->status]++;

                if ($apuesta->status === 'pendiente' && $this->esperaAlUsuarioLaApuesta($apuesta)) {
                    $cuenta['a_mano']++;
                }
            }
        }

        return $cuenta;
    }

    // Pone el resultado a las condiciones que ya lo tienen, decide las patas y liquida la apuesta si ya se sabe
    public function liquidar(Bet $apuesta, bool $rehacer = false): void
    {
        DB::transaction(function () use ($apuesta, $rehacer) {
            $apuesta->loadMissing('legs.conditions.fixture');

            foreach ($apuesta->legs as $leg) {
                foreach ($leg->conditions as $s) {
                    $this->condicion($s);
                }

                $this->pata($leg);
            }

            if ($apuesta->settled_at === null || $rehacer) {
                $this->cerrar($apuesta);
            }
        });
    }

    // El usuario marca una condición que el sistema no puede saber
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
        $this->liquidar($apuesta->fresh());
    }

    // El usuario marca una pata con una condición anulada y las demás ganadas: Ganó (con la cuota que pagó Bet365),
    // Perdió o Anulada
    public function marcarPata(BetLeg $leg, string $resultado, ?float $cuota = null): void
    {
        if (! $this->pataAMano($leg)) {
            throw ValidationException::withMessages(['apuesta' => 'Esa pata no se marca a mano: el sistema la liquida sola.']);
        }

        if (! in_array($resultado, self::RESULTADOS, true)) {
            throw ValidationException::withMessages(['apuesta' => 'Resultado desconocido.']);
        }

        [$min, $max] = config('apuestas.cuota');

        if ($resultado === 'ganada' && ($cuota === null || $cuota < $min || $cuota > $max)) {
            throw ValidationException::withMessages(['apuesta' => "Escribe la cuota que pagó Bet365 por esta pata (entre {$min} y {$max})."]);
        }

        $leg->update(['outcome' => $resultado, 'manual' => true, 'settled_odd' => $resultado === 'ganada' ? round($cuota, 3) : null]);
        $this->liquidar($leg->bet->fresh(), true);
    }

    // "Corregir número" (lo que dijo Bet365) de una condición de línea libre: guarda el número, la vuelve a liquidar
    // y con ella la pata y la apuesta. El número de la fuente queda guardado aparte.
    public function corregir(BetSelection $s, int $numero): void
    {
        if (! $s->free_line || ! self::terminado($s->fixture)) {
            throw ValidationException::withMessages(['apuesta' => 'Solo se corrige el número de una línea libre de un partido terminado.']);
        }

        if ($numero < 0 || $numero > 999) {
            throw ValidationException::withMessages(['apuesta' => 'Escribe un número entre 0 y 999.']);
        }

        DB::transaction(function () use ($s, $numero) {
            $fuente = $s->actual_source ?? LineaLibre::numeroReal($s->fixture, $s->dato);
            $s->update([
                'actual' => $numero,
                'actual_source' => $fuente,
                'corrected' => $numero !== $fuente,
                'manual' => false,
                'outcome' => LineaLibre::gana($s->side, $s->line, $numero) ? 'ganada' : 'perdida',
            ]);

            // La pata vuelve a decidirse (también si se había marcado a mano) y la apuesta se vuelve a liquidar
            $leg = $s->leg;
            $leg->update(['outcome' => null, 'manual' => false, 'settled_odd' => null]);
            $this->liquidar($s->bet->fresh(), true);
        });
    }

    // Sin pronóstico, o con pronóstico pero el historial no lo pudo saber ("sin datos") o el mercado ya no está.
    // Línea libre: el partido terminó y falta el número (sin datos del modelo, como en copas, o pasados los días de espera).
    public function esperaAlUsuario(BetSelection $s): bool
    {
        if ($s->outcome !== null) {
            return false;
        }

        if ($s->free_line) {
            $vencido = $s->fixture->kickoff_at->copy()->addDays(config('historial.esperar_dias'))->isPast();

            return self::terminado($s->fixture) && LineaLibre::numeroReal($s->fixture, $s->dato) === null
                && ($s->expected === null || $vencido);
        }

        if ($s->prediction_id === null) {
            return true;
        }

        $historial = $this->delHistorial($s);

        // Sin datos o fuera de tiempo (el pronóstico quedó después del inicio): lo marca el usuario
        return in_array($historial, ['sin_datos', 'fuera_de_tiempo'], true) || ($historial === null && $this->mercado($s) === null && $s->fixture?->kickoff_at->isPast());
    }

    // Línea libre de un partido terminado sin número todavía: el usuario puede escribirlo (lo que dijo Bet365)
    public static function puedeEscribirNumero(BetSelection $s): bool
    {
        return $s->free_line && $s->outcome === null && self::terminado($s->fixture);
    }

    // Línea libre liquidada con número: se puede corregir
    public static function puedeCorregir(BetSelection $s): bool
    {
        return $s->free_line && $s->actual !== null && self::terminado($s->fixture);
    }

    // Pata con alguna condición anulada y las demás ganadas: la marca el usuario
    public function pataAMano(BetLeg $leg): bool
    {
        $r = $leg->conditions->pluck('outcome');

        return $leg->outcome === null && $r->count() > 1 && $r->contains('anulada') && $r->every(fn ($x) => in_array($x, ['ganada', 'anulada'], true))
            && ! $r->every(fn ($x) => $x === 'anulada');
    }

    public function esperaAlUsuarioLaApuesta(Bet $apuesta): bool
    {
        return $apuesta->legs->contains(fn (BetLeg $l) => $this->pataAMano($l)
            || $l->conditions->contains(fn (BetSelection $s) => $this->esperaAlUsuario($s)));
    }

    // Resultado de una condición que aún no lo tiene
    private function condicion(BetSelection $s): void
    {
        // El número real también se guarda en las condiciones enlazadas a una opción guardada (para mostrar "hubo N")
        if ($s->dato !== null && $s->actual === null && $s->fixture && self::terminado($s->fixture)
            && ($n = LineaLibre::numeroReal($s->fixture, $s->dato)) !== null) {
            $s->update(['actual' => $n, 'actual_source' => $n]);
        }

        if ($s->outcome !== null) {
            return;
        }

        $nuevo = $s->free_line ? $this->deLaLinea($s) : (self::DEL_HISTORIAL[$this->delHistorial($s)] ?? null);

        if ($nuevo !== null) {
            $s->update(['outcome' => $nuevo]);
        }
    }

    // Línea libre: anulada si el partido se canceló o se ganó en la mesa; si terminó y hay número, ganada o perdida
    private function deLaLinea(BetSelection $s): ?string
    {
        $partido = $s->fixture;
        $estado = strtoupper((string) $partido->status);
        $vencido = $partido->kickoff_at->copy()->addDays(config('historial.esperar_dias'))->isPast();

        if (in_array($estado, MarcadorDeAciertos::ANULADO, true) || (in_array($estado, MarcadorDeAciertos::EN_ESPERA, true) && $vencido)) {
            return 'anulada';
        }

        if ($s->actual === null) {
            return null;
        }

        return LineaLibre::gana($s->side, $s->line, $s->actual) ? 'ganada' : 'perdida';
    }

    // Decide la pata si se puede (la marcada a mano se respeta)
    private function pata(BetLeg $leg): void
    {
        if ($leg->manual) {
            return;
        }

        $r = $leg->conditions->pluck('outcome');
        $nuevo = match (true) {
            $r->contains('perdida') => 'perdida',
            $r->contains(null) => null,
            $r->every(fn ($x) => $x === 'anulada') => 'anulada',
            $r->every(fn ($x) => $x === 'ganada') => 'ganada',
            default => null, // alguna anulada y las demás ganadas: la marca el usuario
        };

        if ($nuevo !== $leg->outcome) {
            $leg->update(['outcome' => $nuevo]);
        }
    }

    // Ganada: producto de las cuotas de las patas ganadas (las anuladas cuentan con cuota 1). Perdida en cuanto una
    // pata pierde. Si una corrección deja una pata sin decidir, la apuesta vuelve a pendiente.
    private function cerrar(Bet $apuesta): void
    {
        $resultados = $apuesta->legs->pluck('outcome');

        if ($resultados->contains('perdida')) {
            [$estado, $ganancia] = ['perdida', -$apuesta->stake];
        } elseif ($resultados->contains(null)) {
            [$estado, $ganancia] = ['pendiente', null];
        } elseif ($resultados->every(fn ($r) => $r === 'anulada')) {
            [$estado, $ganancia] = ['anulada', 0.0];
        } else {
            $cuota = $apuesta->legs->where('outcome', 'ganada')->reduce(fn ($c, BetLeg $l) => $c * $l->cuotaPagada(), 1.0);
            [$estado, $ganancia] = ['ganada', round($apuesta->stake * ($cuota - 1), 2)];
        }

        if ($estado === $apuesta->status && $ganancia === $apuesta->profit && ($estado === 'pendiente') === ($apuesta->settled_at === null)) {
            return;
        }

        $apuesta->update(['status' => $estado, 'profit' => $ganancia, 'settled_at' => $estado === 'pendiente' ? null : now()]);
    }

    // Terminado con marcador (no cancelado ni ganado en la mesa)
    private static function terminado(?Fixture $partido): bool
    {
        return $partido !== null && in_array(strtoupper((string) $partido->status), Fixture::TERMINADO, true)
            && ! in_array(strtoupper((string) $partido->status), MarcadorDeAciertos::ANULADO, true);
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
