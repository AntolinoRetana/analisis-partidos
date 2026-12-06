<?php

namespace App\Services\Presentacion;

use App\Models\Competition;
use App\Models\Fixture;
use Illuminate\Support\Collection;

// Partido anterior y siguiente de cada equipo, y "posibles rotaciones" (config/presentacion.php, 'calendario'):
// - el siguiente es de otra competición y llega en pocos días, o
// - el anterior fue de otra competición importante (Champions, Europa League, Conference, Mundial de Clubes o copa
//   nacional de cuartos en adelante) hace pocos días.
// Solo hay calendario de ligas y Champions. Solo presentación: no cambia nada del modelo.
final class Calendario
{
    private const SIN_JUGAR = ['PST', 'CANC', 'ABD', 'SUSP'];

    // [id del partido => ['local' => ['antes' => , 'despues' => ], 'visita' => [...], 'rotaciones' => bool]].
    // $sinLimite: busca el anterior y el siguiente aunque estén lejos (el reporte); si no, solo en la ventana de días
    // que decide las rotaciones (la lista y el historial, con una sola consulta para todos).
    public static function de(Collection $partidos, bool $sinLimite = false): array
    {
        if ($partidos->isEmpty()) {
            return [];
        }

        $dias = config('presentacion.calendario.dias_rotaciones');
        $equipos = $partidos->flatMap(fn (Fixture $f) => [$f->home_team_id, $f->away_team_id])->unique()->values();
        $vecinos = Fixture::with('season.competition', 'homeTeam', 'awayTeam')
            ->where(fn ($q) => $q->whereIn('home_team_id', $equipos)->orWhereIn('away_team_id', $equipos))
            ->whereNotIn('status', self::SIN_JUGAR)
            ->when(! $sinLimite, fn ($q) => $q->whereBetween('kickoff_at', [
                $partidos->min('kickoff_at')->copy()->subDays($dias + 1), $partidos->max('kickoff_at')->copy()->addDays($dias + 1)]))
            ->orderBy('kickoff_at')->get();
        $salida = [];

        foreach ($partidos as $f) {
            $r = [];

            foreach (['local' => $f->home_team_id, 'visita' => $f->away_team_id] as $lado => $equipo) {
                $suyos = $vecinos->filter(fn (Fixture $v) => $v->id !== $f->id && in_array($equipo, [$v->home_team_id, $v->away_team_id], true));
                $antes = $suyos->filter(fn (Fixture $v) => $v->kickoff_at->lt($f->kickoff_at))->last();
                $despues = $suyos->first(fn (Fixture $v) => $v->kickoff_at->gt($f->kickoff_at));
                $r[$lado] = [
                    'antes' => $antes ? self::info($f, $antes, $equipo, true) : null,
                    'despues' => $despues ? self::info($f, $despues, $equipo, false) : null,
                ];
            }

            $r['rotaciones'] = collect([$r['local'], $r['visita']])->flatten(1)->filter()->contains('rotaciones', true);
            $salida[$f->id] = $r;
        }

        return $salida;
    }

    // ¿Competición importante? Las de la lista, y las copas nacionales solo de cuartos en adelante
    public static function importante(Competition $competicion, ?string $ronda): bool
    {
        $c = config('presentacion.calendario');

        return in_array($competicion->name, $c['importantes'], true)
            || (in_array($competicion->name, $c['copas_nacionales'], true) && $ronda !== null && preg_match($c['rondas_desde_cuartos'], $ronda));
    }

    private static function info(Fixture $partido, Fixture $otro, int $equipo, bool $antes): array
    {
        $dias = (int) $partido->kickoff_at->local()->startOfDay()->diffInDays($otro->kickoff_at->local()->startOfDay(), true);
        $competicion = $otro->season->competition;
        $otra = $competicion->id !== $partido->season->competition_id;
        $importante = self::importante($competicion, $otro->round);
        $cerca = $dias <= config('presentacion.calendario.dias_rotaciones');

        return [
            'dias' => $dias,
            'rival' => ($otro->home_team_id === $equipo ? $otro->awayTeam : $otro->homeTeam)->name,
            'competicion' => config("presentacion.calendario.nombres_cortos.{$competicion->name}", $competicion->name),
            'otra' => $otra,
            'importante' => $importante,
            // Después: cualquier otra competición cerca. Antes: solo si fue una competición importante.
            'rotaciones' => $otra && $cerca && ($antes ? $importante : true),
        ];
    }
}
