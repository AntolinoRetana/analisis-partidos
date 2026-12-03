<?php

namespace App\Futbol\Cruzado;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

// Prueba los parámetros del modelo cruzado como en el día a día:
// cada semana se ajustan los factores solo con los partidos de copa de semanas anteriores.
final class CalibradorCruzado
{
    private const DIA = 86400;

    private const SEMANA = 7 * self::DIA;

    // El 1 de enero de 1970 fue jueves: el primer lunes es 4 días después
    private const PRIMER_LUNES = 4 * self::DIA;

    public function __construct(private readonly AjusteCruzado $ajuste) {}

    // $partidos: PartidoDeCopa jugados, todos anteriores a los exámenes. Se pronostican los de $desde en adelante.
    // Devuelve [[esperado local, visita, real local, visita, PartidoDeCopa], ...]
    public function pronosticar(array $partidos, int $desde, ParametrosCruzados $p): array
    {
        $this->revisarEstudio($partidos);
        $semanas = [];

        foreach ($partidos as $x) {
            if ($x->fecha >= $desde) {
                $semanas[self::lunes($x->fecha)][] = $x;
            }
        }

        ksort($semanas);
        $factores = null;
        $salida = [];

        foreach ($semanas as $lunes => $lista) {
            // Se arranca desde el ajuste de la semana anterior para terminar antes
            $factores = $this->ajuste->ajustar($partidos, $lunes, $p, $factores);

            foreach ($lista as $x) {
                $salida[] = [...$factores->golesEsperados($x), $x->golesLocal, $x->golesVisita, $x];
            }
        }

        return $salida;
    }

    // Lunes 00:00 UTC de la semana del partido
    public static function lunes(int $fecha): int
    {
        return intdiv($fecha - self::PRIMER_LUNES, self::SEMANA) * self::SEMANA + self::PRIMER_LUNES;
    }

    // Nunca se calibra con partidos de los exámenes (copas 2024/25 en adelante)
    private function revisarEstudio(array $partidos): void
    {
        $limite = Carbon::parse(config('modelo.examenes_desde'), 'UTC')->getTimestamp();

        foreach ($partidos as $x) {
            if ($x->fecha >= $limite) {
                throw new InvalidArgumentException('Solo se puede calibrar con partidos anteriores a los exámenes.');
            }
        }
    }
}
