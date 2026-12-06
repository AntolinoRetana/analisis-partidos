<?php

namespace App\Console\Commands;

use App\Services\ApiFootball\LimiteDeConsultasAlcanzado;
use App\Services\FootballDataOrg\DemasiadasConsultas;
use App\Services\Sincronizacion\ResultadosRecientes;
use App\Telegram\ResultadosDeApuestas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class TraerResultadosRecientes extends Command
{
    protected $signature = 'resultados:recientes {--ver : Solo mostrar los partidos pendientes, sin consultar}';

    protected $description = 'Trae el resultado final de los partidos que ya terminaron (una consulta a football-data.org, o ninguna)';

    public function handle(ResultadosRecientes $resultados, ResultadosDeApuestas $avisos): int
    {
        if ($this->option('ver')) {
            $pendientes = $resultados->pendientes();
            $this->info("{$pendientes->count()} partidos esperan su resultado.");

            foreach ($pendientes as $f) {
                $this->line("  {$f->kickoff_at->local()->format('d/m H:i')} {$f->homeTeam->name} - {$f->awayTeam->name} ({$f->status})");
            }

            return self::SUCCESS;
        }

        try {
            $r = $resultados->traer();
        } catch (LimiteDeConsultasAlcanzado|DemasiadasConsultas $e) {
            // No es un error: se vuelve a intentar en la próxima hora
            $this->warn("{$e->getMessage()} Se intenta en la próxima hora.");

            return self::SUCCESS;
        }

        if ($r['pendientes'] === 0) {
            $this->info('Ningún partido espera su resultado: no se consultó nada.');

            return self::SUCCESS;
        }

        $this->info("{$r['pendientes']} partidos esperaban su resultado; {$r['consultas']} consulta; {$r['con_resultado']} ya lo tienen.");

        if ($r['apuestas'] !== null) {
            $this->line('Historial marcado y apuestas revisadas: '.collect($r['apuestas'])->map(fn ($n, $e) => str_replace('_', ' ', $e).' '.$n)->implode(', ').'.');

            // Las apuestas liquidadas aquí también se avisan por Telegram; un fallo del aviso no cambia nada
            try {
                $avisos->avisar();
            } catch (Throwable $e) {
                Log::warning('Telegram: no se pudo avisar los resultados ('.class_basename($e).').');
            }
        }

        return self::SUCCESS;
    }
}
