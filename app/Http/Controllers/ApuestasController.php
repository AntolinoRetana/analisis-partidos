<?php

namespace App\Http\Controllers;

use App\Apuestas\AjustesDeApuestas;
use App\Apuestas\AnotadorDeApuestas;
use App\Apuestas\LimitesDePerdida;
use App\Apuestas\LiquidadorDeApuestas;
use App\Apuestas\OpcionesParaAnotar;
use App\Models\Bet;
use App\Models\BetLeg;
use App\Models\BetSelection;
use App\Models\Fixture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

// Anotar apuestas y "Mis apuestas": cada usuario anota y ve solo las suyas
class ApuestasController extends Controller
{
    // Mis apuestas: pendientes arriba, después las liquidadas. Filtro práctica o real.
    public function index(Request $request, LiquidadorDeApuestas $liquidador): View
    {
        $modo = $request->query('modo') === Bet::REAL ? Bet::REAL : Bet::PRACTICA;
        $base = Bet::de($request->user())->where('mode', $modo);
        $con = ['legs.fixture.homeTeam', 'legs.fixture.awayTeam', 'legs.conditions.fixture', 'selections.fixture'];
        $pendientes = (clone $base)->whereNull('settled_at')->with($con)->orderByDesc('placed_at')->orderByDesc('id')->get();
        $liquidadas = (clone $base)->whereNotNull('settled_at')->with($con)->orderByDesc('settled_at')->orderByDesc('id')
            ->paginate(30)->withQueryString();
        $todas = (clone $base)->whereNotNull('settled_at')->with('selections')->get();

        // En real se separa lo que está dentro del sistema (todo con pronóstico de nivel Media o más) de lo de fuera
        $grupos = ['todas' => $todas];

        if ($modo === Bet::REAL) {
            $grupos['dentro'] = $todas->filter(fn (Bet $b) => $b->dentroDelSistema());
            $grupos['fuera'] = $todas->reject(fn (Bet $b) => $b->dentroDelSistema());
        }

        return view('apuestas.index', [
            'modo' => $modo,
            'pendientes' => $pendientes,
            'liquidadas' => $liquidadas,
            'totales' => array_map(fn ($g) => [
                'apuestas' => $g->count(),
                'apostado' => $g->sum('stake'),
                'cobrado' => $g->sum(fn (Bet $b) => $b->stake + $b->profit),
                'saldo' => $g->sum('profit'),
            ], $grupos),
            'enJuego' => $pendientes->sum('stake'),
            // Condiciones y patas que esperan que el usuario las marque
            'aMano' => $pendientes->flatMap->selections->filter(fn (BetSelection $s) => $liquidador->esperaAlUsuario($s))->pluck('id')->flip()->all(),
            'patasAMano' => $pendientes->flatMap->legs->filter(fn (BetLeg $l) => $liquidador->pataAMano($l))->pluck('id')->flip()->all(),
            'borrables' => $pendientes->filter(fn (Bet $b) => self::sePuedeBorrar($b))->pluck('id')->flip()->all(),
        ]);
    }

    // El usuario marca una selección que el sistema no puede saber (sin pronóstico o sin datos)
    public function marcar(Request $request, BetSelection $seleccion, LiquidadorDeApuestas $liquidador): RedirectResponse
    {
        abort_unless($seleccion->bet->user_id === $request->user()->id, 404);
        $datos = $request->validate(['resultado' => ['required', Rule::in(LiquidadorDeApuestas::RESULTADOS)]]);
        $liquidador->marcarAMano($seleccion, $datos['resultado']);

        return redirect()->route('apuestas.index', ['modo' => $seleccion->bet->mode])->with('aviso', 'Resultado guardado.');
    }

    // "Corregir número" (o escribirlo si la fuente no lo trae) de una condición de línea libre: lo que dijo Bet365
    public function corregir(Request $request, BetSelection $seleccion, LiquidadorDeApuestas $liquidador): RedirectResponse
    {
        abort_unless($seleccion->bet->user_id === $request->user()->id, 404);
        $datos = $request->validate(['numero' => ['required', 'integer', 'min:0', 'max:999']], [], ['numero' => 'número']);
        $liquidador->corregir($seleccion, (int) $datos['numero']);

        return redirect()->route('apuestas.index', ['modo' => $seleccion->bet->mode])->with('aviso', 'Número guardado: la apuesta se volvió a liquidar.');
    }

    // El usuario marca una pata con una condición anulada (Bet365 recalcula la cuota de esa pata)
    public function marcarPata(Request $request, BetLeg $pata, LiquidadorDeApuestas $liquidador): RedirectResponse
    {
        abort_unless($pata->bet->user_id === $request->user()->id, 404);
        $datos = $request->validate([
            'resultado' => ['required', Rule::in(LiquidadorDeApuestas::RESULTADOS)],
            'cuota' => ['required_if:resultado,ganada', 'nullable', 'numeric'],
        ], [], ['cuota' => 'cuota']);
        $liquidador->marcarPata($pata, $datos['resultado'], isset($datos['cuota']) ? (float) $datos['cuota'] : null);

        return redirect()->route('apuestas.index', ['modo' => $pata->bet->mode])->with('aviso', 'Resultado de la pata guardado.');
    }

