<?php

namespace App\Http\Controllers;

use App\Apuestas\AjustesDeApuestas;
use App\Apuestas\AnotadorDeApuestas;
use App\Apuestas\FoldEnArmado;
use App\Apuestas\OpcionesParaAnotar;
use App\Futbol\Confianza\Nivel;
use App\Models\Bet;
use App\Models\Fixture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

// Armador de folds: se arma en la sesión y se anota con AnotadorDeApuestas (las reglas viven allí)
class FoldController extends Controller
{
    // Elegir la opción de un partido para agregarla al fold
    public function elegir(Fixture $partido, FoldEnArmado $fold): View|RedirectResponse
    {
        $p = OpcionesParaAnotar::pronostico($partido);

        if (! $p) {
            return redirect()->route('partidos.show', $partido)->withErrors(['apuesta' => 'Solo se agrega antes del inicio y con pronóstico guardado.']);
        }

        return view('apuestas.agregar', ['partido' => $partido, 'opciones' => OpcionesParaAnotar::de($partido, $p), 'enElFold' => $fold->cuantas()]);
    }

    public function agregar(Request $request, Fixture $partido, FoldEnArmado $fold): RedirectResponse
    {
        $datos = $request->validate(['opcion' => ['required', 'string', 'max:200']]);
        $p = OpcionesParaAnotar::pronostico($partido);
        $m = $p ? OpcionesParaAnotar::mercado($p, $datos['opcion']) : null;

        if (! $m || $m->confidence === null) {
            return back()->withErrors(['apuesta' => 'Esa opción no se puede agregar (el partido empezó o la opción ya no está).']);
        }

        if ($error = $fold->agregar($partido, $datos['opcion'])) {
            return back()->withErrors(['apuesta' => $error]);
        }

        $aviso = 'Agregada al fold: '.OpcionesParaAnotar::texto($partido, $m->market, $m->selection).'.';

        // Desde el botón "+" del reporte se vuelve al reporte, para seguir eligiendo
        return $request->boolean('volver_al_reporte')
            ? redirect()->route('partidos.show', $partido)->with('aviso', $aviso.' Mi fold: '.$fold->cuantas().'.')
            : redirect()->route('apuestas.fold')->with('aviso', $aviso);
    }

    // Selección escrita a mano (solo sirve para anotar el fold en real)
    public function agregarSinPronostico(Request $request, FoldEnArmado $fold): RedirectResponse
    {
        $datos = $request->validate(['descripcion' => ['required', 'string', 'max:200']], [], ['descripcion' => 'descripción']);
        $fold->agregarSinPronostico($datos['descripcion']);

        return redirect()->route('apuestas.fold')->with('aviso', 'Agregada al fold (sin pronóstico: solo para real).');
    }

    public function quitar(string $clave, FoldEnArmado $fold): RedirectResponse
    {
        $fold->quitar($clave);

        return redirect()->route('apuestas.fold');
    }

    public function vaciar(FoldEnArmado $fold): RedirectResponse
    {
        $fold->vaciar();

        return redirect()->route('apuestas.fold')->with('aviso', 'Fold vaciado.');
    }

    // Mi fold: las selecciones, la cuota de cada una y anotar en práctica o real
    public function index(Request $request, FoldEnArmado $fold, AjustesDeApuestas $ajustes): View
    {
        $quitados = $fold->quitarEmpezados();
        $filas = array_map(fn (array $s) => $this->fila($s), $fold->selecciones());
        $conPronostico = array_filter($filas, fn ($f) => $f['p'] !== null);
        $vigentes = $ajustes->vigentes($request->user());

        return view('apuestas.fold', [
            'filas' => $filas,
            'quitados' => $quitados,
            // Dato aproximado: supone que las selecciones son independientes. Sin dato si hay alguna sin pronóstico.
            'todas' => count($conPronostico) === count($filas) && $filas !== [] ? array_product(array_column($filas, 'p')) : null,
            'ajustes' => $vigentes,
            'unidad' => $vigentes ? AjustesDeApuestas::unidad($vigentes) : null,
            'unidadReal' => $vigentes ? AjustesDeApuestas::unidad($vigentes, true) : null,
            'sinAviso' => config('apuestas.fold_sin_aviso'),
        ]);
    }

    public function anotar(Request $request, FoldEnArmado $fold, AnotadorDeApuestas $anotador): RedirectResponse
    {
        if ($quitados = $fold->quitarEmpezados()) {
            return redirect()->route('apuestas.fold')->withErrors(['apuesta' => self::textoQuitados($quitados).' Revisa el fold antes de anotarlo.']);
        }

        $selecciones = $fold->selecciones();

        if (count($selecciones) < 2) {
            return back()->withErrors(['apuesta' => 'Un fold necesita al menos 2 selecciones. Para una sola, usa "Anotar apuesta".']);
        }

        $datos = $request->validate([
            'modo' => ['required', Rule::in([Bet::PRACTICA, Bet::REAL])],
            'cuotas' => ['required', 'array'],
            'cuotas.*' => ['required', 'numeric'],
            'unidades' => ['required_if:modo,practica', 'nullable', Rule::in(['1', '0.5'])],
            'monto' => ['required_if:modo,real', 'nullable', 'numeric', 'gt:0'],
        ], [], ['cuotas.*' => 'cuota', 'monto' => 'monto', 'unidades' => 'unidades']);

        $lista = [];

        foreach ($selecciones as $s) {
            $cuota = $datos['cuotas'][$s['clave']] ?? null;

            if ($cuota === null) {
                return back()->withErrors(['apuesta' => 'Escribe la cuota de cada selección.'])->withInput();
            }

            if (isset($s['descripcion'])) {
                $lista[] = ['descripcion' => $s['descripcion'], 'cuota' => $cuota];
            } else {
                [$mercado, $opcion] = OpcionesParaAnotar::separar($s['opcion']);
                $partido = Fixture::findOrFail($s['partido']);
                $lista[] = ['pronostico' => OpcionesParaAnotar::pronostico($partido), 'mercado' => $mercado, 'opcion' => $opcion, 'cuota' => $cuota];
            }
        }

        $real = $datos['modo'] === Bet::REAL;
        $apuesta = $anotador->anotar($request->user(), $datos['modo'], $lista, (float) ($real ? $datos['monto'] : $datos['unidades']));
        $fold->vaciar();

        return redirect()->route('apuestas.index', ['modo' => $apuesta->mode])->with('aviso', ApuestasController::textoAnotada($apuesta));
    }

    private static function textoQuitados(array $quitados): string
    {
        return 'Se quitó del fold porque ya empezó: '.implode(', ', $quitados).'.';
    }

    // Una selección lista para mostrar: texto, nivel y probabilidad (o sin pronóstico)
    private function fila(array $s): array
    {
        if (isset($s['descripcion'])) {
            return ['clave' => $s['clave'], 'partido' => null, 'texto' => $s['descripcion'], 'nivel' => null, 'p' => null];
        }

        $partido = Fixture::with(['homeTeam', 'awayTeam'])->find($s['partido']);
        $m = OpcionesParaAnotar::mercado(OpcionesParaAnotar::pronostico($partido), $s['opcion']);
        [$mercado, $opcion] = OpcionesParaAnotar::separar($s['opcion']);

        return [
            'clave' => $s['clave'],
            'partido' => $partido,
            'texto' => OpcionesParaAnotar::texto($partido, $mercado, $opcion),
            'nivel' => $m?->confidence ? Nivel::from($m->confidence) : null,
            'p' => $m?->probability,
        ];
    }
}
