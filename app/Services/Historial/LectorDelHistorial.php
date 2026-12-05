<?php

namespace App\Services\Historial;

use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Lee de la base las opciones corregidas para las tablas del historial. No lee las cuotas. Candado propio: solo cuentan
// los pronósticos guardados antes del inicio; los de después quedan "fuera de tiempo" y se muestran aparte.
final class LectorDelHistorial
{
    // Filas para TablasDelHistorial. $version null: el total, con un solo pronóstico por partido (PronosticoVigente).
    public function filas(?string $version = null, ?int $competicion = null, ?string $tipo = null): array
    {
        $vigentes = $version === null ? $this->vigentes() : null;

        return $this->corregidas($this->base($competicion)->when($version, fn ($q) => $q->where('p.model_version', $version)))
            ->filter(fn ($f) => $tipo === null || TiposDeMercado::de($f['mercado']) === $tipo)
            ->filter(fn ($f) => $vigentes === null || isset($vigentes[$f['prediccion']]))
            ->values()->all();
    }

    // Las opciones corregidas de estos pronósticos (por ejemplo, los en vivo de PronosticosEnVivo), mismo formato
    public function filasDe(array $pronosticos): array
    {
        $filas = [];

        foreach (array_chunk($pronosticos, 500) as $grupo) {
            array_push($filas, ...$this->corregidas($this->base(null)->whereIn('p.id', $grupo))->all());
        }

        return $filas;
    }

    private function corregidas(Builder $consulta): Collection
    {
        return $consulta->whereIn('pm.outcome', ['acierto', 'fallo'])
            ->whereColumn('p.updated_at', '<', 'f.kickoff_at')
            ->get(['pm.market', 'pm.selection', 'pm.probability', 'pm.usual', 'pm.confidence', 'pm.outcome', 'pm.probability_base',
                'p.id as prediccion', 'p.model_version', 'p.absences', 'p.created_at', 'p.fixture_id', 'c.name as liga',
                'f.kickoff_at', 'h.name as local', 'a.name as visita'])
            ->map(fn ($r) => [
                'partido' => $r->fixture_id, 'prediccion' => $r->prediccion, 'version' => $r->model_version,
                'creado' => $r->created_at, 'liga' => $r->liga, 'mercado' => $r->market, 'opcion' => $r->selection,
                'p' => (float) $r->probability, 'paso' => $r->outcome === 'acierto' ? 1 : 0,
                'usual' => $r->usual === null ? null : (float) $r->usual, 'nivel' => $r->confidence,
                'sin_bajas' => $r->probability_base === null ? null : (float) $r->probability_base, 'bajas' => $r->absences,
                'inicio' => $r->kickoff_at, 'local' => $r->local, 'visita' => $r->visita,
            ]);
    }

    // Opciones de los partidos ya empezados por estado: ['acierto' => , 'fallo' => , 'pendiente' => , ...]. Las de un
    // pronóstico guardado desde el inicio cuentan como fuera de tiempo aunque aún no se hayan marcado.
    public function estados(?int $competicion = null): array
    {
        return $this->base($competicion)
            ->where('f.kickoff_at', '<=', now())
            ->selectRaw("case when p.updated_at >= f.kickoff_at then 'fuera_de_tiempo' else coalesce(pm.outcome, 'pendiente') end as estado, count(*) as n")
            ->groupBy('estado')
            ->pluck('n', 'estado')->map(fn ($n) => (int) $n)->all();
    }

    // Pronósticos de partidos ya empezados guardados desde el inicio: no cuentan en ningún número. Del más nuevo al más
    // viejo: [['partido', 'local', 'visita', 'liga', 'version', 'guardado', 'inicio', 'opciones'], ...]
    public function fueraDeTiempo(?int $competicion = null): array
    {
        return $this->base($competicion)
            ->where('f.kickoff_at', '<=', now())
            ->whereColumn('p.updated_at', '>=', 'f.kickoff_at')
            ->groupBy('p.id', 'p.fixture_id', 'h.name', 'a.name', 'c.name', 'p.model_version', 'p.updated_at', 'f.kickoff_at')
            ->orderByDesc('f.kickoff_at')->orderByDesc('p.id')
            ->selectRaw('p.fixture_id as partido, h.name as local, a.name as visita, c.name as liga, p.model_version as version, '
                .'p.updated_at as guardado, f.kickoff_at as inicio, count(*) as opciones')
            ->get()->map(fn ($r) => (array) $r)->all();
    }

    // Cambios del inicio de partidos con pronóstico (cambios_de_hora), del más nuevo al más viejo
    public function cambiosDeHora(?int $competicion = null, int $cuantos = 20): array
    {
        return DB::table('cambios_de_hora as x')
            ->join('fixtures as f', 'f.id', '=', 'x.fixture_id')
            ->join('seasons as s', 's.id', '=', 'f.season_id')
            ->join('teams as h', 'h.id', '=', 'f.home_team_id')
            ->join('teams as a', 'a.id', '=', 'f.away_team_id')
            ->when($competicion, fn ($q) => $q->where('s.competition_id', $competicion))
            ->orderByDesc('x.id')->limit($cuantos)
            ->get(['x.fixture_id as partido', 'h.name as local', 'a.name as visita', 'x.antes', 'x.despues', 'x.created_at as anotado'])
            ->map(fn ($r) => (array) $r)->all();
    }

    // Versiones y ligas con opciones corregidas (para los filtros)
    public function versiones(): array
    {
        return DB::table('predictions')->distinct()->orderByDesc('model_version')->pluck('model_version')->all();
    }

    public function ligas(): array
    {
        return $this->base(null)->whereNotNull('pm.outcome')->distinct()->orderBy('c.name')->pluck('c.name', 'c.id')->all();
    }

    private function base(?int $competicion): Builder
    {
        return DB::table('prediction_markets as pm')
            ->join('predictions as p', 'p.id', '=', 'pm.prediction_id')
            ->join('fixtures as f', 'f.id', '=', 'p.fixture_id')
            ->join('seasons as s', 's.id', '=', 'f.season_id')
            ->join('competitions as c', 'c.id', '=', 's.competition_id')
            ->join('teams as h', 'h.id', '=', 'f.home_team_id')
            ->join('teams as a', 'a.id', '=', 'f.away_team_id')
            ->when($competicion, fn ($q) => $q->where('c.id', $competicion));
    }

    // Para no contar un partido dos veces: de cada partido empezado, el pronóstico que elige PronosticoVigente (el
    // último guardado antes del inicio, de la versión más alta). [id del pronóstico => posición]
    private function vigentes(): array
    {
        return DB::table('predictions as p')
            ->join('fixtures as f', 'f.id', '=', 'p.fixture_id')
            ->where('f.kickoff_at', '<=', now())
            ->whereColumn('p.updated_at', '<', 'f.kickoff_at')
            ->get(['p.id', 'p.fixture_id', 'p.model_version', 'p.updated_at'])
            ->groupBy('fixture_id')
            ->map(fn (Collection $deUnPartido) => PronosticoVigente::elegir($deUnPartido)->id)
            ->flip()->all();
    }
}
