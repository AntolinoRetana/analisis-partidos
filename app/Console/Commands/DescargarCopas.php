<?php

namespace App\Console\Commands;

use App\Models\ApiResponse;
use App\Models\Competition;
use App\Services\ApiFootball\DatosDeFutbol;
use App\Services\ApiFootball\LimiteDeConsultasAlcanzado;
use App\Services\Sincronizacion\SincronizadorApiFootball;
use Illuminate\Console\Command;
use RuntimeException;

// Partidos de copas de temporadas pasadas, para el modelo cruzado. Cada temporada se pide una sola vez.
class DescargarCopas extends Command
{
    // Las que permite el plan gratis
    private const TEMPORADAS = [2022, 2023, 2024];

    protected $signature = 'copas:descargar {--confirmar : Gastar las consultas (sin esto solo las cuenta)}';

    protected $description = 'Descarga las copas 2022-2024 para el modelo cruzado (1 consulta por copa y temporada)';

    public function handle(DatosDeFutbol $datos, SincronizadorApiFootball $guardar): int
    {
        $pendientes = [];
        $faltan = [];

        foreach (config('ligas.copas_cruzado') as $copa) {
            $competicion = Competition::where(['country' => $copa['pais'], 'name' => $copa['nombre'], 'type' => 'copa'])->first();

            if (! $competicion) {
                $faltan[] = "{$copa['nombre']} ({$copa['pais']})";

                continue;
            }

            foreach (self::TEMPORADAS as $anio) {
                $llave = "fixtures?league={$competicion->api_football_id}&season={$anio}";
                $pendientes[] = [$competicion, $anio, ApiResponse::where('key', $llave)->exists()];
            }
        }

        if ($faltan) {
            $this->error('No están cargadas: '.implode(', ', $faltan).'. Corre: php artisan ligas:cargar');

            return self::FAILURE;
        }

        $nuevas = count(array_filter($pendientes, fn ($p) => ! $p[2]));
        $this->info('Copas y temporadas: '.count($pendientes).". Consultas a API-Football: {$nuevas} (el resto ya está guardado).");

        if (! $this->option('confirmar')) {
            $this->line('No se gastó nada. Para descargar: php artisan copas:descargar --confirmar');

            return self::SUCCESS;
        }

        $resultado = self::SUCCESS;

        foreach ($pendientes as [$competicion, $anio]) {
            try {
                $temporada = $competicion->seasons()->firstOrCreate(['year' => $anio]);
                $respuesta = $datos->partidosDeTemporadaTerminada($competicion->api_football_id, $anio);
                $guardar->partidos($temporada, $respuesta);
                $this->line("{$competicion->name} ({$competicion->country}) {$anio}: ".count($respuesta['response'] ?? []).' partidos.');
            } catch (LimiteDeConsultasAlcanzado $e) {
                $this->warn($e->getMessage().' Lo que falta se descarga en otra corrida.');

                return self::FAILURE;
            } catch (RuntimeException $e) {
                $this->error("{$competicion->name} {$anio}: {$e->getMessage()}");
                $resultado = self::FAILURE;
            }
        }

        return $resultado;
    }
}
