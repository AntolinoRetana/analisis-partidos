<?php

namespace App\Console\Commands;

use App\Services\ApiFootball\LimiteDeConsultasAlcanzado;
use App\Services\Equipos\Plantillas;
use App\Services\FootballDataOrg\ClienteFootballDataOrg;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

// Plantillas de los equipos (football-data.org): una consulta por competición de fuentes.plantillas (6), una vez por
// semana con ponerse-al-dia. Solo para elegir al jugador de una baja: no cambia el modelo.
class ActualizarPlantillas extends Command
{
    protected $signature = 'plantillas:actualizar';

    protected $description = 'Descarga las plantillas de los equipos (nombre, posición y número) de football-data.org';

    public function handle(ClienteFootballDataOrg $cliente, Plantillas $plantillas): int
    {
        $fallo = false;

        foreach (config('fuentes.plantillas.codigos') as $codigo) {
            // Si una corrida se cortó, las competiciones ya hechas hoy no se vuelven a pedir (no se guarda la
            // respuesta cruda: no hay caché de la fuente)
            $hecha = "plantillas:{$codigo}:".now()->toDateString();

            if (Cache::has($hecha)) {
                $this->line("{$codigo}: ya se descargó hoy.");

                continue;
            }

            try {
                $r = $plantillas->guardar($cliente->get(ClienteFootballDataOrg::rutaPlantillas($codigo), guardar: false));
                Cache::put($hecha, true, now()->addDay());
                $this->info("{$codigo}: {$r['equipos']} equipos, {$r['jugadores']} jugadores, {$r['cambiaron']} cambiaron de equipo, {$r['quitados']} ya no están.");

                if ($r['sin_emparejar']) {
                    $this->warn("{$codigo}: equipos sin emparejar (revisar en /admin/equipos): ".implode(', ', $r['sin_emparejar']));
                }

                if ($r['incompletas']) {
                    $this->warn("{$codigo}: plantillas incompletas, se deja la anterior: ".implode(', ', $r['incompletas']));
                }
            } catch (LimiteDeConsultasAlcanzado $e) {
                $this->warn("{$codigo}: {$e->getMessage()} Se completa en la próxima corrida.");
                $fallo = true;
            } catch (RuntimeException $e) {
                $this->error("{$codigo}: {$e->getMessage()}");
                $fallo = true;
            }
        }

        // Mercado de fichajes: una baja de un jugador que ya no está en su equipo se avisa (no falla ni se borra)
        foreach (Plantillas::fueraDeLaPlantilla() as $f) {
            $this->warn("Aviso: {$f['jugador']} ya no está en la plantilla de {$f['equipo']} ({$f['partido']->homeTeam->name} vs {$f['partido']->awayTeam->name}). La baja sigue contando: revísala.");
        }

        return $fallo ? self::FAILURE : self::SUCCESS;
    }
}
