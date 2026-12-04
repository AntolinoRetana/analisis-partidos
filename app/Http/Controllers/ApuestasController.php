<?php

namespace App\Http\Controllers;

use App\Apuestas\AjustesDeApuestas;
use App\Apuestas\AnotadorDeApuestas;
use App\Apuestas\LimitesDePerdida;
use App\Futbol\Confianza\Nivel;
use App\Models\Bet;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Services\Presentacion\NombreDeOpcion;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

// Anotar apuestas: cada usuario anota y ve solo las suyas
class ApuestasController extends Controller
{
    // Formulario para anotar una opción del último pronóstico guardado de un partido por jugar
    public function crear(Request $request, Fixture $partido, AjustesDeApuestas $ajustes, LimitesDePerdida $limites): View|RedirectResponse
    {
        $p = $this->pronostico($partido);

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
            'opciones' => $this->opciones($partido, $p),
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

        $p = $this->pronostico($partido);

        if (! $p) {
            return back()->withErrors(['apuesta' => 'El partido ya empezó: no se puede anotar.']);
        }

        [$mercado, $opcion] = array_pad(explode('|', $datos['opcion'], 2), 2, '');
        $real = $datos['modo'] === Bet::REAL;
        $apuesta = $anotador->anotar($request->user(), $datos['modo'],
            [['pronostico' => $p, 'mercado' => $mercado, 'opcion' => $opcion, 'cuota' => $datos['cuota']]],
            (float) ($real ? $datos['monto'] : $datos['unidades']));

        return redirect()->route('partidos.show', $partido)->with('aviso', self::textoAnotada($apuesta));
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

        return redirect()->route('apuestas.manual')->with('aviso', self::textoAnotada($apuesta));
    }

    public static function textoAnotada(Bet $apuesta): string
    {
        $texto = $apuesta->mode === Bet::REAL ? 'Apuesta real anotada (registro).' : 'Apuesta de práctica anotada.';

        if ($apuesta->warnings) {
            $texto .= ' Avisos: '.implode(', ', array_map(fn ($a) => mb_strtolower(config("apuestas.avisos.{$a}", $a)), $apuesta->warnings)).'.';
        }

        return $texto;
    }

    // El mismo pronóstico que muestra el reporte (el último guardado), solo si el partido no ha empezado
    private function pronostico(Fixture $partido): ?Prediction
    {
        if ($partido->status !== 'NS' || ! $partido->kickoff_at->isFuture()) {
            return null;
        }

        return $partido->predictions()->orderByDesc('updated_at')->orderByDesc('id')->first();
    }

    // [tipo => ['nombre' => , 'opciones' => [['valor' => 'mercado|opción', 'texto' => , 'p' => , 'nivel' => Nivel]]]]
    private function opciones(Fixture $partido, Prediction $p): array
    {
        $local = $partido->homeTeam->name;
        $visita = $partido->awayTeam->name;
        $grupos = [];

        foreach ($p->markets()->whereNotNull('confidence')->orderByDesc('probability')->get() as $m) {
            $tipo = TiposDeMercado::de($m->market);

            if ($tipo !== null) {
                $grupos[$tipo][] = [
                    'valor' => "{$m->market}|{$m->selection}",
                    'texto' => NombreDeOpcion::texto($m->market, $m->selection, $local, $visita),
                    'p' => $m->probability,
                    'nivel' => Nivel::from($m->confidence),
                ];
            }
        }

        return collect(TiposDeMercado::TIPOS)->filter(fn ($n, $tipo) => isset($grupos[$tipo]))
            ->map(fn ($nombre, $tipo) => ['nombre' => $nombre, 'opciones' => $grupos[$tipo]])->all();
    }
}
