<?php

namespace App\Futbol\Cruzado;

use App\Models\Competition;
use App\Models\Fixture;
use DateTimeInterface;

// Lee los partidos de copa terminados y les pone la fuerza de cada equipo en su liga
final class HistorialDeCopas
{
    private const SEGUNDOS_POR_DIA = 86400;

    public function __construct(private FuerzaEnSuLiga $fuerza) {}

    // Competiciones del modelo cruzado: [id => Competition]
    public function competiciones(): array
    {
        $copas = [];

        foreach (config('ligas.copas_cruzado') as $c) {
            $copa = Competition::where(['country' => $c['pais'], 'name' => $c['nombre'], 'type' => 'copa'])->first();

            if ($copa) {
                $copas[$copa->id] = $copa;
            }
        }

        return $copas;
    }

    // PartidoDeCopa anteriores a $hasta. Se saltan los de equipos sin liga con datos (por ejemplo, amateurs).
    // Devuelve [partidos, cuántos se saltaron].
    public function partidos(DateTimeInterface $hasta, ?DateTimeInterface $desde = null): array
    {
        $copas = $this->competiciones();
        $filas = Fixture::query()
            ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
            ->whereIn('seasons.competition_id', array_keys($copas))
            ->whereIn('fixtures.status', Fixture::TERMINADO)
            ->whereNotNull('home_goals')->whereNotNull('away_goals')
            ->where('kickoff_at', '<', $hasta)
            ->when($desde, fn ($q) => $q->where('kickoff_at', '>=', $desde))
            ->orderBy('kickoff_at')->orderBy('fixtures.id')
            ->get(['fixtures.*', 'seasons.competition_id']);

        $partidos = [];
        $saltados = 0;

        foreach ($filas as $f) {
            $x = $this->armar($copas[$f->competition_id], $f->home_team_id, $f->away_team_id,
                $f->kickoff_at->getTimestamp(), $this->esNeutral($copas[$f->competition_id], $f->round, $f->neutral),
                $f->home_goals, $f->away_goals);

            $x ? $partidos[] = $x : $saltados++;
        }

        return [$partidos, $saltados];
    }

    // Un partido (jugado o por jugar) con la fuerza de cada equipo justo antes del día del partido.
    // null si a alguno le faltan datos de liga.
    public function armar(Competition $copa, int $local, int $visita, int $fecha, bool $neutral, ?int $golesLocal = null, ?int $golesVisita = null): ?PartidoDeCopa
    {
        // Corte al inicio del día: así nunca entra nada del mismo día
        $corte = intdiv($fecha, self::SEGUNDOS_POR_DIA) * self::SEGUNDOS_POR_DIA;
        $l = $this->fuerza->de($local, $corte);
        $v = $this->fuerza->de($visita, $corte);

        if (! $l || ! $v) {
            return null;
        }

        return new PartidoDeCopa($fecha, $copa->id, $neutral, $local, $visita, $l[0], $v[0],
            $l[1], $l[2], $v[1], $v[2], $golesLocal, $golesVisita);
    }

    // Finales, supercopas fuera del país, semifinales de la FA Cup en Wembley...
    public function esNeutral(Competition $copa, ?string $ronda, ?bool $marcado = null): bool
    {
        if ($marcado !== null) {
            return $marcado;
        }

        $reglas = config('modelo.cruzado.neutral');

        if (in_array($ronda, $reglas['rondas_no_neutrales'][$copa->api_football_id] ?? [], true)) {
            return false;
        }

        return in_array($copa->api_football_id, $reglas['competiciones'], true)
            || in_array($ronda, $reglas['rondas'], true)
            || in_array($ronda, $reglas['rondas_por_competicion'][$copa->api_football_id] ?? [], true);
    }
}
