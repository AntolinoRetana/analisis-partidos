<?php

namespace App\Services\Presentacion;

use App\Models\Prediction;

// Texto corto armado solo con los números ya calculados (no calcula probabilidades)
class ResumenDelPartido
{
    // Con el favorito por debajo de esto, el partido se describe como parejo
    private const PAREJO = 0.45;

    // $forma: ['local' => últimos partidos, 'visita' => ...] de FormaDelEquipo. Devuelve una lista de frases.
    public function frases(Prediction $p, array $forma, string $local, string $visita): array
    {
        $pct = fn (float $x) => Porcentaje::texto($x);
        $frases = [];

        $r = ['local' => $p->probabilidad('1x2', 'local'), 'empate' => $p->probabilidad('1x2', 'empate'), 'visita' => $p->probabilidad('1x2', 'visita')];
        $mayor = array_keys($r, max($r))[0];
        $frases[] = max($r) < self::PAREJO || $mayor === 'empate'
            ? "Partido parejo: {$local} {$pct($r['local'])}, empate {$pct($r['empate'])}, {$visita} {$pct($r['visita'])}."
            : 'El modelo ve favorito a '.($mayor === 'local' ? $local : $visita).", con {$pct($r[$mayor])} de ganar.";

        $frases[] = sprintf('Goles esperados: %s %.1f y %s %.1f.', $local, $p->expected_home, $visita, $p->expected_away);

        // Córners y tarjetas esperados, solo si están guardados (en copas no hay)
        foreach (['corners' => 'Córners esperados', 'tarjetas' => 'Tarjetas esperadas'] as $dato => $titulo) {
            if ($e = CabeceraDelPartido::esperados($p, $dato)) {
                $frases[] = "{$titulo}: ".CabeceraDelPartido::textoEsperados($e, $local, $visita).'.';
            }
        }

        $mas = $p->probabilidad('goles', 'mas_2.5');
        $ambos = $p->probabilidad('ambos_marcan', 'si');
        // Sin "ambos marcan" guardado, la frase va sin esa parte
        $frases[] = ($mas >= 0.5 ? 'Es más probable que haya más de 2.5 goles ('.$pct($mas).')' : 'Es más probable que haya menos de 2.5 goles ('.$pct(1 - $mas).')')
            .($ambos === null ? '.' : '; que marquen los dos tiene '.$pct($ambos).'.');

        foreach (['local' => $local, 'visita' => $visita] as $lado => $equipo) {
            if (($n = count($forma[$lado])) > 0) {
                $ganados = count(array_filter($forma[$lado], fn ($x) => $x['resultado'] === 'G'));
                $perdidos = count(array_filter($forma[$lado], fn ($x) => $x['resultado'] === 'P'));
                $frases[] = "{$equipo} ganó {$ganados} y perdió {$perdidos} de sus últimos {$n}.";
            }
        }

        $goleador = $p->markets->whereIn('market', ['goleador_local', 'goleador_visita'])->sortByDesc('probability')->first();

        if ($goleador) {
            $frases[] = "Goleador más probable: {$goleador->selection} ({$pct($goleador->probability)}).";
        }

        if (array_intersect($p->missing, ['pocos_partidos', 'liga_poco_fiable', 'copa_sin_calibrar'])) {
            $frases[] = 'Hay pocos datos para este partido: tómalo con cuidado.';
        }

        return $frases;
    }
}
