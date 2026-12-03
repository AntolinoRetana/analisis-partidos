<?php

namespace App\Futbol\Calibracion;

use App\Futbol\Conteos\MercadosDeConteo;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;

// De cada mercado toma el lado que el modelo ve más probable (es el que se apostaría) y mira si pasó.
// Cada elemento: [grupo, probabilidad, pasó]
final class OpcionesFavoritas
{
    private const CONTEOS = ['corners' => 'Córners', 'tarjetas' => 'Tarjetas', 'remates' => 'Remates', 'remates_a_puerta' => 'Remates a puerta'];

    public static function deGoles(float $esperadoLocal, float $esperadoVisita, float $rho, int $local, int $visita): array
    {
        $m = new MercadosDeGoles(new MatrizDeMarcadores($esperadoLocal, $esperadoVisita, $rho));
        $total = $local + $visita;

        $opciones = [
            self::mayor('Ganador (1X2)', [
                [$m->local(), $local > $visita], [$m->empate(), $local === $visita], [$m->visita(), $local < $visita],
            ]),
            self::mayor('Doble oportunidad', [
                [$m->localOEmpate(), $local >= $visita], [$m->empateOVisita(), $local <= $visita], [$m->localOVisita(), $local !== $visita],
            ]),
            self::lado('Ambos marcan', $m->ambosMarcan(), $local > 0 && $visita > 0),
            self::lado('Goles por equipo', $m->localMarca(), $local > 0),
            self::lado('Goles por equipo', $m->localMasDe(1.5), $local > 1),
            self::lado('Goles por equipo', $m->visitaMarca(), $visita > 0),
            self::lado('Goles por equipo', $m->visitaMasDe(1.5), $visita > 1),
        ];

        foreach ([1.5, 2.5, 3.5] as $linea) {
            $opciones[] = self::lado('Goles totales', $m->masDe($linea), $total > $linea);
        }

        return $opciones;
    }

    // $lineas: ['total' => [...], 'equipo' => [...]]
    public static function deConteo(string $dato, float $esperadoLocal, float $esperadoVisita, ?float $dispersion, array $lineas, int $local, int $visita): array
    {
        $m = new MercadosDeConteo($esperadoLocal, $esperadoVisita, $dispersion);
        $grupo = self::CONTEOS[$dato] ?? $dato;
        $opciones = [];

        foreach ($lineas['total'] as $linea) {
            $opciones[] = self::lado($grupo, $m->totalMasDe($linea), $local + $visita > $linea);
        }

        foreach ($lineas['equipo'] as $linea) {
            $opciones[] = self::lado($grupo, $m->localMasDe($linea), $local > $linea);
            $opciones[] = self::lado($grupo, $m->visitaMasDe($linea), $visita > $linea);
        }

        return $opciones;
    }

    // Mercado de sí o no: se queda con el lado más probable
    private static function lado(string $grupo, float $probabilidad, bool $paso): array
    {
        return $probabilidad >= 0.5 ? [$grupo, $probabilidad, $paso] : [$grupo, 1 - $probabilidad, ! $paso];
    }

    // Varias opciones: la de mayor probabilidad
    private static function mayor(string $grupo, array $opciones): array
    {
        usort($opciones, fn ($a, $b) => $b[0] <=> $a[0]);

        return [$grupo, ...$opciones[0]];
    }
}
