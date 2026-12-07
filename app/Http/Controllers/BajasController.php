<?php

namespace App\Http\Controllers;

use App\Futbol\Bajas\ParteDelJugador;
use App\Futbol\Pronostico\Pronosticador;
use App\Futbol\Pronostico\SinDatosParaPronosticar;
use App\Models\Absence;
use App\Models\AbsenceDoubt;
use App\Models\Fixture;
use App\Services\Presentacion\JugadoresDeLaBaja;
use App\Services\Pronosticos\GuardadorDePronosticos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
            // Elegido de la plantilla (id de la fuente); vacío si se escribió a mano
            'jugador_id' => ['nullable', 'integer'],
            // "Usar" el nombre sugerido o "guardar como lo escribí"
            'usar' => ['nullable', 'string', 'max:120'],
            'confirmar' => ['nullable', 'boolean'],
            'marca' => ['nullable', Rule::in(['baja', 'duda'])],
            'puesto' => ['required', Rule::in(['ataque', 'defensa'])],
            'impacto' => ['nullable', Rule::in(['bajo', 'medio', 'alto'])],
        ]);
        $lado = $datos['equipo'];
        $equipo = $lado === 'local' ? $partido->home_team_id : $partido->away_team_id;
        $tabla = $partes->delEquipo($partido, $equipo);
        $nombre = $this->nombre($datos, $equipo, $tabla);

        // Duda: solo se muestra (chip ámbar). No entra al cálculo ni recalcula el pronóstico.
        if (($datos['marca'] ?? 'baja') === 'duda') {
            if ($partido->absences()->where(['team_id' => $equipo, 'player_name' => $nombre])->exists()) {
                throw $this->error('jugador', "{$nombre} ya está marcado de baja.");
            }

            AbsenceDoubt::firstOrCreate(['fixture_id' => $partido->id, 'team_id' => $equipo, 'player_name' => $nombre], ['user_id' => $request->user()->id]);

            return $this->volver("{$nombre} en duda: solo se muestra, el pronóstico no cambia.");
        }

        $enLaTabla = isset($tabla[$nombre]);

        // Defensa o portero, o atacante que no está en la tabla de goleadores: hay que elegir el impacto
        if (empty($datos['impacto']) && ($datos['puesto'] === 'defensa' || ! $enLaTabla)) {
            throw $this->error('impacto', 'Elige el impacto: el jugador no está en la tabla de goleadores o es defensa o portero.');
        }

        // Un atacante de la tabla cuenta por su parte de goles + asistencias, salvo que se elija un impacto.
        // Si estaba en duda, deja de estarlo: ahora es baja.
        $this->conRecalculo($partido, function () use ($partido, $equipo, $nombre, $datos, $request) {
            Absence::updateOrCreate(
                ['fixture_id' => $partido->id, 'team_id' => $equipo, 'player_name' => $nombre],
                ['position' => $datos['puesto'], 'impact' => $datos['impacto'] ?? null, 'user_id' => $request->user()->id],
            );
            $partido->absenceDoubts()->where(['team_id' => $equipo, 'player_name' => $nombre])->delete();
        });

        return $this->volver("Baja de {$nombre} guardada. El pronóstico ya está recalculado.");
    }

    // El nombre que se guarda: el del jugador elegido de la plantilla (con su nombre de la tabla de goleadores), el
    // sugerido que se eligió, o el escrito. Escrito a mano y fuera de la tabla de goleadores: no se guarda en
    // silencio; se sugiere el más parecido y el administrador elige.
    private function nombre(array $datos, int $equipo, array $tabla): string
    {
        if (! empty($datos['jugador_id'])) {
            return JugadoresDeLaBaja::nombreElegido($equipo, (int) $datos['jugador_id'], $tabla)
                ?? throw $this->error('jugador', 'Ese jugador no está en la plantilla del equipo.');
        }

        $nombre = trim($datos['usar'] ?? '') !== '' ? trim($datos['usar']) : trim($datos['jugador']);

        if (isset($tabla[$nombre]) || ! empty($datos['confirmar'])) {
            return $nombre;
        }

        $deLaPlantilla = array_column(JugadoresDeLaBaja::plantilla($equipo, $tabla), 'nombre');

        // Escrito igual que en la plantilla (sin tocar la lista): es ese jugador
        if (in_array($nombre, $deLaPlantilla, true)) {
            return $nombre;
        }

        $candidatos = array_values(array_unique([...array_keys($tabla), ...$deLaPlantilla]));
        $sugerido = JugadoresDeLaBaja::sugerencia($nombre, $candidatos);
        session()->flash('sugerencia', ['lado' => $datos['equipo'], 'escrito' => $nombre, 'nombre' => $sugerido]);

        throw $this->error('jugador', 'No está en la tabla de goleadores.'.($sugerido ? " ¿Quisiste decir {$sugerido}?" : ''));
    }

    // Quita una duda (no cambia el pronóstico)
    public function quitarDuda(Fixture $partido, AbsenceDoubt $duda): RedirectResponse
    {
        $this->antesDelInicio($partido);
        abort_unless($duda->fixture_id === $partido->id, 404);
        $duda->delete();

        return $this->volver("{$duda->player_name} ya no está en duda.");
    }

    public function destroy(Fixture $partido, Absence $baja): RedirectResponse
    {
        $this->antesDelInicio($partido);
        abort_unless($baja->fixture_id === $partido->id, 404);
        $this->conRecalculo($partido, fn () => $baja->delete());

        return $this->volver("Baja de {$baja->player_name} quitada. El pronóstico ya está recalculado.");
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

        return $this->volver('Bajas revisadas, sin novedades.');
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
            // Queda anotado: si un cambio no se guarda, se sabe por qué
            Log::warning("Bajas: no se pudo recalcular el partido {$partido->id}: ".$e->getMessage());

            throw $this->error('bajas', 'No se guardó: '.$e->getMessage());
        }
    }

    // De vuelta al reporte, en la tarjeta de Bajas, con el aviso a la vista
    private function volver(string $aviso): RedirectResponse
    {
        return back()->with('aviso', $aviso)->with('aviso_bajas', $aviso)->withFragment('bajas');
    }

    private function error(string $campo, string $mensaje): ValidationException
    {
        return ValidationException::withMessages([$campo => $mensaje])->redirectTo(url()->previous().'#bajas');
    }
}
