<?php

namespace App\Telegram;

use App\Apuestas\LineaLibre;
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
    private const ICONO = ['ganada' => '✅', 'perdida' => '❌', 'anulada' => '↩️'];

    // Una selección de un fold que aún espera su resultado
    private const ESPERA = '⏳';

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
            ->with('legs.conditions.fixture.homeTeam', 'legs.conditions.fixture.awayTeam')
            ->orderBy('settled_at')->orderBy('id')->get();
    }

    public static function texto(Collection $apuestas): string
    {
        $renglones = ['🏁 <b>Resultados de tus apuestas</b>'];

        foreach ([Bet::REAL => '💵 <b>Reales</b>', Bet::PRACTICA => '🧪 <b>Práctica</b>'] as $modo => $titulo) {
            $delModo = $apuestas->where('mode', $modo);

            if ($delModo->isEmpty()) {
                continue;
            }

            array_push($renglones, '', $titulo.' · '.self::conteo($delModo));

            foreach ($delModo as $apuesta) {
                array_push($renglones, ...self::apuesta($apuesta));
            }
        }

        return implode("\n", $renglones);
    }

    // "1 ✅ 1 ❌" (solo los que haya)
    private static function conteo(Collection $apuestas): string
    {
        $cuantas = $apuestas->countBy('status');

        return collect(self::ICONO)->filter(fn ($icono, $estado) => $cuantas->has($estado))
            ->map(fn ($icono, $estado) => "{$cuantas[$estado]} {$icono}")->implode(' ');
    }

    // Sencilla: "✅ <b>Leeds 2-1 Wolves</b>" y la opción debajo. Crear apuesta sola: el partido y cada condición debajo.
    // Fold: "❌ <b>Fold de 3</b> · 2 de 3" (patas) y cada pata; una pata de varias condiciones, con ellas debajo.
    private static function apuesta(Bet $apuesta): array
    {
        $icono = self::ICONO[$apuesta->status];
        $patas = $apuesta->legs;

        if ($patas->count() === 1) {
            $pata = $patas->first();
            $condiciones = $pata->conditions;

            if ($condiciones->count() === 1) {
                [$partido, $opcion] = self::partes($condiciones->first());

                return array_values(array_filter([
                    "{$icono} <b>".e($partido).'</b>',
                    $opcion !== '' ? '   '.e($opcion.self::hubo($condiciones->first())) : null,
                ]));
            }

            return ["{$icono} <b>".e(self::partes($condiciones->first())[0]).'</b> · Crear apuesta ('.$condiciones->count().')',
                ...self::condiciones($condiciones, '   ')];
        }

        // "2 de 3": patas ganadas de las que cuentan (las anuladas no cuentan en el total)
        $ganadas = $patas->where('outcome', 'ganada')->count();
        $cuentan = $patas->where('outcome', '!=', 'anulada')->count();
        $renglones = ["{$icono} <b>Fold de {$patas->count()}</b> · {$ganadas} de {$cuentan}"];

        foreach ($patas as $pata) {
            $condiciones = $pata->conditions;
            $marca = self::ICONO[$pata->outcome] ?? self::ESPERA;
            [$partido, $opcion] = self::partes($condiciones->first());

            if ($condiciones->count() === 1) {
                $renglones[] = '   '.$marca.' '.e(($opcion !== '' ? "{$partido} · {$opcion}" : $partido).self::hubo($condiciones->first()));
            } else {
                $renglones[] = '   '.$marca.' '.e($partido).' · Crear apuesta ('.$condiciones->count().')';
                array_push($renglones, ...self::condiciones($condiciones, '      '));
            }
        }

        return $renglones;
    }

    // "✅ Córners: Más de 6 · hubo 11", una por renglón
    private static function condiciones(Collection $condiciones, string $sangria): array
    {
        return $condiciones->map(fn (BetSelection $s) => $sangria.(self::ICONO[$s->outcome] ?? self::ESPERA).' '.e(self::partes($s)[1].self::hubo($s)))->all();
    }

    // " · hubo 11" cuando se sabe el número real del partido
    private static function hubo(BetSelection $s): string
    {
        return $s->actual === null ? '' : " · hubo {$s->actual}";
    }

    // ["Arsenal 2-1 Chelsea", "Resultado final: Arsenal"] (sin partido guardado: lo que escribió el usuario)
    private static function partes(BetSelection $s): array
    {
        $f = $s->fixture;

        if (! $f) {
            return [(string) $s->description, ''];
        }

        $marcador = $f->home_goals === null || $f->away_goals === null ? 'vs' : "{$f->home_goals}-{$f->away_goals}";
        // "Goles: Más de 1.5" se lee mejor que "Goles · Más/Menos de: Más de 1.5" (como en el resumen)
        $opcion = match (true) {
            $s->free_line => LineaLibre::texto($s->dato, $s->side, $s->line),
            $s->market && $s->selection => str_replace(' · Más/Menos de', '', NombreDeOpcion::texto($s->market, $s->selection, $f->homeTeam->name, $f->awayTeam->name)),
            default => $s->description,
        };

        return ["{$f->homeTeam->name} {$marcador} {$f->awayTeam->name}", (string) $opcion];
    }
}
