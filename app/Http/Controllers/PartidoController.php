<?php

namespace App\Http\Controllers;

use App\Futbol\Tabla\TablaDeLiga;
use App\Jobs\CalcularPronostico;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Services\Presentacion\CuotasDeReferencia;
use App\Services\Presentacion\FormaDelEquipo;
use App\Services\Presentacion\NombresDeMercados;
use App\Services\Presentacion\ResumenDelPartido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PartidoController extends Controller
{
    private const DIAS = [3, 7, 14];

    // Próximos partidos, desde el inicio de hoy (hora de El Salvador)
    public function index(Request $request): View
    {
        $dias = in_array((int) $request->query('dias'), self::DIAS, true) ? (int) $request->query('dias') : self::DIAS[1];
        $competicion = (int) $request->query('competicion') ?: null;
        $desde = now()->local()->startOfDay()->utc();

        $partidos = Fixture::with(['homeTeam', 'awayTeam', 'season.competition', 'predictions.markets'])
            ->deCompeticionesSeguidas()
            ->whereBetween('kickoff_at', [$desde, $desde->copy()->addDays($dias)])
            ->whereNotIn('status', ['PST', 'CANC'])
            ->orderBy('kickoff_at')->orderBy('id')
            ->get();

        $competiciones = $partidos->pluck('season.competition')->unique('id')->sortBy('name')->values();

        return view('partidos.index', [
            'dias' => $dias,
            'opcionesDias' => self::DIAS,
            'competicion' => $competicion,
            'competiciones' => $competiciones,
            'porDia' => $partidos
                ->when($competicion, fn ($c) => $c->filter(fn (Fixture $f) => $f->season->competition_id === $competicion))
                ->groupBy(fn (Fixture $f) => $f->kickoff_at->local()->toDateString()),
            'pronosticos' => $partidos->mapWithKeys(fn (Fixture $f) => [$f->id => $this->ultimoPronostico($f->predictions)]),
        ]);
    }

    public function show(Fixture $partido, FormaDelEquipo $forma, ResumenDelPartido $resumen, TablaDeLiga $tablas, CuotasDeReferencia $cuotas, NombresDeMercados $nombres): View
    {
        $partido->load(['homeTeam', 'awayTeam', 'season.competition', 'predictions.markets']);
        $competicion = $partido->season->competition;
        $p = $this->ultimoPronostico($partido->predictions);
        $equipos = ['local' => $partido->homeTeam, 'visita' => $partido->awayTeam];
        $ultimos = array_map(fn ($e) => $forma->ultimos($e, $partido->kickoff_at), $equipos);
        $local = $partido->homeTeam->name;
        $visita = $partido->awayTeam->name;

        // Posiciones antes del partido (solo en liga)
        $tabla = [];

        if ($competicion->type === 'liga') {
            $filas = collect($tablas->en($competicion, $partido->season->year, $partido->kickoff_at))->keyBy('equipo');
            $tabla = array_filter(array_map(fn ($e) => $filas->get($e->id), $equipos));
        }

        return view('partidos.show', [
            'partido' => $partido,
            'competicion' => $competicion,
            'p' => $p,
            // [mercado => [opción => probabilidad]]
            'm' => $p ? $p->markets->groupBy('market')->map(fn (Collection $g) => $g->pluck('probability', 'selection')->all())->all() : [],
            'frases' => $p ? $resumen->frases($p, $ultimos, $local, $visita) : [],
            'nombres' => ['local' => $local, 'visita' => $visita],
            'forma' => $ultimos,
            'descanso' => array_map(fn ($e) => $forma->descanso($e, $partido->kickoff_at), $equipos),
            'tabla' => $tabla,
            'ligas' => $p?->model === 'cruzado' ? Competition::whereIn('id', [$p->details['local']['liga'], $p->details['visita']['liga']])->get()->keyBy('id') : collect(),
            'faltan' => $p ? array_map(fn ($c) => config("modelo.faltan.{$c}", $c), $p->missing) : [],
            'porJugar' => $this->porJugar($partido),
            'arbitros' => $competicion->type === 'liga' ? $this->arbitros($competicion) : [],
            // Las cuotas se leen al final y solo se muestran
            'cuotas' => $cuotas->de($partido),
            // Para el comparador: nombre y probabilidad de cada opción
            'opciones' => $p ? $p->markets->sortBy('id')->map(fn ($x) => [
                'nombre' => $nombres->nombre($x->market, $x->selection, $local, $visita),
                'p' => $x->probability,
            ])->values() : collect(),
        ]);
    }

    // Árbitro escrito a mano (administrador): se elige de la lista para que coincida con su historial
    public function arbitro(Request $request, Fixture $partido): RedirectResponse
    {
        abort_unless($this->porJugar($partido), 403);
        $competicion = $partido->season->competition;

        $datos = $request->validate(['arbitro' => ['nullable', 'string', Rule::in($this->arbitros($competicion))]]);
        $partido->update(['referee' => $datos['arbitro'] ?? null]);
        CalcularPronostico::dispatch($partido->id);

        return back()->with('aviso', 'Árbitro guardado. El pronóstico se recalcula en unos segundos: recarga la página.');
    }

    private function porJugar(Fixture $partido): bool
    {
        return $partido->status === 'NS' && $partido->kickoff_at->isFuture();
    }

    private function arbitros(Competition $competicion): array
    {
        return Fixture::whereHas('season', fn ($q) => $q->where('competition_id', $competicion->id))
            ->whereNotNull('referee')->distinct()->orderBy('referee')->pluck('referee')->all();
    }

    // El pronóstico más reciente (puede haber uno por versión del modelo)
    private function ultimoPronostico(Collection $pronosticos): ?Prediction
    {
        return $pronosticos->sortByDesc(fn (Prediction $p) => [$p->updated_at, $p->id])->first();
    }
}
