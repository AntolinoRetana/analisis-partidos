<?php

namespace App\Services\Partidos;

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use RuntimeException;

// Guarda un partido escrito a mano (si ya existe el mismo cruce en esos días, lo actualiza)
class IngresoManual
{
    // Una fuente que traiga el mismo cruce en estos días lo une con el ingresado a mano
    private const DIAS_DE_MARGEN = 3;

    // $marcador: [local, visita] a los 90 minutos, o null si aún no se juega
    public function guardar(Competition $competicion, Team $local, Team $visita, Carbon $inicio, ?array $marcador = null, bool $neutral = false, ?string $ronda = null): Fixture
    {
        if ($local->is($visita)) {
            throw new RuntimeException('Local y visita son el mismo equipo.');
        }

        $dia = $inicio->toDateString();
        $temporada = $competicion->seasons()->whereDate('starts_on', '<=', $dia)->whereDate('ends_on', '>=', $dia)->orderByDesc('year')->first();

        if (! $temporada) {
            throw new RuntimeException("{$competicion->name} no tiene una temporada que incluya el {$dia}.");
        }

        $cruce = ['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id];
        $partido = Fixture::where($cruce)
            ->whereBetween('kickoff_at', [$inicio->copy()->subDays(self::DIAS_DE_MARGEN), $inicio->copy()->addDays(self::DIAS_DE_MARGEN)])
            ->first() ?? new Fixture($cruce);

        $partido->kickoff_at = $inicio;

        // Sin marcador no se borra el resultado que ya estuviera
        if ($marcador) {
            $partido->fill(['status' => 'FT', 'home_goals' => $marcador[0], 'away_goals' => $marcador[1]]);
        } elseif (! $partido->exists) {
            $partido->status = 'NS';
        }

        // Sin marcar neutral se deja como estaba: decide la regla de config/modelo.php
        if ($neutral) {
            $partido->neutral = true;
        }

        if ($ronda) {
            $partido->round = $ronda;
        }

        $partido->save();

        return $partido;
    }
}
