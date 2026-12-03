<?php

namespace App\Futbol\Patrones;

use App\Futbol\Cruzado\HistorialDeCopas;
use App\Models\Fixture;
use App\Models\Season;
use Illuminate\Support\Carbon;

// "Lo normal": cuántas veces pasa cada evento en un partido cualquiera de la liga (temporada actual y anterior,
// solo antes del corte). Sirve para ordenar la lista ("+33 sobre lo normal") y para comparar rachas.
// No usa cuotas ni cambia ninguna probabilidad.
final class LoNormal
{
    private array $hechos = [];

    public function __construct(private HistorialDePatrones $historial, private HistorialDeCopas $copas) {}

    // ['local' => [evento => frecuencia], 'visita' => [...], 'partidos' => n]: cada lado visto desde el local o el
    // visitante. Un evento con pocos partidos con el dato queda fuera.
    public function de(Fixture $partido, int $corte): array
    {
        $competicion = $partido->season->competition;
        $anios = [$partido->season->year - 1, $partido->season->year];
        $hasta = Carbon::createFromTimestamp(intdiv($corte, 86400) * 86400);
        $ids = [$competicion->id];
        $minimo = config('modelo.patrones.normal_minimo');

        $partidos = $this->leer($ids, $anios, $hasta);

        // Una copa con pocos partidos se junta con todas las copas del modelo cruzado
        if ($competicion->type === 'copa' && count($partidos) < $minimo) {
            $ids = array_values(array_unique([...$ids, ...array_keys($this->copas->competiciones())]));
            $partidos = $this->leer($ids, $anios, $hasta);
        }

        return self::calcular($partidos, Eventos::catalogo(config('modelo.lineas')), $minimo);
    }

    // $partidos: vistos desde el local
    public static function calcular(array $partidos, array $eventos, int $minimo): array
    {
        $salida = ['local' => [], 'visita' => [], 'partidos' => count($partidos)];

        foreach (['local' => $partidos, 'visita' => array_map(fn (PartidoDelEquipo $x) => $x->delRival(), $partidos)] as $lado => $lista) {
            foreach ($eventos as $codigo => $evento) {
                $pasaron = $n = 0;

                foreach ($lista as $x) {
                    $paso = ($evento['pasa'])($x->propio(), $x->rival());

                    if ($paso !== null) {
                        $n++;
                        $pasaron += $paso ? 1 : 0;
                    }
                }

                if ($n >= $minimo) {
                    $salida[$lado][$codigo] = round($pasaron / $n, 4);
                }
            }
        }

        return $salida;
    }

    private function leer(array $ids, array $anios, Carbon $hasta): array
    {
        sort($ids);
        $clave = implode(',', $ids).'|'.implode(',', $anios).'|'.$hasta->getTimestamp();

        return $this->hechos[$clave] ??= $this->historial->partidosDe(
            Season::whereIn('competition_id', $ids)->whereIn('year', $anios)->pluck('id')->all(), $hasta);
    }
}
