<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use App\Models\Scorer;
use App\Models\SquadPlayer;
use App\Services\Equipos\Plantillas;
use Illuminate\Support\Str;

// Para marcar una baja: la plantilla del equipo (buscador y "Ver plantilla"), el nombre más parecido cuando se escribe
// a mano y los chips "Kane ❌ · Davies ⚠️". Solo presentación: el cálculo de las bajas no cambia.
final class JugadoresDeLaBaja
{
    /**
     * Plantilla del equipo para el formulario: [['id' => , 'nombre' => (el que se guarda), 'pos' => 'DEL', 'numero' => ,
     * 'parte' => ?float, 'ga' => ?int], ...], ordenada por posición y nombre. Vacía si el equipo no tiene plantilla.
     * $partes: ParteDelJugador::delEquipo (nombre => goles, asistencias y parte).
     */
    public static function plantilla(int $equipo, array $partes): array
    {
        $jugadores = SquadPlayer::where('team_id', $equipo)->get();
        $orden = array_flip(array_keys(SquadPlayer::POSICIONES));
        // El nombre con el que el jugador está en la tabla de goleadores (misma fuente, mismo id)
        $deGoleadores = Scorer::whereIn('player_id', $jugadores->pluck('source_id'))->where('team_id', $equipo)
            ->orderByDesc('season_id')->get()->unique('player_id')->pluck('player_name', 'player_id');

        return $jugadores->map(function (SquadPlayer $j) use ($deGoleadores, $partes) {
            $nombre = $deGoleadores[$j->source_id] ?? $j->name;
            $p = $partes[$nombre] ?? null;

            return ['id' => $j->source_id, 'nombre' => $nombre, 'pos' => $j->position, 'numero' => $j->shirt_number,
                'parte' => $p['parte'] ?? null, 'ga' => $p ? $p['goles'] + $p['asistencias'] : null];
        })->sortBy(fn ($j) => [$orden[$j['pos']] ?? 9, Str::ascii($j['nombre'])])->values()->all();
    }

    // El nombre a guardar de un jugador elegido de la plantilla (null si no es de ese equipo)
    public static function nombreElegido(int $equipo, int $id, array $partes): ?string
    {
        return collect(self::plantilla($equipo, $partes))->firstWhere('id', $id)['nombre'] ?? null;
    }

    // El nombre más parecido, sin tildes ni mayúsculas: igual, contenido ("kane" → "Harry Kane") o muy parecido
    public static function sugerencia(string $escrito, array $nombres): ?string
    {
        $limpio = fn (string $x) => Str::lower(Str::ascii(trim($x)));
        $e = $limpio($escrito);

        if ($e === '' || $nombres === []) {
            return null;
        }

        foreach ($nombres as $n) {
            if ($limpio($n) === $e) {
                return $n;
            }
        }

        $contiene = array_values(array_filter($nombres, fn ($n) => mb_strlen($e) >= 3 && (str_contains($limpio($n), $e) || str_contains($e, $limpio($n)))));

        if (count($contiene) === 1) {
            return $contiene[0];
        }

        $mejor = null;
        $puntos = 0.0;

        foreach ($contiene ?: $nombres as $n) {
            similar_text($e, $limpio($n), $pct);

            if ($pct > $puntos) {
                [$mejor, $puntos] = [$n, $pct];
            }
        }

        return $puntos >= 60 || $contiene ? $mejor : null;
    }

    // Chips del partido: [['corto' => 'Kane', 'nombre' => , 'marca' => 'baja'|'duda', 'fuera' => bool (ya no está en
    // la plantilla de su equipo)], ...]. Primero las bajas.
    public static function chips(Fixture $partido): array
    {
        $chip = fn ($m, string $marca) => ['corto' => self::corto($m->player_name), 'nombre' => $m->player_name, 'marca' => $marca,
            'fuera' => ! Plantillas::estaEnLaPlantilla($m->team_id, $m->player_name)];

        return [
            ...$partido->absences->sortBy('id')->map(fn ($a) => $chip($a, 'baja'))->values()->all(),
            ...$partido->absenceDoubts->sortBy('id')->map(fn ($d) => $chip($d, 'duda'))->values()->all(),
        ];
    }

    // "Harry Kane" → "Kane"
    public static function corto(string $nombre): string
    {
        $partes = preg_split('/\s+/', trim($nombre));

        return end($partes) ?: $nombre;
    }
}
