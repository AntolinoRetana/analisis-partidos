<?php

namespace App\Http\Controllers;

use App\Futbol\Bajas\ParteDelJugador;
use App\Futbol\Pronostico\Pronosticador;
use App\Futbol\Pronostico\SinDatosParaPronosticar;
use App\Models\Absence;
use App\Models\Fixture;
use App\Services\Pronosticos\GuardadorDePronosticos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

// Bajas marcadas por el administrador. Solo antes del inicio: después el pronóstico queda fijo.
// El pronóstico se recalcula en el momento (no en la cola); si no se puede, la baja no se guarda.
class BajasController extends Controller
{
    public function __construct(private Pronosticador $pronosticador, private GuardadorDePronosticos $guardador) {}

    public function store(Request $request, Fixture $partido, ParteDelJugador $partes): RedirectResponse
    {
        $this->antesDelInicio($partido);
        $datos = $request->validate([
            'equipo' => ['required', Rule::in(['local', 'visita'])],
            'jugador' => ['required', 'string', 'max:120'],
            'puesto' => ['required', Rule::in(['ataque', 'defensa'])],
            'impacto' => ['nullable', Rule::in(['bajo', 'medio', 'alto'])],
        ]);
        $equipo = $datos['equipo'] === 'local' ? $partido->home_team_id : $partido->away_team_id;
        $nombre = trim($datos['jugador']);
        $enLaTabla = isset($partes->delEquipo($partido, $equipo)[$nombre]);

        // Defensa o portero, o atacante que no está en la tabla de goleadores: hay que elegir el impacto
        if (empty($datos['impacto']) && ($datos['puesto'] === 'defensa' || ! $enLaTabla)) {
            throw ValidationException::withMessages(['impacto' => 'Elige el impacto: el jugador no está en la tabla de goleadores o es defensa o portero.']);
        }

        // Un atacante de la tabla cuenta por su parte de goles + asistencias, salvo que se elija un impacto
        $this->conRecalculo($partido, fn () => Absence::updateOrCreate(
            ['fixture_id' => $partido->id, 'team_id' => $equipo, 'player_name' => $nombre],
            ['position' => $datos['puesto'], 'impact' => $datos['impacto'] ?? null, 'user_id' => $request->user()->id],
        ));

        return back()->with('aviso', "Baja de {$nombre} guardada. El pronóstico ya está recalculado.");
    }

    public function destroy(Fixture $partido, Absence $baja): RedirectResponse
    {
        $this->antesDelInicio($partido);
        abort_unless($baja->fixture_id === $partido->id, 404);
        $this->conRecalculo($partido, fn () => $baja->delete());

        return back()->with('aviso', "Baja de {$baja->player_name} quitada. El pronóstico ya está recalculado.");
    }

    // "Bajas revisadas, sin novedades": no cambia ninguna probabilidad, solo el estado de la revisión
    public function revisadas(Fixture $partido): RedirectResponse
    {
        $this->antesDelInicio($partido);

        DB::transaction(function () use ($partido) {
            $partido->update(['absences_reviewed_at' => now()]);

            foreach ($partido->predictions()->where('absences', 'sin_revisar')->get() as $p) {
                $p->update(['absences' => 'revisadas', 'details' => array_replace_recursive($p->details, ['bajas' => ['estado' => 'revisadas']])]);
            }
        });

        return back()->with('aviso', 'Bajas revisadas, sin novedades.');
    }

    private function antesDelInicio(Fixture $partido): void
    {
        abort_unless($partido->status === 'NS' && $partido->kickoff_at->isFuture(), 403, 'El partido ya empezó: las bajas no se pueden cambiar.');
    }

    private function conRecalculo(Fixture $partido, callable $cambio): void
    {
        try {
            DB::transaction(function () use ($partido, $cambio) {
                $cambio();
                $ahora = now()->startOfMinute();
                $this->guardador->guardar($partido, $this->pronosticador->pronosticar($partido->fresh('season.competition'), $ahora->getTimestamp()), $ahora);
            });
        } catch (SinDatosParaPronosticar|RuntimeException $e) {
            throw ValidationException::withMessages(['bajas' => 'No se guardó: '.$e->getMessage()]);
        }
    }
}
