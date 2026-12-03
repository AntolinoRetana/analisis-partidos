<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\Team;
use App\Services\Partidos\IngresoManual;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use RuntimeException;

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

    public function handle(IngresoManual $ingreso): int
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

        if (! $local || ! $visita || $marcador === false) {
            return self::FAILURE;
        }

        $inicio = Carbon::parse($this->argument('fecha'), config('app.display_timezone'))->utc();

        try {
            $partido = $ingreso->guardar($competicion, $local, $visita, $inicio, $marcador, (bool) $this->option('neutral'), $this->option('ronda'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($partido->wasRecentlyCreated ? 'Guardado' : 'Actualizado')." (id {$partido->id}): {$local->name} vs {$visita->name}, {$competicion->name} {$partido->season->year}, "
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
