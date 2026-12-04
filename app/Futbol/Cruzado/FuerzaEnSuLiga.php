<?php

namespace App\Futbol\Cruzado;

use App\Futbol\Fuerza\AjusteDeFuerzas;
use App\Futbol\Fuerza\Fuerzas;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Models\Competition;
use App\Models\Fixture;

// Fuerza de un equipo dentro de su liga en una fecha, usando solo partidos anteriores
final class FuerzaEnSuLiga
{
    private const SEGUNDOS_POR_DIA = 86400;

    // [liga => [temporada => [equipos]]]
    private array $inscritos = [];

    // [liga => PartidoJugado[]]: se cargan solo las ligas que se usan
    private array $partidos = [];

    // [liga => [corte, Fuerzas]]: el último ajuste de cada liga. Se pide en orden de fecha,
    // así que sirve para repetir el mismo día y para arrancar el siguiente desde ahí.
    private array $ultimo = [];

    public function __construct(private AjusteDeFuerzas $ajuste, private HistorialDeLiga $historial) {}

    // [liga, ataque, defensa] del equipo, o null si no jugó liga en los últimos días configurados
    public function de(int $equipo, int $corte): ?array
    {
        $liga = $this->ligaDe($equipo, $corte);

        if (! $liga) {
            return null;
        }

        [$liga, $temporada] = $liga;
        $fuerzas = $this->fuerzas($liga, $temporada, $corte);

        return [$liga, $fuerzas->ataque($equipo), $fuerzas->defensa($equipo)];
    }

    // [liga, temporada] en la que se mide al equipo en esa fecha, o null si no jugó liga en los últimos días
    // configurados. No calcula fuerzas (la usa también la medición de copas de la Fase 4).
    public function ligaDe(int $equipo, int $corte): ?array
    {
        $ultimo = $this->ultimoDeLiga($equipo, $corte);

        if (! $ultimo || $corte - $ultimo[0] > config('modelo.cruzado.dias_sin_liga') * self::SEGUNDOS_POR_DIA) {
            return null;
        }

        return [$ultimo[1], $ultimo[2]];
    }

    private function fuerzas(int $liga, int $temporada, int $corte): Fuerzas
    {
        [$hecho, $fuerzas] = $this->ultimo[$liga] ?? [null, null];

        if ($hecho !== $corte) {
            $this->partidos[$liga] ??= $this->historial->partidos(Competition::findOrFail($liga), now()->addYear());
            $ascendidos = HistorialDeLiga::ascendidos($this->inscritos($liga, $temporada), $this->inscritos($liga, $temporada - 1));
            $fuerzas = $this->ajuste->ajustar($this->partidos[$liga], $corte, Parametros::desdeConfig(), $ascendidos, $fuerzas);
            $this->ultimo[$liga] = [$corte, $fuerzas];
        }

        return $fuerzas;
    }

    // [fecha, liga, temporada] del último partido de liga del equipo antes del corte.
    // Mismos partidos que lee HistorialDeLiga: ligas con CSV, terminados y con goles.
    private function ultimoDeLiga(int $equipo, int $corte): ?array
    {
        $f = Fixture::query()
            ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
            ->join('competitions', 'competitions.id', '=', 'seasons.competition_id')
            ->where('competitions.type', 'liga')
            ->whereNotNull('competitions.csv_code')
            ->where(fn ($q) => $q->where('fixtures.home_team_id', $equipo)->orWhere('fixtures.away_team_id', $equipo))
            ->where('fixtures.kickoff_at', '<', gmdate('Y-m-d H:i:s', $corte))
            ->whereIn('fixtures.status', Fixture::TERMINADO)
            ->whereNotNull('fixtures.home_goals')
            ->whereNotNull('fixtures.away_goals')
            ->orderByDesc('fixtures.kickoff_at')
            ->toBase()
            ->first(['fixtures.kickoff_at', 'seasons.year', 'seasons.competition_id']);

        return $f ? [strtotime($f->kickoff_at.' UTC'), (int) $f->competition_id, (int) $f->year] : null;
    }

    private function inscritos(int $liga, int $temporada): array
    {
        return $this->inscritos[$liga][$temporada] ??= $this->historial->equipos(Competition::findOrFail($liga), $temporada);
    }
}
