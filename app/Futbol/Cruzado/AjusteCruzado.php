<?php

namespace App\Futbol\Cruzado;

// Calcula la fuerza de cada liga (y lo propio de cada copa) con los partidos de copa.
// Igual que con los equipos: todos los valores se ajustan juntos, por turnos (método de Newton).
final class AjusteCruzado
{
    private const ITERACIONES = 300;

    private const TOLERANCIA = 1e-6;

    // $partidos: PartidoDeCopa. Solo se usan los jugados antes de $corte.
    // $inicio: resultado de un ajuste parecido (por ejemplo, el del día anterior) para terminar antes.
    public function ajustar(array $partidos, int $corte, ParametrosCruzados $p, ?FactoresCruzados $inicio = null): FactoresCruzados
    {
        // Cada partido son dos observaciones: goles del local y goles de la visita
        $w = $goles = $comp = $casa = $fuerza = $suya = $rival = [];
        $cruces = [];

        foreach ($partidos as $x) {
            if ($x->fecha >= $corte || $x->golesLocal === null) {
                continue;
            }

            $importancia = $p->vidaMedia === null ? 1.0 : 0.5 ** (($corte - $x->fecha) / 86400 / $p->vidaMedia);

            foreach ([
                [$x->golesLocal, $x->neutral ? 0 : 1, $x->ataqueLocal - $x->defensaVisita, $x->ligaLocal, $x->ligaVisita],
                [$x->golesVisita, 0, $x->ataqueVisita - $x->defensaLocal, $x->ligaVisita, $x->ligaLocal],
            ] as [$g, $c, $f, $a, $b]) {
                $w[] = $importancia;
                $goles[] = $g;
                $comp[] = $x->competicion;
                $casa[] = $c;
                $fuerza[] = $f;
                $suya[] = $a;
                $rival[] = $b;
            }

            if ($x->ligaLocal !== $x->ligaVisita) {
                $cruces[$x->ligaLocal] = ($cruces[$x->ligaLocal] ?? 0) + 1;
                $cruces[$x->ligaVisita] = ($cruces[$x->ligaVisita] ?? 0) + 1;
            }
        }

        $n = count($w);
        $media = $inicio?->media ?? 0.2;
        $localia = $inicio?->localia ?? 0.2;
        $peso = $inicio?->peso ?? 1.0;
        $mc = $lc = $liga = [];

        for ($k = 0; $k < $n; $k++) {
            $mc[$comp[$k]] = $inicio?->mediaCompeticion[$comp[$k]] ?? 0.0;
            $lc[$comp[$k]] = $inicio?->localiaCompeticion[$comp[$k]] ?? 0.0;
            $liga[$suya[$k]] = $inicio?->liga[$suya[$k]] ?? 0.0;
        }

        for ($vuelta = 0; $vuelta < self::ITERACIONES && $n > 0; $vuelta++) {
            $cambio = 0.0;

            // 1) Media, localía y peso de la fuerza en su liga (sin acercar: hay datos de sobra)
            foreach (['media', 'localia', 'peso'] as $cual) {
                $g = $h = 0.0;

                for ($k = 0; $k < $n; $k++) {
                    $x = $cual === 'media' ? 1.0 : ($cual === 'localia' ? $casa[$k] : $fuerza[$k]);

                    if ($x == 0) {
                        continue;
                    }

                    $l = exp($media + $mc[$comp[$k]] + $casa[$k] * ($localia + $lc[$comp[$k]]) + $peso * $fuerza[$k] + $liga[$suya[$k]] - $liga[$rival[$k]]);
                    $g += $w[$k] * ($goles[$k] - $l) * $x;
                    $h += $w[$k] * $l * $x * $x;
                }

                $paso = $h > 0 ? $g / $h : 0.0;

                if ($cual === 'media') {
                    $media += $paso;
                } elseif ($cual === 'localia') {
                    $localia += $paso;
                } else {
                    $peso += $paso;
                }

                $cambio = max($cambio, abs($paso));
            }

            // 2) Lo propio de cada competición (media y localía), acercado a lo común de las copas
            foreach ([true, false] as $esMedia) {
                $g = $h = array_fill_keys(array_keys($mc), 0.0);

                for ($k = 0; $k < $n; $k++) {
                    if (! $esMedia && ! $casa[$k]) {
                        continue;
                    }

                    $l = exp($media + $mc[$comp[$k]] + $casa[$k] * ($localia + $lc[$comp[$k]]) + $peso * $fuerza[$k] + $liga[$suya[$k]] - $liga[$rival[$k]]);
                    $g[$comp[$k]] += $w[$k] * ($goles[$k] - $l);
                    $h[$comp[$k]] += $w[$k] * $l;
                }

                foreach (array_keys($mc) as $c) {
                    if ($esMedia) {
                        $paso = ($g[$c] - $p->acercarCompeticion * $mc[$c]) / ($h[$c] + $p->acercarCompeticion);
                        $mc[$c] += $paso;
                    } else {
                        $paso = ($g[$c] - $p->acercarCompeticion * $lc[$c]) / ($h[$c] + $p->acercarCompeticion);
                        $lc[$c] += $paso;
                    }

                    $cambio = max($cambio, abs($paso));
                }
            }

            // 3) Fuerza de cada liga: suma en los goles que marcan sus equipos y resta en los que reciben.
            // Solo informan los partidos entre ligas distintas.
            $g = $h = array_fill_keys(array_keys($liga), 0.0);

            for ($k = 0; $k < $n; $k++) {
                if ($suya[$k] === $rival[$k]) {
                    continue;
                }

                $l = exp($media + $mc[$comp[$k]] + $casa[$k] * ($localia + $lc[$comp[$k]]) + $peso * $fuerza[$k] + $liga[$suya[$k]] - $liga[$rival[$k]]);
                $g[$suya[$k]] += $w[$k] * ($goles[$k] - $l);
                $g[$rival[$k]] -= $w[$k] * ($goles[$k] - $l);
                $h[$suya[$k]] += $w[$k] * $l;
                $h[$rival[$k]] += $w[$k] * $l;
            }

            foreach (array_keys($liga) as $l) {
                $paso = ($g[$l] - $p->acercarLiga * $liga[$l]) / ($h[$l] + $p->acercarLiga);
                $liga[$l] += $paso;
                $cambio = max($cambio, abs($paso));
            }

            if ($cambio < self::TOLERANCIA) {
                break;
            }
        }

        return new FactoresCruzados($media, $localia, $peso, $mc, $lc, $liga, $cruces);
    }
}
