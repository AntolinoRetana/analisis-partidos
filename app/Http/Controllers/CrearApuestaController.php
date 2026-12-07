<?php

namespace App\Http\Controllers;

use App\Apuestas\AjustesDeApuestas;
use App\Apuestas\AnotadorDeApuestas;
use App\Apuestas\FoldEnArmado;
use App\Apuestas\LineaLibre;
use App\Apuestas\OpcionesParaAnotar;
use App\Models\Bet;
use App\Models\Fixture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

// "Crear apuesta" de Bet365: varias condiciones de un mismo partido (totales con cualquier línea) en una pata.
// Se anota sola o se agrega a Mi fold. La cuota la escribe el usuario y solo mide la ganancia.
class CrearApuestaController extends Controller
{
    public function crear(Request $request, Fixture $partido, AjustesDeApuestas $ajustes): View|RedirectResponse
    {
        $p = OpcionesParaAnotar::pronostico($partido);

        if (! $p) {
            return redirect()->route('partidos.show', $partido)->withErrors(['apuesta' => 'Solo se crea antes del inicio y con pronóstico guardado.']);
        }

        $vigentes = $ajustes->vigentes($request->user());
        // Líneas que el modelo guarda con nivel: [dato => ['mas|9.5' => ['nivel' => , 'p' => ]]]
        $guardadas = [];

        foreach (LineaLibre::DATOS as $dato => [, $mercado]) {
            foreach ($p->markets()->where('market', $mercado)->whereNotNull('confidence')->get() as $m) {
                if (preg_match('/^(mas|menos)_([\d.]+)$/', $m->selection, $x)) {
                    $guardadas[$dato]["{$x[1]}|".LineaLibre::linea((float) $x[2])] = ['nivel' => $m->confidence, 'p' => $m->probability];
                }
            }
        }

        return view('apuestas.crear', [
            'partido' => $partido->load(['homeTeam', 'awayTeam']),
            'tabla' => LineaLibre::tabla($p),
            'guardadas' => $guardadas,
            'ajustes' => $vigentes,
            'unidad' => $vigentes ? AjustesDeApuestas::unidad($vigentes) : null,
            'unidadReal' => $vigentes ? AjustesDeApuestas::unidad($vigentes, true) : null,
            'enElFold' => app(FoldEnArmado::class)->cuantas(),
        ]);
    }

    public function guardar(Request $request, Fixture $partido, AnotadorDeApuestas $anotador, FoldEnArmado $fold): RedirectResponse
    {
        $maximo = (int) config('apuestas.condiciones_max');
        $datos = $request->validate([
            'accion' => ['required', Rule::in(['anotar', 'fold'])],
            'condiciones' => ['required', 'array', 'min:1', "max:{$maximo}"],
            'condiciones.*.dato' => ['required', Rule::in(array_keys(LineaLibre::DATOS))],
            'condiciones.*.lado' => ['required', Rule::in(array_keys(LineaLibre::LADOS))],
            'condiciones.*.linea' => ['required', 'numeric', 'min:0', 'max:'.LineaLibre::LINEA_MAXIMA],
            'modo' => ['required_if:accion,anotar', 'nullable', Rule::in([Bet::PRACTICA, Bet::REAL])],
            'cuota' => ['required_if:accion,anotar', 'nullable', 'numeric'],
            'unidades' => ['nullable', Rule::in(['1', '0.5'])],
            'monto' => ['nullable', 'numeric', 'gt:0'],
        ], [], ['condiciones' => 'condiciones', 'condiciones.*.linea' => 'línea', 'cuota' => 'cuota', 'monto' => 'monto']);

        $p = OpcionesParaAnotar::pronostico($partido);

        if (! $p) {
            return back()->withErrors(['apuesta' => 'El partido ya empezó: no se puede anotar.']);
        }

        $condiciones = array_map(fn ($c) => ['dato' => $c['dato'], 'lado' => $c['lado'], 'linea' => (float) $c['linea']], array_values($datos['condiciones']));

        foreach ($condiciones as $c) {
            if ($error = LineaLibre::error($c['dato'], $c['lado'], $c['linea'])) {
                throw ValidationException::withMessages(['apuesta' => $error]);
            }
        }

        if ($datos['accion'] === 'fold') {
            $como = $fold->agregarCondiciones($partido, $condiciones);
            $aviso = match ($como) {
                'nueva' => 'Agregada a Mi fold como una pata de '.count($condiciones).(count($condiciones) === 1 ? ' condición.' : ' condiciones.'),
                'sumada' => 'Sumada a la pata de este partido en Mi fold. Vuelve a escribir su cuota.',
                'repetida' => 'Esas condiciones ya estaban en Mi fold.',
            };

            return redirect()->route('apuestas.fold')->with('aviso', $aviso);
        }

        $real = $datos['modo'] === Bet::REAL;
        $cuanto = $real ? ($datos['monto'] ?? null) : ($datos['unidades'] ?? null);

        if ($cuanto === null) {
            return back()->withErrors(['apuesta' => $real ? 'Escribe el monto que apostaste.' : 'Elige 1 unidad o media.'])->withInput();
        }

        $apuesta = $anotador->anotar($request->user(), $datos['modo'],
            [['pronostico' => $p, 'cuota' => $datos['cuota'], 'condiciones' => $condiciones]], (float) $cuanto);

        return redirect()->route('apuestas.index', ['modo' => $apuesta->mode])->with('aviso', ApuestasController::textoAnotada($apuesta));
    }
}
