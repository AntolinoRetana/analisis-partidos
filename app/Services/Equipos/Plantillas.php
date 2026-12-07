<?php

namespace App\Services\Equipos;

use App\Models\Absence;
use App\Models\AbsenceDoubt;
use App\Models\Scorer;
use App\Models\SquadPlayer;
use App\Models\TeamAlias;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Guarda las plantillas que trae football-data.org (competitions/{código}/teams). De cada jugador solo nombre,
// posición, número y equipo. Solo equipos ya emparejados (no crea equipos). Un jugador que cambió de equipo (mercado
// de enero) pasa al nuevo; el que ya no está en la plantilla de su equipo se quita.
final class Plantillas
{
    // Posición de la fuente => POR, DEF, MED, DEL (general o detallada); null si no viene
    public static function posicion(?string $posicion): ?string
    {
        $p = mb_strtolower(trim((string) $posicion));

        return match (true) {
            $p === '' => null,
            str_contains($p, 'goalkeeper') => 'POR',
            str_contains($p, 'defen') || str_contains($p, 'back') => 'DEF',
            str_contains($p, 'midfield') => 'MED',
            str_contains($p, 'offence') || str_contains($p, 'forward') || str_contains($p, 'winger') || str_contains($p, 'striker') => 'DEL',
            default => null,
        };
    }

    // Devuelve ['equipos' => , 'jugadores' => , 'cambiaron' => (de equipo), 'quitados' => , 'sin_emparejar' => [nombres],
    // 'incompletas' => [nombres]]
    public function guardar(array $respuesta): array
    {
        $r = ['equipos' => 0, 'jugadores' => 0, 'cambiaron' => 0, 'quitados' => 0, 'sin_emparejar' => [], 'incompletas' => []];
        $minimo = (int) config('fuentes.plantillas.minimo_jugadores');
        // Equipo de cada jugador antes de esta descarga (para contar los fichajes, en cualquier orden de equipos)
        $antes = SquadPlayer::pluck('team_id', 'source_id');

        foreach ($respuesta['teams'] ?? [] as $t) {
            $equipo = TeamAlias::where(['source' => 'football_data_org', 'external_id' => (string) $t['id']])->value('team_id');

            if (! $equipo) {
                $r['sin_emparejar'][] = $t['name'];

                continue;
            }

            $plantilla = array_values(array_filter($t['squad'] ?? [], fn ($j) => ! empty($j['id']) && ! empty($j['name'])));

            // La fuente a veces trae una plantilla a medias: se deja la que había
            if (count($plantilla) < $minimo) {
                $r['incompletas'][] = $t['name'];

                continue;
            }

            DB::transaction(function () use ($plantilla, $equipo, $antes, &$r) {
                foreach ($plantilla as $j) {
                    SquadPlayer::updateOrCreate(['source_id' => $j['id']], [
                        'team_id' => $equipo,
                        'name' => $j['name'],
                        'position' => self::posicion($j['position'] ?? null),
                        'shirt_number' => $j['shirtNumber'] ?? null,
                        'fetched_at' => now(),
                    ]);
                    $r['cambiaron'] += isset($antes[$j['id']]) && $antes[$j['id']] !== $equipo ? 1 : 0;
                }

                $r['quitados'] += SquadPlayer::where('team_id', $equipo)->whereNotIn('source_id', array_column($plantilla, 'id'))->delete();
            });

            $r['equipos']++;
            $r['jugadores'] += count($plantilla);
        }

        return $r;
    }

    // Bajas y dudas de partidos por jugar cuyo jugador ya no está en la plantilla de su equipo (por ejemplo, lo
    // vendieron en enero). Solo avisa: la baja sigue como está. [['partido' => Fixture, 'jugador' => , 'equipo' => ]]
    public static function fueraDeLaPlantilla(): Collection
    {
        $marcas = collect([
            ...Absence::whereHas('fixture', fn ($q) => $q->where('status', 'NS')->where('kickoff_at', '>', now()))->with('fixture.homeTeam', 'fixture.awayTeam', 'team')->get(),
            ...AbsenceDoubt::whereHas('fixture', fn ($q) => $q->where('status', 'NS')->where('kickoff_at', '>', now()))->with('fixture.homeTeam', 'fixture.awayTeam', 'team')->get(),
        ]);

        return $marcas->filter(fn ($m) => ! self::estaEnLaPlantilla($m->team_id, $m->player_name))
            ->map(fn ($m) => ['partido' => $m->fixture, 'jugador' => $m->player_name, 'equipo' => $m->team->name])->values();
    }

    // ¿El jugador está en la plantilla del equipo? Sin plantilla guardada no se puede saber: se toma como que sí.
    public static function estaEnLaPlantilla(int $equipo, string $nombre): bool
    {
        $plantilla = SquadPlayer::where('team_id', $equipo)->get(['source_id', 'name']);

        // También con el nombre de la tabla de goleadores del mismo jugador (misma fuente, mismo id)
        return $plantilla->isEmpty() || $plantilla->contains('name', $nombre)
            || Scorer::whereIn('player_id', $plantilla->pluck('source_id'))->where('player_name', $nombre)->exists();
    }
}
