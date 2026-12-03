<?php

namespace App\Futbol\Bajas;

// Cuánto cambian los goles esperados de un partido por las bajas marcadas. No lee la base.
// Ejemplo: falta un atacante con el 24.7 % de los goles + asistencias del equipo y reemplazo 0.5:
// el ataque baja 24.7 % × 0.5 = 12.4 % (2.79 → 2.44 goles esperados).
final class AjustePorBajas
{
    // $config: config('modelo.bajas')
    public function __construct(private array $config) {}

    public static function desdeConfig(): self
    {
        return new self(config('modelo.bajas'));
    }

    // $bajas: [['lado' => 'local'|'visita', 'nombre' => , 'puesto' => 'ataque'|'defensa', 'impacto' => ?string,
    // 'parte' => ?float (goles + asistencias del jugador / del equipo), 'ga' => ?int (goles + asistencias del jugador)], ...]
    // Devuelve ['local' => ['ataque' => factor, 'recibe' => factor], 'visita' => [...], 'clave' => [nombres],
    // 'jugadores' => cada baja con 'efecto' (cambio en su factor) y 'clave'].
    public function calcular(array $bajas): array
    {
        $c = $this->config;
        $baja = ['local' => 0.0, 'visita' => 0.0];
        $recibe = ['local' => 1.0, 'visita' => 1.0];
        $jugadores = $claves = [];

        foreach ($bajas as $b) {
            if ($b['puesto'] === 'defensa') {
                $efecto = $c['impacto_defensa'][$b['impacto'] ?? 'bajo'] - 1;
                $recibe[$b['lado']] *= 1 + $efecto;
                $clave = in_array($b['impacto'], $c['clave_impacto'], true);
            } elseif ($b['impacto'] !== null) {
                // Atacante o mediocampista fuera de la tabla de goleadores: por impacto
                $efecto = -$c['impacto_ataque'][$b['impacto']];
                $baja[$b['lado']] -= $efecto;
                $clave = in_array($b['impacto'], $c['clave_impacto'], true);
            } else {
                $parte = $b['parte'] ?? 0.0;
                $efecto = -$parte * (1 - $c['reemplazo']);
                $baja[$b['lado']] -= $efecto;
                $clave = $parte >= $c['clave_parte'] - 1e-9 && ($b['ga'] ?? 0) >= $c['clave_minimo_ga'];
            }

            $jugadores[] = $b + ['efecto' => $efecto, 'clave' => $clave];

            if ($clave) {
                $claves[] = $b['nombre'];
            }
        }

        $factores = [];

        foreach (['local', 'visita'] as $lado) {
            $factores[$lado] = [
                'ataque' => 1 - min($c['tope_ataque'], $baja[$lado]),
                'recibe' => min($c['tope_defensa'], $recibe[$lado]),
            ];
        }

        return $factores + ['clave' => $claves, 'jugadores' => $jugadores];
    }

    // Goles esperados con las bajas: lo que marca cada equipo baja por su ataque y sube por lo que recibe el rival
    public static function golesEsperados(float $gl, float $gv, array $ajuste): array
    {
        return [
            $gl * $ajuste['local']['ataque'] * $ajuste['visita']['recibe'],
            $gv * $ajuste['visita']['ataque'] * $ajuste['local']['recibe'],
        ];
    }
}
