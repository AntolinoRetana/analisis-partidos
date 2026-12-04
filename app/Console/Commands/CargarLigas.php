<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Services\ApiFootball\DatosDeFutbol;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CargarLigas extends Command
{
    protected $signature = 'ligas:cargar';

    protected $description = 'Guarda las competiciones del núcleo y las ligas extra (1 consulta por semana como máximo)';

    public function handle(DatosDeFutbol $datos): int
    {
        try {
            $recibidas = collect($datos->ligas()['response'] ?? [])
                ->keyBy(fn (array $x) => $x['country']['name'].'|'.$x['league']['name']);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $faltan = [];

        DB::transaction(function () use ($recibidas, &$faltan) {
            foreach ([...config('ligas.nucleo'), ...config('ligas.extra')] as $liga) {
                $dato = $recibidas->get($liga['pais'].'|'.$liga['nombre']);

                if ($dato) {
                    $this->guardar($dato, $liga);
                } else {
                    $faltan[] = "{$liga['nombre']} ({$liga['pais']})";
                }
            }
        });

        $this->info('Competiciones guardadas: '.Competition::count());

        if ($faltan) {
            $this->error('No se encontraron: '.implode(', ', $faltan));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function guardar(array $dato, array $liga): void
    {
        $competicion = Competition::firstOrNew(['api_football_id' => $dato['league']['id']]);

        // 'activa' y 'calibracion' solo se ponen al crear, para no pisar cambios posteriores
        if (! $competicion->exists) {
            $competicion->active = $liga['activa'] ?? false;
            $competicion->calibration = $liga['calibracion'] ?? false;
        }

        $competicion->fill([
            'name' => $dato['league']['name'],
            'country' => $dato['country']['name'],
            'type' => $dato['league']['type'] === 'League' ? 'liga' : 'copa',
            'csv_code' => $liga['csv'] ?? null,
        ])->save();

        foreach ($dato['seasons'] as $temporada) {
            // Desde 2022: alcanza para la prueba con temporadas pasadas
            if ($temporada['year'] >= 2022) {
                $competicion->seasons()->updateOrCreate(['year' => $temporada['year']], [
                    'starts_on' => $temporada['start'],
                    'ends_on' => $temporada['end'],
                    'current' => $temporada['current'],
                ]);
            }
        }
    }
}
