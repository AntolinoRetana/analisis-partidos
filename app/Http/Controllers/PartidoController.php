<?php

namespace App\Http\Controllers;

use App\Futbol\Bajas\ParteDelJugador;
use App\Futbol\Confianza\Nivel;
use App\Futbol\Tabla\TablaDeLiga;
use App\Jobs\CalcularPronostico;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Services\Historial\PronosticoVigente;
use App\Services\Presentacion\ArbitroDeLaTemporada;
use App\Services\Presentacion\CabeceraDelPartido;
use App\Services\Presentacion\Calendario;
use App\Services\Presentacion\CasaYFuera;
use App\Services\Presentacion\ConfianzaDelPartido;
use App\Services\Presentacion\CuotasDeReferencia;
use App\Services\Presentacion\DiasDeLaLista;
use App\Services\Presentacion\DueloDirecto;
use App\Services\Presentacion\EnEstaCopa;
use App\Services\Presentacion\EnSuLiga;
use App\Services\Presentacion\EsperadosPasados;
use App\Services\Presentacion\FormaDelEquipo;
use App\Services\Presentacion\FuerzaDelRival;
use App\Services\Presentacion\JugadoresDeLaBaja;
use App\Services\Presentacion\LoDestacado;
use App\Services\Presentacion\MejoresOpciones;
use App\Services\Presentacion\ReferenciaDeLigas;
use App\Services\Presentacion\ResumenDelPartido;
use App\Services\Presentacion\SinPronostico;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PartidoController extends Controller
{
    // 2 = hoy y mañana
    private const DIAS = [2, 7, 14];

    // Próximos partidos, desde el inicio de hoy (hora de El Salvador), con la mejor opción de cada tipo de mercado.
    // Vista "partidos": una tarjeta por partido. Vista "opciones": todas juntas, para armar folds.
    // Orden: nivel de confianza y después "sobre lo normal" en la liga.
    public function index(Request $request, SinPronostico $sinPronostico): View
    {
        $dias = in_array((int) $request->query('dias'), self::DIAS, true) ? (int) $request->query('dias') : self::DIAS[1];
        $competicion = (int) $request->query('competicion') ?: null;
        $vista = $request->query('vista') === 'opciones' ? 'opciones' : 'partidos';
        $tipo = array_key_exists((string) $request->query('tipo'), TiposDeMercado::TIPOS) ? (string) $request->query('tipo') : null;
        $nivel = Nivel::tryFrom((string) $request->query('nivel')) ?? Nivel::from(config('presentacion.nivel_por_defecto'));
        $ocultar = $request->query('casi') !== '0';
        // Hora del partido (en hora de El Salvador) y "Solo los que faltan" (sin los que ya empezaron)
        $hora = array_key_exists((string) $request->query('hora'), config('presentacion.horas')) ? (string) $request->query('hora') : null;
        $faltan = $request->query('faltan') === '1';
        $desde = now()->local()->startOfDay()->utc();

        $partidos = Fixture::with(['homeTeam', 'awayTeam', 'season.competition', 'predictions.markets', 'absences', 'absenceDoubts', 'referenciaLigas'])
            ->deCompeticionesSeguidas()
            ->whereBetween('kickoff_at', [$desde, $desde->copy()->addDays($dias)])
            ->whereNotIn('status', ['PST', 'CANC'])
            ->orderBy('kickoff_at')->orderBy('id')
            ->get();

        // Menú "Liga" en el mismo orden que las tarjetas a la misma hora
        $competiciones = $partidos->pluck('season.competition')->unique('id')
            ->sortBy(fn (Competition $c) => DiasDeLaLista::ordenDeLiga($c->name))->values();
        $partidos = $partidos->when($competicion, fn ($c) => $c->filter(fn (Fixture $f) => $f->season->competition_id === $competicion))
            ->when($hora, fn ($c) => $c->filter(fn (Fixture $f) => self::enLaHora($f, $hora)))
            ->when($faltan, fn ($c) => $c->filter(fn (Fixture $f) => $f->kickoff_at->isFuture()));
        $pronosticos = $partidos->mapWithKeys(fn (Fixture $f) => [$f->id => PronosticoVigente::de($f)]);
        // Con "Todos", sin los tipos ocultos por defecto (remates): se ven con su propio filtro
        $ocultos = array_flip($tipo ? [] : config('presentacion.ocultos_por_defecto'));
        // Primero lo que se apuesta tal cual en Bet365 y después "Otros datos" (lo de un solo equipo). La tarjeta no
        // muestra algunos mercados (config/presentacion.php, 'fuera_de_la_tarjeta'); siguen en el reporte.
        $fuera = config('presentacion.fuera_de_la_tarjeta');
        $mejores = $pronosticos->map(fn (?Prediction $p) => [
            'bet365' => $p ? array_diff_key(MejoresOpciones::de($p, $nivel, $tipo, $ocultar, true, $fuera), $ocultos) : [],
            'otros' => $p ? array_diff_key(MejoresOpciones::de($p, $nivel, $tipo, $ocultar, false, $fuera), $ocultos) : [],
        ]);

        // Vista de opciones: solo partidos por jugar; las de Bet365 y "Otros datos" por separado, cada una en su orden
        $porJugar = $partidos->filter(fn (Fixture $f) => $this->porJugar($f));
        $opciones = collect(['bet365', 'otros'])->mapWithKeys(fn (string $grupo) => [$grupo => $porJugar
            ->flatMap(fn (Fixture $f) => array_map(fn ($m) => ['partido' => $f, 'm' => $m], array_values($mejores[$f->id][$grupo])))
            ->sort(fn ($a, $b) => MejoresOpciones::puntaje($b['m']) <=> MejoresOpciones::puntaje($a['m']))
            ->values()]);

        // Tarjeta de cada partido: las 2 mejores de Bet365 y, plegadas, las de "Otros datos", de la mejor a la peor
        $mejorPrimero = function (array $opciones) {
            usort($opciones, fn ($a, $b) => MejoresOpciones::puntaje($b) <=> MejoresOpciones::puntaje($a));

            return $opciones;
        };
        $tarjetas = $mejores->map(fn (array $m) => [
            'bet365' => array_slice($mejorPrimero(array_values($m['bet365'])), 0, 2),
            'otros' => $mejorPrimero(array_values($m['otros'])),
        ]);

        // Un bloque por día (hora de El Salvador); dentro, por hora de inicio, liga y local
        $porDia = DiasDeLaLista::agrupar($partidos);

        return view('partidos.index', [
            'dias' => $dias,
            'opcionesDias' => self::DIAS,
            'competicion' => $competicion,
            'competiciones' => $competiciones,
            'vista' => $vista,
            'tipo' => $tipo,
            'nivel' => $nivel,
            'ocultar' => $ocultar,
            'filtros' => ['dias' => $dias, 'competicion' => $competicion, 'vista' => $vista, 'tipo' => $tipo,
                'nivel' => $nivel->value, 'casi' => $ocultar ? null : '0', 'hora' => $hora, 'faltan' => $faltan ? '1' : null],
            'hora' => $hora,
            'faltan' => $faltan,
            'porDia' => $porDia,
            // Encabezado, chip, conteos y si viene abierto cada día. Alta: partidos con alguna opción Alta de las que
            // se apuestan en Bet365 (lo de "Otros datos" casi siempre tiene una y no diría nada)
            'diasDeLaLista' => DiasDeLaLista::de($porDia, $partidos
                ->filter(fn (Fixture $f) => collect($mejores[$f->id]['bet365'])->contains(fn ($m) => $m->confidence === Nivel::Alta->value))
                ->pluck('id')->all()),
            'pronosticos' => $pronosticos,
            // Favorito, barra 1 / X / 2 y goles esperados de cada tarjeta
            // Partidos por jugar sin pronóstico: si el modelo no lo va a poder calcular, se dice por qué
            'sinPronostico' => $partidos->mapWithKeys(fn (Fixture $f) => [$f->id => ! $pronosticos[$f->id] && $f->kickoff_at->isFuture()
                ? $sinPronostico->motivo($f)
                : null]),
            'cabeceras' => $partidos->mapWithKeys(fn (Fixture $f) => [$f->id => $pronosticos[$f->id]
                ? CabeceraDelPartido::de($pronosticos[$f->id], $f->homeTeam->name, $f->awayTeam->name)
                : null]),
            'tarjetas' => $tarjetas,
            // "Posibles rotaciones" por calendario (una sola consulta para todos los partidos)
            'rotaciones' => array_map(fn (array $c) => $c['rotaciones'], Calendario::de($partidos)),
            'opciones' => $opciones,
            // Mercado "Ambos equipos anotarán" con un nivel mayor a Media: llega como máximo a Media (precaución), así
            // que la lista queda vacía. Se avisa con un enlace que cambia solo el nivel.
            'avisoAmbos' => $tipo === 'ambos' && $nivel->orden() > Nivel::Media->orden() && $partidos->isNotEmpty()
                && ($vista === 'opciones'
                    ? $opciones['bet365']->isEmpty() && $opciones['otros']->isEmpty()
                    : $mejores->every(fn (array $m) => $m['bet365'] === [] && $m['otros'] === [])),
        ]);
    }

    public function show(Fixture $partido, FormaDelEquipo $forma, ResumenDelPartido $resumen, TablaDeLiga $tablas, CuotasDeReferencia $cuotas, ParteDelJugador $partes, FuerzaDelRival $rivales): View
    {
        $partido->load(['homeTeam', 'awayTeam', 'season.competition', 'predictions.markets']);
        $competicion = $partido->season->competition;
        $p = PronosticoVigente::de($partido);
        $equipos = ['local' => $partido->homeTeam, 'visita' => $partido->awayTeam];
        $ultimos = $rivales->agregar(array_map(fn ($e) => $forma->ultimos($e, $partido->kickoff_at), $equipos));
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
            // "Cómo llegan": lo que se espera hoy (total del partido, del pronóstico vigente)
            'hoySeEspera' => $p ? EsperadosPasados::totales($p->details['conteos'] ?? []) : null,
            // Duelo directo (desde 2021/22): a la vista en los derbis, plegado en los demás
            'derbi' => DueloDirecto::esDerbi($local, $visita),
            'duelo' => DueloDirecto::de($partido),
            // Árbitro designado: sus tarjetas por partido esta temporada (solo información)
            'arbitroTemporada' => ArbitroDeLaTemporada::de($partido),
            // Lo destacado: frases con reglas fijas, de partidos ya jugados
            'destacado' => LoDestacado::de($partido),
            // Esta temporada: el local en casa y la visita fuera (solo liga, antes del partido)
            'casaYFuera' => CasaYFuera::de($partido),
            'descanso' => array_map(fn ($e) => $forma->descanso($e, $partido->kickoff_at), $equipos),
            // Partido anterior y siguiente de cada equipo y "posibles rotaciones" (solo ligas y Champions)
            'calendario' => Calendario::de(collect([$partido]), sinLimite: true)[$partido->id],
            'tabla' => $tabla,
            'ligas' => $p?->model === 'cruzado' ? Competition::whereIn('id', [$p->details['local']['liga'], $p->details['visita']['liga']])->get()->keyBy('id') : collect(),
            'faltan' => $p ? $this->faltan($p->missing, $partido->absences()->count()) : [],
            // Nivel de cada opción, patrones y rachas (los dos últimos, solo información)
            'confianza' => $p ? new ConfianzaDelPartido($p, $local, $visita) : null,
            'porJugar' => $this->porJugar($partido),
            'sinPronostico' => ! $p && $this->porJugar($partido) ? app(SinPronostico::class)->motivo($partido) : null,
            'bajas' => $partido->absences()->orderBy('id')->get(),
            // Para el formulario del administrador: jugadores de la tabla de goleadores con su parte
            'jugadores' => $jugadores = request()->user()->esAdmin() && $this->porJugar($partido)
                ? ['local' => $partes->delEquipo($partido, $partido->home_team_id), 'visita' => $partes->delEquipo($partido, $partido->away_team_id)]
                : [],
            // Plantilla de cada equipo para el buscador (vacía: queda el campo de texto)
            'plantillas' => $jugadores ? [
                'local' => JugadoresDeLaBaja::plantilla($partido->home_team_id, $jugadores['local']),
                'visita' => JugadoresDeLaBaja::plantilla($partido->away_team_id, $jugadores['visita']),
            ] : [],
            'dudas' => $partido->absenceDoubts()->orderBy('id')->get(),
            ...$this->deCopa($partido, $competicion->type === 'copa'),
            // "Kane ❌ · Davies ⚠️"
            'chipsDeBajas' => JugadoresDeLaBaja::chips($partido->load('absences', 'absenceDoubts')),
            'arbitros' => $competicion->type === 'liga' ? $this->arbitros($competicion) : [],
            // Las cuotas se leen al final y solo se muestran
            'cuotas' => $cuotas->de($partido),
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

    // ¿Empieza dentro del rango de horas elegido? (hora de El Salvador; 'desde' incluido, 'hasta' no)
    private static function enLaHora(Fixture $f, string $hora): bool
    {
        [, , $desde, $hasta] = config("presentacion.horas.{$hora}");
        $inicio = $f->kickoff_at->local()->format('H:i');

        return ($desde === null || $inicio >= $desde) && ($hasta === null || $inicio < $hasta);
    }

    // "Datos que faltan" con su nombre en pantalla; si hay bajas marcadas a mano, cuántas (solo el texto)
    private function faltan(array $codigos, int $bajas): array
    {
        return array_map(function (string $c) use ($bajas) {
            $texto = config("modelo.faltan.{$c}", $c);

            return $c === 'lesionados' && $bajas > 0 ? "{$texto} (marcadas a mano: {$bajas})" : $texto;
        }, $codigos);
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

    // Partidos de copa: "En su liga", "En esta Champions" y "Si jugaran como en sus ligas" (solo presentación).
    // La referencia: por jugar, la de ahora; ya empezado, la guardada antes del inicio (con lo que pasó).
    private function deCopa(Fixture $partido, bool $esCopa): array
    {
        if (! $esCopa) {
            return ['enSuLiga' => null, 'enEstaCopa' => null, 'referencia' => null];
        }

        $enSuLiga = app(EnSuLiga::class)->de($partido);
        $guardada = $partido->referenciaLigas;

        return [
            'enSuLiga' => $enSuLiga,
            'enEstaCopa' => app(EnEstaCopa::class)->de($partido),
            'referencia' => $this->porJugar($partido)
                ? ['esperado' => ReferenciaDeLigas::calcular($enSuLiga), 'real' => null]
                : ($guardada ? [
                    'esperado' => collect(ReferenciaDeLigas::DATOS)->mapWithKeys(fn ($d) => [$d => $guardada->{"{$d}_local"} === null ? null
                        : ['local' => $guardada->{"{$d}_local"}, 'visita' => $guardada->{"{$d}_visita"}]])->all(),
                    'real' => collect(ReferenciaDeLigas::DATOS)->mapWithKeys(fn ($d) => [$d => $guardada->{"real_{$d}"}])->all(),
                ] : null),
        ];
    }
}
