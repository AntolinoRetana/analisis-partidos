<?php

namespace App\Telegram;

use App\Models\Bet;
use App\Models\BetSelection;
use App\Models\User;
use App\Services\Presentacion\NombreDeOpcion;
use Illuminate\Support\Collection;

// Avisa por Telegram las apuestas recién liquidadas: ganada, perdida o anulada, con el partido y el marcador, reales y
// práctica por separado. Varias juntas van en un solo mensaje y ninguna se avisa dos veces.
// En la Fase 6A hay un solo chat (el del .env): son las apuestas del administrador (el primero), porque cada usuario
// ve solo las suyas. Solo el resultado (ganada, perdida o anulada), el partido y el marcador.
final class ResultadosDeApuestas
{
    private const ICONO = ['ganada' => '✅ Ganada', 'perdida' => '❌ Perdida', 'anulada' => '↩️ Anulada'];

    public function __construct(private Avisos $avisos) {}

    // true si mandó un mensaje
    public function avisar(): bool
    {
        if (! $this->avisos->encendido('resultado')) {
            return false;
        }

        $apuestas = self::pendientes($this->avisos->enviadas('resultado'));

        return $apuestas->isNotEmpty()
            && $this->avisos->unaVezVarias('resultado', $apuestas->pluck('id')->all(), self::texto($apuestas));
    }

    // Liquidadas en los últimos días y aún sin avisar, del administrador
    public static function pendientes(array $yaAvisadas): Collection
    {
        $duenio = User::where('role', User::ADMIN)->orderBy('id')->first();

        if (! $duenio) {
            return collect();
        }

        return Bet::de($duenio)->whereNotNull('settled_at')
            ->where('settled_at', '>=', now()->subDays(config('services.telegram.resultados_dias')))
            ->whereNotIn('id', array_map('intval', $yaAvisadas))
            ->with('selections.fixture.homeTeam', 'selections.fixture.awayTeam')
            ->orderBy('settled_at')->orderBy('id')->get();
    }

    public static function texto(Collection $apuestas): string
    {
        $renglones = ['<b>Resultados de tus apuestas</b>'];

        foreach ([Bet::REAL => 'Reales', Bet::PRACTICA => 'Práctica'] as $modo => $nombre) {
            $delModo = $apuestas->where('mode', $modo);

            if ($delModo->isEmpty()) {
                continue;
            }

            $renglones[] = '';
            $renglones[] = "<b>{$nombre}</b>";

            foreach ($delModo as $apuesta) {
                $selecciones = $apuesta->selections;

                if ($selecciones->count() === 1) {
                    $renglones[] = e(self::ICONO[$apuesta->status].' · '.self::seleccion($selecciones->first()));
                } else {
                    $renglones[] = e(self::ICONO[$apuesta->status].' · Fold de '.$selecciones->count());

                    foreach ($selecciones as $s) {
                        $renglones[] = e('   • '.self::seleccion($s).(isset(self::ICONO[$s->outcome]) ? ' '.mb_substr(self::ICONO[$s->outcome], 0, 1) : ''));
                    }
                }
            }
        }

        return implode("\n", $renglones);
    }

    // "Arsenal 2-1 Chelsea · Resultado final: Arsenal" (sin partido guardado: lo que escribió el usuario)
    private static function seleccion(BetSelection $s): string
    {
        $f = $s->fixture;

        if (! $f) {
            return (string) $s->description;
        }

        $marcador = $f->home_goals === null || $f->away_goals === null ? 'vs' : "{$f->home_goals}-{$f->away_goals}";
        $partido = "{$f->homeTeam->name} {$marcador} {$f->awayTeam->name}";
        $opcion = $s->market && $s->selection
            ? NombreDeOpcion::texto($s->market, $s->selection, $f->homeTeam->name, $f->awayTeam->name)
            : $s->description;

        return $opcion ? "{$partido} · {$opcion}" : $partido;
    }
}
