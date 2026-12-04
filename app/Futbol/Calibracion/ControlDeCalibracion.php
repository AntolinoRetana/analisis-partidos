<?php

namespace App\Futbol\Calibracion;

use App\Futbol\Conteos\FactorDeArbitro;
use App\Futbol\Cruzado\CalibradorCruzado;
use App\Futbol\Cruzado\HistorialDeCopas;
use App\Futbol\Cruzado\ParametrosCruzados;
use App\Futbol\Fuerza\Calibrador;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Fuerza\PartidoJugado;
use App\Models\Competition;
use Illuminate\Support\Carbon;

// Repite las temporadas de estudio día a día, como pronostica el sistema, y compara con lo que pasó.
// Nunca lee partidos de las temporadas de examen.
final class ControlDeCalibracion
{
    private const DIA = 86400;

    public function __construct(
        private Calibrador $calibrador,
        private HistorialDeLiga $historial,
        private HistorialDeCopas $copas,
        private CalibradorCruzado $cruzado,
    ) {}

    // Agrega una liga. Devuelve cuántos partidos se pronosticaron.
    public function liga(Competition $liga, Acumulador $acumulador): int
    {
        $partidos = $this->historial->partidos($liga, $this->limite());
        $estudio = config('modelo.estudio');
        $p = Parametros::desdeConfig();
        $goles = $this->calibrador->pronosticar([$liga->name => $partidos], $p, $estudio)[$liga->name];

        foreach ($goles as [$l, $v, $rl, $rv, $x]) {
            $this->anotar($acumulador, OpcionesFavoritas::deGoles($l, $v, $p->rho, $rl, $rv), $this->numero($x));
        }

        $fechas = $this->fechasConDato($partidos);

        foreach (array_keys(config('modelo.conteos')) as $dato) {
            $lista = $this->calibrador->pronosticar([$liga->name => $partidos], Parametros::desdeConfig($dato), $estudio, $dato)[$liga->name];

            foreach ($lista as [$l, $v, $rl, $rv, $x]) {
                // Igual que en los pronósticos: con pocos datos recientes del equipo se dice "sin datos"
                $corte = intdiv($x->fecha, self::DIA) * self::DIA;

                if (min($this->recientes($fechas[$dato][$x->local] ?? [], $corte), $this->recientes($fechas[$dato][$x->visita] ?? [], $corte)) < config('modelo.minimo_partidos')) {
                    continue;
                }

                if ($dato === 'tarjetas' && $x->arbitro !== null && config('modelo.arbitro_en_tarjetas')) {
                    $factor = FactorDeArbitro::calcular($partidos, $x->arbitro, $corte, config('modelo.arbitro_acercar'))['factor'];
                    [$l, $v] = [$l * $factor, $v * $factor];
                }

                $this->anotar($acumulador, OpcionesFavoritas::deConteo($dato, $l, $v,
                    config("modelo.conteos.{$dato}.dispersion"), config("modelo.lineas.{$dato}"), (int) $rl, (int) $rv), $this->numero($x));
            }
        }

        return count($goles);
    }

    // Copas con el modelo cruzado (solo goles). Devuelve cuántos partidos se pronosticaron.
    public function copas(Acumulador $acumulador): int
    {
        [$partidos] = $this->copas->partidos($this->limite());
        $desde = Carbon::parse(config('modelo.cruzado.evaluar_desde'), 'UTC')->getTimestamp();
        $rho = (float) config('modelo.parametros.rho');
        $lista = $this->cruzado->pronosticar($partidos, $desde, ParametrosCruzados::desdeConfig());

        foreach ($lista as $i => [$l, $v, $rl, $rv]) {
            $this->anotar($acumulador, OpcionesFavoritas::deGoles($l, $v, $rho, $rl, $rv), $i);
        }

        return count($lista);
    }

    private function limite(): Carbon
    {
        return Carbon::parse(config('modelo.examenes_desde'), 'UTC');
    }

    private function anotar(Acumulador $acumulador, array $opciones, int $partido): void
    {
        foreach ($opciones as [$grupo, $probabilidad, $paso]) {
            $acumulador->agregar($grupo, $probabilidad, $paso, $partido);
        }
    }

    // Número que identifica a un partido
    private function numero(PartidoJugado $x): int
    {
        return crc32("{$x->fecha}|{$x->local}|{$x->visita}");
    }

    // [dato => [equipo => fechas de sus partidos que tienen el dato]]
    private function fechasConDato(array $partidos): array
    {
        $fechas = [];

        foreach (array_keys(config('modelo.conteos')) as $dato) {
            foreach ($partidos as $x) {
                if ($x->valor($dato) !== null) {
                    $fechas[$dato][$x->local][] = $x->fecha;
                    $fechas[$dato][$x->visita][] = $x->fecha;
                }
            }
        }

        return $fechas;
    }

    // Partidos en el año anterior al corte
    private function recientes(array $fechas, int $corte): int
    {
        return count(array_filter($fechas, fn (int $f) => $f < $corte && $f >= $corte - 365 * self::DIA));
    }
}
