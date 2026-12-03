<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\Fixture;
use Illuminate\Console\Command;

class VerProximos extends Command
{
    protected $signature = 'partidos:proximos {--dias=7 : Cuántos días hacia adelante} {--competicion= : Id, nombre o "país nombre"} {--todas : También ligas que no están activas}';

    protected $description = 'Lista los partidos por jugar guardados (hora de El Salvador)';

    public function handle(): int
    {
        $copa = null;

        if ($this->option('competicion')) {
            $encontradas = Competition::buscar($this->option('competicion'));

            if ($encontradas->count() !== 1) {
                $this->error($encontradas->isEmpty() ? 'No encuentro la competición.' : 'Hay varias con ese nombre: usa el id ('.$encontradas->pluck('id')->join(', ').').');

                return self::FAILURE;
            }

            $copa = $encontradas->first();
        }

        $partidos = Fixture::with(['homeTeam', 'awayTeam', 'season.competition'])
            ->where('status', 'NS')
            ->whereBetween('kickoff_at', [now(), now()->addDays((int) $this->option('dias'))])
            ->whereHas('season.competition', function ($q) use ($copa) {
                if ($copa) {
                    $q->whereKey($copa->id);
                } elseif (! $this->option('todas')) {
                    // Ligas activas y todas las copas (las ligas extra solo dan datos al modelo cruzado)
                    $q->where(fn ($q) => $q->where('active', true)->orWhere('type', 'copa'));
                }
            })
            ->orderBy('kickoff_at')
            ->get();

        if ($partidos->isEmpty()) {
            $this->line('No hay partidos por jugar guardados en esos días.');

            return self::SUCCESS;
        }

        $this->table(['Fecha', 'Hora', 'Competición', 'Partido', 'Ronda', 'Árbitro'], $partidos->map(fn (Fixture $f) => [
            $f->kickoff_at->copy()->local()->translatedFormat('D d/m'),
            $f->kickoff_at->copy()->local()->format('H:i'),
            "{$f->season->competition->name} ({$f->season->competition->country})",
            "{$f->homeTeam->name} - {$f->awayTeam->name}",
            $f->round ?? '',
            $f->referee ?? '',
        ]));

        return self::SUCCESS;
    }
}
