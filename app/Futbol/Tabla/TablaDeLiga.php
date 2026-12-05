<?php

namespace App\Futbol\Tabla;

use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\PartidoJugado;
use App\Models\Competition;
use App\Models\Team;
use DateTimeInterface;
use Illuminate\Support\Carbon;

// Tabla de una liga en una fecha, con los datos de la base
final class TablaDeLiga
{
    public function __construct(private HistorialDeLiga $historial, private TablaDePosiciones $tabla) {}

    public function en(Competition $liga, int $temporada, DateTimeInterface $hasta): array
    {
        return $this->enFechas($liga, $temporada, [$hasta])[0];
    }

    // La tabla en varias fechas de la misma liga y temporada, leyendo los partidos una sola vez.
    // Devuelve las tablas en el mismo orden que $hastas.
    public function enFechas(Competition $liga, int $temporada, array $hastas): array
    {
        $ultima = max(array_map(fn (DateTimeInterface $h) => $h->getTimestamp(), $hastas));
        $partidos = array_values(array_filter($this->historial->partidos($liga, Carbon::createFromTimestamp($ultima, 'UTC')),
            fn (PartidoJugado $x) => $x->temporada === $temporada));
        $equipos = $this->historial->equipos($liga, $temporada);
        $zonas = config("ligas.zonas.{$liga->api_football_id}", []);
        $sanciones = $this->sanciones($liga, $temporada);

        return array_map(fn (DateTimeInterface $h) => $this->tabla->calcular(
            array_values(array_filter($partidos, fn (PartidoJugado $x) => $x->fecha < $h->getTimestamp())),
            $equipos, $zonas, $sanciones), array_values($hastas));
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
