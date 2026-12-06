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
            ->with('selections.fixture.homeTeam', 'selections.fixture.awayTeam')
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

    // Sencilla: "✅ <b>Leeds 2-1 Wolves</b>" y la opción debajo. Fold: "❌ <b>Fold de 3</b> · 2 de 3" y cada selección.
    private static function apuesta(Bet $apuesta): array
    {
        $icono = self::ICONO[$apuesta->status];
        $selecciones = $apuesta->selections;

        if ($selecciones->count() === 1) {
            [$partido, $opcion] = self::partes($selecciones->first());

            return array_values(array_filter([
                "{$icono} <b>".e($partido).'</b>',
                $opcion !== '' ? '   '.e($opcion) : null,
            ]));
        }

        // "2 de 3": ganadas de las que cuentan (las anuladas no cuentan en el total)
        $ganadas = $selecciones->where('outcome', 'ganada')->count();
        $cuentan = $selecciones->where('outcome', '!=', 'anulada')->count();
        $renglones = ["{$icono} <b>Fold de {$selecciones->count()}</b> · {$ganadas} de {$cuentan}"];

        foreach ($selecciones as $s) {
            [$partido, $opcion] = self::partes($s);
            $renglones[] = '   '.(self::ICONO[$s->outcome] ?? self::ESPERA).' '.e($opcion !== '' ? "{$partido} · {$opcion}" : $partido);
        }

        return $renglones;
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
        $opcion = $s->market && $s->selection
            ? str_replace(' · Más/Menos de', '', NombreDeOpcion::texto($s->market, $s->selection, $f->homeTeam->name, $f->awayTeam->name))
            : $s->description;

        return ["{$f->homeTeam->name} {$marcador} {$f->awayTeam->name}", (string) $opcion];
    }
}
