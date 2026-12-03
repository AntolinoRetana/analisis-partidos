<?php

namespace App\Futbol\Fuerza;

use App\Futbol\Conteos\BinomialNegativa;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use InvalidArgumentException;

// Prueba unos parámetros simulando el día a día: cada partido se pronostica solo con los anteriores
final class Calibrador
{
    private const DIA = 86400;

    public function __construct(private readonly AjusteDeFuerzas $ajuste) {}

    // $ligas: [nombre => PartidoJugado[] ordenados por fecha, todos anteriores a los exámenes]
    // Devuelve, por liga, los pronósticos: [[esperado local, visita, real local, visita, PartidoJugado], ...]
    // $dato: 'goles' o un conteo ('corners', 'tarjetas'...). Solo se pronostican partidos que tienen el dato.
    public function pronosticar(array $ligas, Parametros $p, array $estudio, string $dato = 'goles'): array
    {
        $this->revisarEstudio($estudio);
        $salida = [];

        foreach ($ligas as $nombre => $partidos) {
            $porTemporada = [];

            foreach ($partidos as $x) {
                $porTemporada[$x->temporada][$x->local] = true;
                $porTemporada[$x->temporada][$x->visita] = true;
            }

            // Agrupar por día: los partidos de un mismo día se pronostican con lo jugado hasta el día anterior
            $dias = [];

            foreach ($partidos as $x) {
                if (in_array($x->temporada, $estudio, true) && $x->valor($dato) !== null) {
                    $dias[intdiv($x->fecha, self::DIA)][] = $x;
                }
            }

            $fuerzas = null;
            $salida[$nombre] = [];

            foreach ($dias as $dia => $delDia) {
                $temporada = $delDia[0]->temporada;
                $ascendidos = HistorialDeLiga::ascendidos(
                    array_keys($porTemporada[$temporada] ?? []),
                    array_keys($porTemporada[$temporada - 1] ?? []),
                );
                $fuerzas = $this->ajuste->ajustar($partidos, $dia * self::DIA, $p, $ascendidos, $fuerzas, $dato);

                foreach ($delDia as $x) {
                    [$l, $v] = $fuerzas->golesEsperados($x->local, $x->visita);
                    $salida[$nombre][] = [$l, $v, ...$x->valor($dato), $x];
                }
            }
        }

        return $salida;
    }

    // Puntaje: promedio del logaritmo de la probabilidad que se dio al marcador real (más alto es mejor).
    // Se calcula para varios rho a la vez, porque rho no cambia las fuerzas.
    public static function puntajes(array $pronosticos, array $rhos): array
    {
        $resultado = [];

        foreach ($rhos as $rho) {
            $suma = 0.0;
            $n = 0;

            foreach ($pronosticos as [$l, $v, $gl, $gv]) {
                $suma += self::logProbabilidad($l, $v, (int) $gl, (int) $gv, $rho);
                $n++;
            }

            $resultado[(string) $rho] = $n ? $suma / $n : NAN;
        }

        return $resultado;
    }

    // Igual que puntajes, para conteos: cada equipo por separado, con binomial negativa
    public static function puntajesDeConteo(array $pronosticos, array $dispersiones): array
    {
        $resultado = [];

        foreach ($dispersiones as $d) {
            $suma = 0.0;

            foreach ($pronosticos as $x) {
                $suma += BinomialNegativa::logProbabilidad($x[0], $d, (int) $x[2])
                    + BinomialNegativa::logProbabilidad($x[1], $d, (int) $x[3]);
            }

            $resultado[$d === null ? 'poisson' : (string) $d] = $pronosticos ? $suma / (2 * count($pronosticos)) : NAN;
        }

        return $resultado;
    }

    // $lista: [[esperado local, visita, real local, visita], ...]
    // Devuelve [prob. media del marcador real, acierto del favorito 1X2, Brier 1X2 (menor es mejor)]
    public static function medidas(array $lista, float $rho): array
    {
        $log = $aciertos = $brier = 0.0;

        foreach ($lista as [$l, $v, $gl, $gv]) {
            $log += self::logProbabilidad($l, $v, (int) $gl, (int) $gv, $rho);
            $m = new MercadosDeGoles(new MatrizDeMarcadores($l, $v, $rho));
            $prob = [$m->local(), $m->empate(), $m->visita()];
            $real = [1 => 0, 0 => 1, -1 => 2][$gl <=> $gv];
            $aciertos += array_keys($prob, max($prob))[0] === $real ? 1 : 0;

            foreach ($prob as $i => $q) {
                $brier += ($q - ($i === $real ? 1 : 0)) ** 2;
            }
        }

        $n = count($lista);

        return $n ? [exp($log / $n), $aciertos / $n, $brier / $n] : [NAN, NAN, NAN];
    }

    public static function logProbabilidad(float $l, float $v, int $gl, int $gv, float $rho): float
    {
        $correccion = match (true) {
            $gl === 0 && $gv === 0 => 1 - $l * $v * $rho,
            $gl === 0 && $gv === 1 => 1 + $l * $rho,
            $gl === 1 && $gv === 0 => 1 + $v * $rho,
            $gl === 1 && $gv === 1 => 1 - $rho,
            default => 1.0,
        };

        if ($correccion <= 0) {
            return -INF;
        }

        return self::logPoisson($l, $gl) + self::logPoisson($v, $gv) + log($correccion);
    }

    private static function logPoisson(float $lambda, int $k): float
    {
        $logFactorial = 0.0;

        for ($i = 2; $i <= $k; $i++) {
            $logFactorial += log($i);
        }

        return -$lambda + $k * log($lambda) - $logFactorial;
    }

    // Nunca se calibra con temporadas de examen
    private function revisarEstudio(array $estudio): void
    {
        if (array_diff($estudio, config('modelo.estudio')) !== []) {
            throw new InvalidArgumentException('Solo se puede calibrar con las temporadas de estudio.');
        }
    }
}
