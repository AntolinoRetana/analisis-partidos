<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use App\Models\OddsReference;

// Única lectura de cuotas de la aplicación: solo para MOSTRARLAS al final del reporte.
// El modelo (app/Futbol) no puede usar esta clase: lo revisa una prueba.
class CuotasDeReferencia
{
    private const NOMBRES = [
        '1x2' => ['local' => 'Gana el local', 'empate' => 'Empate', 'visita' => 'Gana la visita'],
        'goles_2.5' => ['mas' => 'Más de 2.5 goles', 'menos' => 'Menos de 2.5 goles'],
    ];

    // [['nombre' => , 'cuota' => ], ...] en el orden de arriba; vacío si no hay
    public function de(Fixture $partido): array
    {
        // La de antes del partido; si no está, la de cierre
        $cuotas = OddsReference::where('fixture_id', $partido->id)->where('bookmaker', 'Bet365')
            ->whereRaw(OddsReference::preferida())->get();
        $filas = [];

        foreach (self::NOMBRES as $mercado => $opciones) {
            foreach ($opciones as $opcion => $nombre) {
                $c = $cuotas->first(fn (OddsReference $x) => $x->market === $mercado && $x->selection === $opcion);

                if ($c) {
                    $filas[] = ['nombre' => $nombre, 'cuota' => (float) $c->odd];
                }
            }
        }

        return $filas;
    }
}