    // Solo antes del inicio de todos sus partidos: después, la apuesta queda como está
    public function borrar(Request $request, Bet $apuesta): RedirectResponse
    {
        abort_unless($apuesta->user_id === $request->user()->id, 404);

        if (! self::sePuedeBorrar($apuesta)) {
            return back()->withErrors(['apuesta' => 'Solo se borra una apuesta pendiente antes de que empiece su partido.']);
        }

        $apuesta->delete();

        return redirect()->route('apuestas.index', ['modo' => $apuesta->mode])->with('aviso', 'Apuesta borrada.');
    }

    // Pendiente y con todos sus partidos por empezar (las selecciones sin pronóstico no tienen hora: no se borran)
    private static function sePuedeBorrar(Bet $apuesta): bool
    {
        return $apuesta->settled_at === null && $apuesta->selections->every(
            fn (BetSelection $s) => $s->fixture !== null && OpcionesParaAnotar::porJugar($s->fixture));
    }

    // Formulario para anotar una opción del último pronóstico guardado de un partido por jugar
    public function crear(Request $request, Fixture $partido, AjustesDeApuestas $ajustes, LimitesDePerdida $limites): View|RedirectResponse
    {
        $p = OpcionesParaAnotar::pronostico($partido);

        if (! $p) {
            return redirect()->route('partidos.show', $partido)->withErrors(['apuesta' => 'Solo se anota antes del inicio y con pronóstico guardado.']);
        }

        $usuario = $request->user();
        $vigentes = $ajustes->vigentes($usuario);

        if (! $vigentes) {
            return redirect()->route('apuestas.ajustes')->with('aviso', 'Antes de anotar, guarda tus ajustes de apuestas (banca y límites).');
        }

        return view('apuestas.anotar', [
            'partido' => $partido,
            'opciones' => OpcionesParaAnotar::de($partido, $p),
            'elegida' => $request->query('opcion'),
            'unidad' => AjustesDeApuestas::unidad($vigentes),
            'unidadReal' => AjustesDeApuestas::unidad($vigentes, true),
            'ajustes' => $vigentes,
            'usadas' => collect([Bet::PRACTICA, Bet::REAL])->mapWithKeys(fn ($modo) => [$modo => [
                'dia' => $limites->usadas($usuario, $modo, 'dia'), 'semana' => $limites->usadas($usuario, $modo, 'semana'),
            ]])->all(),
        ]);
    }

    public function guardar(Request $request, Fixture $partido, AnotadorDeApuestas $anotador): RedirectResponse
    {
        $datos = $request->validate([
            'modo' => ['required', Rule::in([Bet::PRACTICA, Bet::REAL])],
            'opcion' => ['required', 'string', 'max:200'],
            'cuota' => ['required', 'numeric'],
            'unidades' => ['required_if:modo,practica', 'nullable', Rule::in(['1', '0.5'])],
            'monto' => ['required_if:modo,real', 'nullable', 'numeric', 'gt:0'],
        ], [], ['cuota' => 'cuota', 'monto' => 'monto', 'unidades' => 'unidades']);

        $p = OpcionesParaAnotar::pronostico($partido);

        if (! $p) {
            return back()->withErrors(['apuesta' => 'El partido ya empezó: no se puede anotar.']);
        }

        [$mercado, $opcion] = OpcionesParaAnotar::separar($datos['opcion']);
        $real = $datos['modo'] === Bet::REAL;
        $apuesta = $anotador->anotar($request->user(), $datos['modo'],
            [['pronostico' => $p, 'mercado' => $mercado, 'opcion' => $opcion, 'cuota' => $datos['cuota']]],
            (float) ($real ? $datos['monto'] : $datos['unidades']));

        return redirect()->route('apuestas.index', ['modo' => $apuesta->mode])->with('aviso', self::textoAnotada($apuesta));
    }

    // Apuesta real escrita a mano, sin pronóstico (otra liga, otro mercado)
    public function crearManual(): View
    {
        return view('apuestas.manual');
    }

    public function guardarManual(Request $request, AnotadorDeApuestas $anotador): RedirectResponse
    {
        $datos = $request->validate([
            'descripcion' => ['required', 'string', 'max:200'],
            'cuota' => ['required', 'numeric'],
            'monto' => ['required', 'numeric', 'gt:0'],
        ], [], ['descripcion' => 'descripción', 'cuota' => 'cuota', 'monto' => 'monto']);

        $apuesta = $anotador->anotar($request->user(), Bet::REAL,
            [['descripcion' => $datos['descripcion'], 'cuota' => $datos['cuota']]], (float) $datos['monto']);

        return redirect()->route('apuestas.index', ['modo' => Bet::REAL])->with('aviso', self::textoAnotada($apuesta));
    }

    public static function textoAnotada(Bet $apuesta): string
    {
        $texto = $apuesta->mode === Bet::REAL ? 'Apuesta real anotada (registro).' : 'Apuesta de práctica anotada.';

        if ($apuesta->warnings) {
            $texto .= ' Avisos: '.implode(', ', array_map(fn ($a) => mb_strtolower(config("apuestas.avisos.{$a}", $a)), $apuesta->warnings)).'.';
        }

        return $texto;
    }
}
