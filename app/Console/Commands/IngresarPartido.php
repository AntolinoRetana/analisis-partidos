<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

// Para partidos que ninguna fuente trae (por ejemplo, Europa League sin plan Pro)
class IngresarPartido extends Command
{
    protected $signature = 'partido:ingresar {competicion : Id, nombre o "país nombre"} {local} {visita}
        {fecha : Fecha y hora en El Salvador, por ejemplo "2026-12-10 14:00"}
        {--marcador= : Resultado a los 90 minutos, por ejemplo 2-1 (vacío = aún no se juega)}
        {--neutral : Campo neutral}
        {--ronda= : Ronda o jornada}
        {--crear-equipos : Crea los equipos que no existan}';

    protected $description = 'Guarda a mano un partido (si ya existe del mismo cruce, lo actualiza)';

    // Una fuente que traiga el mismo cruce en estos días lo une con el ingresado a mano
    private const DIAS_DE_MARGEN = 3;

    public function handle(): int
    {
        $copas = Competition::buscar($this->argument('competicion'));

        if ($copas->count() !== 1) {
            $this->error($copas->isEmpty() ? 'No encuentro la competición.'
                : 'Hay varias competiciones con ese nombre: '.$copas->map(fn ($c) => "{$c->id} ({$c->name}, {$c->country})")->join(', ').'. Usa el id.');

            return self::FAILURE;
        }

        $competicion = $copas->first();
        $local = $this->equipo($this->argument('local'));
        $visita = $this->equipo($this->argument('visita'));
        $marcador = $this->marcador();

        if (! $local || ! $visita || $marcador === false || $local->is($visita)) {
            if ($local && $local->is($visita)) {
                $this->error('Local y visita son el mismo equipo.');
            }

            return self::FAILURE;
        }

        $inicio = Carbon::parse($this->argument('fecha'), config('app.display_timezone'))->utc();
        $dia = $inicio->toDateString();
        $temporada = $competicion->seasons()->whereDate('starts_on', '<=', $dia)->whereDate('ends_on', '>=', $dia)->orderByDesc('year')->first();

        if (! $temporada) {
            $this->error("{$competicion->name} no tiene una temporada que incluya el {$dia}.");

            return self::FAILURE;
        }

        $partido = Fixture::where(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id])
            ->whereBetween('kickoff_at', [$inicio->copy()->subDays(self::DIAS_DE_MARGEN), $inicio->copy()->addDays(self::DIAS_DE_MARGEN)])
            ->first() ?? new Fixture(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id]);
        $nuevo = ! $partido->exists;

        $partido->fill([
            'kickoff_at' => $inicio,
            'status' => $marcador ? 'FT' : 'NS',
            'home_goals' => $marcador[0] ?? null,
            'away_goals' => $marcador[1] ?? null,
        ]);

        // Sin --neutral se deja como estaba: decide la regla de config/modelo.php
        if ($this->option('neutral')) {
            $partido->neutral = true;
        }

        if ($this->option('ronda')) {
            $partido->round = $this->option('ronda');
        }

        $partido->save();

        $this->info(($nuevo ? 'Guardado' : 'Actualizado')." (id {$partido->id}): {$local->name} vs {$visita->name}, {$competicion->name} {$temporada->year}, "
            .$inicio->copy()->local()->format('d/m/Y H:i').($marcador ? ", {$marcador[0]}-{$marcador[1]}" : ', por jugar').'.');

        return self::SUCCESS;
    }

    private function equipo(string $nombre): ?Team
    {
        $encontrados = Team::porNombre($nombre);

        if ($encontrados->count() === 1) {
            return $encontrados->first();
        }

        if ($encontrados->isEmpty() && $this->option('crear-equipos')) {
            $this->line("Equipo nuevo: {$nombre}. Revisa su nombre en /admin/equipos si luego llega de otra fuente.");

            return Team::create(['name' => $nombre]);
        }

        $this->error($encontrados->isEmpty() ? "No encuentro el equipo \"{$nombre}\" (usa --crear-equipos si es nuevo)."
            : "Hay varios equipos llamados \"{$nombre}\": ".$encontrados->pluck('id')->join(', ').'. Usa el id.');

        return null;
    }

    // [goles local, goles visita], null si no se indicó, false si está mal escrito
    private function marcador(): array|null|false
    {
        $texto = $this->option('marcador');

        if ($texto === null || $texto === '') {
            return null;
        }

        if (! preg_match('/^(\d{1,2})-(\d{1,2})$/', trim($texto), $m)) {
            $this->error('El marcador debe escribirse así: 2-1');

            return false;
        }

        return [(int) $m[1], (int) $m[2]];
    }
}
