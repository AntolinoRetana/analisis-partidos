<?php

namespace App\Futbol\Tabla;

use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\PartidoJugado;
use App\Models\Competition;
use App\Models\Team;
use DateTimeInterface;

// Tabla de una liga en una fecha, con los datos de la base
final class TablaDeLiga
{
    public function __construct(private HistorialDeLiga $historial, private TablaDePosiciones $tabla) {}

    public function en(Competition $liga, int $temporada, DateTimeInterface $hasta): array
    {
        $partidos = array_values(array_filter($this->historial->partidos($liga, $hasta),
            fn (PartidoJugado $x) => $x->temporada === $temporada));

        return $this->tabla->calcular($partidos, $this->historial->equipos($liga, $temporada),
            config("ligas.zonas.{$liga->api_football_id}", []), $this->sanciones($liga, $temporada));
    }

    private function sanciones(Competition $liga, int $temporada): array
    {
        $resultado = [];

        foreach (config('ligas.sanciones', []) as $s) {
            if ($s['liga'] === $liga->api_football_id && $s['temporada'] === $temporada) {
                $equipo = Team::where('csv_name', $s['equipo'])->where('country', $liga->country)->value('id');

                if ($equipo) {
                    $resultado[$equipo] = ($resultado[$equipo] ?? 0) + $s['puntos'];
                }
            }
        }

        return $resultado;
    }
}
