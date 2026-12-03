<?php

namespace App\Futbol\Goles;

use InvalidArgumentException;

// Probabilidad de que un jugador marque, a partir de los goles esperados de su equipo.
// Idea: si el equipo espera 2 goles y el jugador hace el 30 % de los goles del equipo cuando juega,
// él espera 0.6 goles. Con Poisson: P(marca) = 1 - e^(-0.6).
final class Goleadores
{
    // $golesEsperados: del equipo en este partido (del modelo).
    // $golesPorPartidoEquipo: promedio del equipo en la temporada.
    // $jugadores: [['nombre' => , 'goles' => , 'partidos' => , 'penaltis' => ], ...]
    // Devuelve los jugadores con al menos $minimo partidos, de mayor a menor probabilidad.
    public static function calcular(float $golesEsperados, float $golesPorPartidoEquipo, array $jugadores, int $minimo): array
    {
        if ($golesEsperados < 0) {
            throw new InvalidArgumentException('Los goles esperados no pueden ser negativos.');
        }

        if ($golesPorPartidoEquipo <= 0) {
            return [];
        }

        $filas = [];

        foreach ($jugadores as $j) {
            if ($j['partidos'] < $minimo || $j['goles'] <= 0) {
                continue;
            }

            // Parte de los goles del equipo que hace cuando juega (nunca más del total)
            $parte = min(1.0, ($j['goles'] / $j['partidos']) / $golesPorPartidoEquipo);
            $media = $golesEsperados * $parte;

            $filas[] = $j + [
                'parte' => $parte,
                'media' => $media,
                'marca' => 1 - exp(-$media),
                'dos_o_mas' => 1 - exp(-$media) * (1 + $media),
            ];
        }

        usort($filas, fn ($a, $b) => $b['marca'] <=> $a['marca']);

        return $filas;
    }
}
