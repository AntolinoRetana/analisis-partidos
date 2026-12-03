<?php

namespace App\Futbol\Cruzado;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Factores de liga y de competición para pronosticar.
// Se ajustan una sola vez con las copas de 2022/23 y 2023/24 y quedan fijos:
// las copas 2024/25 son examen y nunca entran en el ajuste.
final class FactoresDelEstudio
{
    public function __construct(private HistorialDeCopas $copas, private AjusteCruzado $ajuste) {}

    public function factores(bool $recalcular = false): FactoresCruzados
    {
        $p = ParametrosCruzados::desdeConfig();
        $hasta = Carbon::parse(config('modelo.examenes_desde'), 'UTC');
        // Cambiar un parámetro cambia la llave: se recalcula solo
        $llave = 'modelo.cruzado.'.md5(json_encode([get_object_vars($p), $hasta->getTimestamp()]));

        if ($recalcular) {
            Cache::forget($llave);
        }

        // Se guarda como arreglo: la caché no reconstruye objetos
        $datos = Cache::rememberForever($llave, function () use ($p, $hasta) {
            [$partidos] = $this->copas->partidos($hasta);

            return get_object_vars($this->ajuste->ajustar($partidos, $hasta->getTimestamp(), $p));
        });

        return new FactoresCruzados(...$datos);
    }
}
