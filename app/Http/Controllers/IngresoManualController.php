<?php

namespace App\Http\Controllers;

use App\Jobs\CalcularPronostico;
use App\Models\Competition;
use App\Models\Team;
use App\Services\Partidos\IngresoManual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use RuntimeException;

class IngresoManualController extends Controller
{
    public function create(): View
    {
        return view('partidos.nuevo', [
            'competiciones' => Competition::where('active', true)->orWhere('type', 'copa')->orderBy('name')->orderBy('country')->get(),
            'equipos' => Team::orderBy('name')->get(['id', 'name', 'country']),
        ]);
    }

    public function store(Request $request, IngresoManual $ingreso): RedirectResponse
    {
        $datos = $request->validate([
            'competicion' => ['required', 'exists:competitions,id'],
            'local' => ['required', 'string'],
            'visita' => ['required', 'string'],
            'fecha' => ['required', 'date_format:Y-m-d\TH:i'],
            'ronda' => ['nullable', 'string', 'max:100'],
            'goles_local' => ['nullable', 'integer', 'between:0,99', 'required_with:goles_visita'],
            'goles_visita' => ['nullable', 'integer', 'between:0,99', 'required_with:goles_local'],
        ]);

        $inicio = Carbon::createFromFormat('Y-m-d\TH:i', $datos['fecha'], config('app.display_timezone'))->utc();
        $marcador = isset($datos['goles_local']) ? [(int) $datos['goles_local'], (int) $datos['goles_visita']] : null;

        // El campo de equipo llega como "Nombre #12"
        $equipo = fn (string $texto) => preg_match('/#(\d+)\s*$/', $texto, $m) ? Team::find($m[1]) : null;
        $local = $equipo($datos['local']);
        $visita = $equipo($datos['visita']);

        if (! $local || ! $visita) {
            return back()->withInput()->withErrors(['local' => 'Elige los dos equipos de la lista.']);
        }

        if ($marcador && $inicio->isFuture()) {
            return back()->withInput()->withErrors(['goles_local' => 'Un partido que no se ha jugado no puede tener marcador.']);
        }

        try {
            $partido = $ingreso->guardar(Competition::find($datos['competicion']), $local, $visita, $inicio, $marcador,
                $request->boolean('neutral'), $datos['ronda'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['competicion' => $e->getMessage()]);
        }

        CalcularPronostico::dispatch($partido->id);

        return redirect()->route('partidos.show', $partido)->with('aviso', 'Partido guardado. El pronóstico se calcula en unos segundos: recarga la página.');
    }
}
