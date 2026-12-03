<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\Season;
use App\Services\ApiFootball\DatosDeFutbol;
use App\Services\ApiFootball\LimiteDeConsultasAlcanzado;
use App\Services\FootballDataOrg\ClienteFootballDataOrg;
use App\Services\Sincronizacion\SincronizadorApiFootball;
use App\Services\Sincronizacion\SincronizadorFootballDataOrg;
use Illuminate\Console\Command;
use RuntimeException;

class ActualizarDatos extends Command
{
    protected $signature = 'datos:actualizar';

    protected $description = 'Actualiza la temporada actual según el plan configurado en .env';

    private bool $fallo = false;

    public function handle(): int
    {
        $pro = config('services.api_football.plan') === 'pro';

        if ($pro) {
            $this->conApiFootball();
        }

        // Cada fuente se usa solo donde la otra no llega
        $this->conFootballDataOrg($pro ? config('fuentes.pro_completar') : []);

        return $this->fallo ? self::FAILURE : self::SUCCESS;
    }

    // $cubiertas: competiciones cuyos partidos ya trae API-Football
    private function conFootballDataOrg(array $cubiertas): void
    {
        $cliente = app(ClienteFootballDataOrg::class);
        $guardar = app(SincronizadorFootballDataOrg::class);

        foreach (config('fuentes.football_data_org') as $id => $codigo) {
            if (! in_array($id, $cubiertas, true)) {
                $this->intentar($id, fn (Season $temporada) => $guardar->partidos($temporada, $cliente->get("competitions/{$codigo}/matches")));
            }
        }

        // Calendario de las ligas con CSV: los resultados con estadísticas llegan después con el CSV
        foreach (config('fuentes.calendario') as $id => $codigo) {
            $this->intentar($id, function (Season $temporada) use ($cliente, $guardar, $codigo) {
                $saltados = $guardar->partidos($temporada, $cliente->get("competitions/{$codigo}/matches"), soloConCsv: true);

                if ($saltados) {
                    $this->warn('Equipos sin emparejar (revisar en /admin/equipos): '.implode(', ', $saltados));
                }
            }, 'calendario');
        }

        // Los goleadores salen de aquí con cualquier plan
        foreach (config('fuentes.goleadores') as $id => $codigo) {
            $this->intentar($id, fn (Season $temporada) => $guardar->goleadores($temporada, $cliente->get(ClienteFootballDataOrg::rutaGoleadores($codigo))), 'goleadores');
        }
    }

    private function conApiFootball(): void
    {
        $datos = app(DatosDeFutbol::class);
        $guardar = app(SincronizadorApiFootball::class);

        foreach (config('fuentes.pro_completar') as $id) {
            $this->intentar($id, function (Season $temporada) use ($datos, $guardar, $id) {
                $guardar->partidos($temporada, $datos->partidosDeLiga($id, $temporada->year));
                $guardar->lesionados($temporada, $datos->lesionados($id, $temporada->year));

                // Estadísticas de los terminados que aún no las tienen, los más nuevos primero
                $pendientes = $temporada->fixtures()
                    ->whereIn('status', ['FT', 'AET', 'PEN'])
                    ->whereNotNull('api_football_id')
                    ->whereDoesntHave('stats', fn ($q) => $q->whereNotNull('corners'))
                    ->orderByDesc('kickoff_at')
                    ->get();

                foreach ($pendientes as $partido) {
                    $guardar->estadisticas($partido, $datos->estadisticasDePartido($partido->api_football_id));
                }
            });
        }
    }

    private function intentar(int $id, callable $tarea, string $que = 'actualizada'): void
    {
        $competicion = Competition::where('api_football_id', $id)->first();
        $temporada = $competicion?->seasons()->where('current', true)->orderByDesc('year')->first();

        if (! $temporada) {
            $this->error("Competición {$id}: no está cargada. Corre: php artisan ligas:cargar");
            $this->fallo = true;

            return;
        }

        try {
            $tarea($temporada);
            $this->info("{$competicion->name} {$temporada->year}: {$que}.");
        } catch (LimiteDeConsultasAlcanzado $e) {
            $this->warn("{$competicion->name}: {$e->getMessage()} Se completa en la próxima corrida.");
        } catch (RuntimeException $e) {
            $this->error("{$competicion->name}: {$e->getMessage()}");
            report($e);
            $this->fallo = true;
        }
    }
}
