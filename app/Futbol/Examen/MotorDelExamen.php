<?php

namespace App\Futbol\Examen;

use App\Futbol\Calibracion\ControlDeConfianza;
use App\Futbol\Confianza\EscalaDeConfianza;
use App\Futbol\Conteos\FactorDeArbitro;
use App\Futbol\Cruzado\CalibradorCruzado;
use App\Futbol\Cruzado\FactoresCruzados;
use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Cruzado\HistorialDeCopas;
use App\Futbol\Cruzado\ParametrosCruzados;
use App\Futbol\Cruzado\PartidoDeCopa;
use App\Futbol\Fuerza\AjusteDeFuerzas;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Fuerza\PartidoJugado;
use App\Futbol\Patrones\DetectorDePatrones;
use App\Futbol\Patrones\Eventos;
use App\Futbol\Patrones\HistorialDePatrones;
use App\Futbol\Patrones\LoNormal;
use App\Futbol\Patrones\PartidoDelEquipo;
use App\Models\Competition;
use App\Models\Fixture;
use Closure;
use Illuminate\Support\Carbon;

// Fase 4: repite el día a día del modelo congelado en temporadas pasadas y anota si cada opción pasó.
// Hace lo mismo que el Pronosticador, pero recorriendo una liga entera de una vez (cargada una sola vez y con cada
// ajuste arrancando del día anterior): el Pronosticador tardaría horas. ExamenComprobadoTest y examen:comprobar
// revisan que los dos den las mismas probabilidades y niveles.
// Cada partido se pronostica al inicio de su día (UTC), solo con partidos anteriores, como el pronóstico de las 6:30.
// No guarda nada ni lee cuotas: entrega filas a $fila.
final class MotorDelExamen
{
    private const DIA = 86400;

    // [equipo => [fechas de partidos de liga terminados]], para la regla de "pocos partidos"
    private ?array $fechasDeLiga = null;

    private array $normales = [];

    private ?array $eventos = null;

    public function __construct(
        private AjusteDeFuerzas $ajuste,
        private HistorialDeLiga $historial,
        private HistorialDeCopas $copas,
        private CalibradorCruzado $cruzado,
        private FactoresDelEstudio $estudio,
        private HistorialDePatrones $patrones,
        private ControlDeConfianza $opciones,
    ) {}

    // Partidos de liga de las temporadas $anios. Devuelve cuántos se pronosticaron.
    // Cada fila: [fixture_id, competition_id, modelo, variante, mercado, opcion, probabilidad, nivel, nivel_senales,
    // lo_normal, paso]
    public function liga(Competition $liga, array $anios, Closure $fila): int
    {
        ModeloCongelado::revisar();
        $this->normales = [];

        // Todos los partidos terminados de la liga: cada ajuste usa solo los anteriores a su corte
        $todos = $this->historial->partidos($liga, now()->addYear());
        $fixtures = Fixture::with('season.competition')
            ->whereHas('season', fn ($q) => $q->where('competition_id', $liga->id)->whereIn('year', $anios))
            ->get()->keyBy(fn (Fixture $f) => self::clave($f->kickoff_at->getTimestamp(), $f->home_team_id, $f->away_team_id));

        $dias = [];

        foreach ($todos as $x) {
            if (in_array($x->temporada, $anios, true) && isset($fixtures[self::clave($x->fecha, $x->local, $x->visita)])) {
                $dias[intdiv($x->fecha, self::DIA)][] = $x;
            }
        }

        $previas = [];
        $ascendidos = [];
        $hechos = 0;

        foreach ($dias as $dia => $delDia) {
            $corte = $dia * self::DIA;
            $antes = array_values(array_filter($todos, fn (PartidoJugado $x) => $x->fecha < $corte));
            $recientes = array_filter($antes, fn (PartidoJugado $x) => $x->fecha >= $corte - 365 * self::DIA);
            $delDiaFuerzas = [];

            // Fuerzas de un dato, como el Pronosticador (mismos ascendidos y parámetros), una vez por día
            $fuerzas = function (string $dato, int $anio) use (&$delDiaFuerzas, &$previas, &$ascendidos, $antes, $corte, $liga) {
                $ascendidos[$anio] ??= HistorialDeLiga::ascendidos($this->historial->equipos($liga, $anio), $this->historial->equipos($liga, $anio - 1));

                return $delDiaFuerzas["{$dato}|{$anio}"] ??= $previas["{$dato}|{$anio}"] =
                    $this->ajuste->ajustar($antes, $corte, Parametros::desdeConfig($dato), $ascendidos[$anio], $previas["{$dato}|{$anio}"] ?? null, $dato);
            };

            foreach ($delDia as $x) {
                $fixture = $fixtures[self::clave($x->fecha, $x->local, $x->visita)];
                $anio = $fixture->season->year;
                [$gl, $gv] = $fuerzas('goles', $anio)->golesEsperados($x->local, $x->visita);
                $mercados = $this->opciones->opcionesDeGoles($gl, $gv);
                $sinArbitro = [];
                $faltan = [];

                foreach (array_keys(config('modelo.conteos')) as $dato) {
                    $cuantos = fn (int $equipo) => count(array_filter($recientes,
                        fn (PartidoJugado $y) => in_array($equipo, [$y->local, $y->visita], true) && $y->valor($dato) !== null));

                    if (min($cuantos($x->local), $cuantos($x->visita)) < config('modelo.minimo_partidos')) {
                        $faltan[] = $dato;

                        continue;
                    }

                    [$ml, $mv] = $fuerzas($dato, $anio)->golesEsperados($x->local, $x->visita);

                    if ($dato === 'tarjetas') {
                        $arbitro = $fixture->referee
                            ? FactorDeArbitro::calcular($antes, $fixture->referee, $corte, config('modelo.arbitro_acercar'))
                            : ['factor' => 1.0, 'partidos' => 0];

                        // Igual que el Pronosticador: desde la 2.6.1 el árbitro no entra (modelo.arbitro_en_tarjetas)
                        if (config('modelo.arbitro_en_tarjetas')) {
                            if ($arbitro['partidos'] === 0) {
                                $faltan[] = 'arbitro';
                            }

                            // Variante para el paso 8: las mismas tarjetas sin el árbitro
                            if ($arbitro['factor'] !== 1.0) {
                                $sinArbitro = $this->opciones->opcionesDeConteo($dato, $ml, $mv);
                            }

                            [$ml, $mv] = [$ml * $arbitro['factor'], $mv * $arbitro['factor']];
                        }
                    }

                    $mercados = [...$mercados, ...$this->opciones->opcionesDeConteo($dato, $ml, $mv)];
                }

                // Lo mismo que agrega el Pronosticador: sin goleadores, lesionados ni alineaciones de temporadas pasadas
                $faltan = [...$faltan, 'goleadores', ...($this->pocosPartidos($x->local, $x->visita, $corte) ? ['pocos_partidos'] : []),
                    'lesionados', 'alineaciones'];

                $resultado = new PartidoDelEquipo(0, true, $x->golesLocal, $x->golesVisita, $x->estadisticas);
                $this->anotar($fixture, 'liga', 'oficial', $mercados, $faltan, false, $resultado, $corte, $fila);

                if ($sinArbitro !== []) {
                    $this->anotar($fixture, 'liga', 'sin_arbitro', $sinArbitro, $faltan, false, $resultado, $corte, $fila);
                }

                $hechos++;
            }
        }

        return $hechos;
    }

    // Copas con el modelo cruzado (solo goles).
    // Estudio (2023/24): como en la calibración, cada semana los factores se ajustan con las copas anteriores.
    // Examen (desde examenes_desde): con los factores congelados del estudio, igual que el día a día.
    public function copas(string $periodo, Closure $fila): int
    {
        ModeloCongelado::revisar();
        $this->normales = [];

        $limite = Carbon::parse(config('modelo.examenes_desde'), 'UTC');
        $congelados = $this->estudio->factores();

        if ($periodo === 'estudio') {
            [$partidos] = $this->copas->partidos($limite);
            $desde = Carbon::parse(config('modelo.cruzado.evaluar_desde'), 'UTC')->getTimestamp();
            $lista = array_map(fn (array $p) => [$p[0], $p[1], $p[4]],
                $this->cruzado->pronosticar($partidos, $desde, ParametrosCruzados::desdeConfig()));
        } elseif ($periodo === 'examen_1') {
            [$partidos] = $this->copas->partidos(now()->addYear(), $limite);
            $lista = array_map(fn (PartidoDeCopa $x) => [...$congelados->golesEsperados($x), $x], $partidos);
        } else {
            // No hay copas de 2025/26 (el plan gratis no las permite)
            return 0;
        }

        foreach ($lista as [$gl, $gv, $x]) {
            /** @var PartidoDeCopa $x */
            $fixture = Fixture::with('season.competition')
                ->where(['home_team_id' => $x->local, 'away_team_id' => $x->visita])
                ->where('kickoff_at', Carbon::createFromTimestamp($x->fecha))->firstOrFail();
            $corte = intdiv($x->fecha, self::DIA) * self::DIA;
            $faltan = [...$this->faltanEnCopa($congelados, $x), 'goleadores',
                ...($this->pocosPartidos($x->local, $x->visita, $corte) ? ['pocos_partidos'] : []), 'lesionados', 'alineaciones'];
            $resultado = new PartidoDelEquipo(0, true, $x->golesLocal, $x->golesVisita, []);

            $this->anotar($fixture, 'cruzado', 'oficial', $this->opciones->opcionesDeGoles($gl, $gv), $faltan, true, $resultado, $corte, $fila);
        }

        return count($lista);
    }

    // Igual que el Pronosticador en copas
    private function faltanEnCopa(FactoresCruzados $f, PartidoDeCopa $x): array
    {
        $faltan = ['corners', 'tarjetas', 'remates', 'remates_a_puerta'];

        if ($x->ligaLocal !== $x->ligaVisita && min($f->partidosLiga[$x->ligaLocal] ?? 0, $f->partidosLiga[$x->ligaVisita] ?? 0) < 20) {
            $faltan[] = 'liga_poco_fiable';
        }

        if (! isset($f->mediaCompeticion[$x->competicion])) {
            $faltan[] = 'copa_sin_calibrar';
        }

        return $faltan;
    }

    // Nivel (como el Pronosticador), nivel con señales, lo normal y si pasó. Se guardan las tres opciones del 1X2 y,
    // de los demás mercados, las de 50 % o más (el otro lado de un sí o no es su complemento).
    private function anotar(Fixture $fixture, string $modelo, string $variante, array $opciones, array $faltan, bool $copa, PartidoDelEquipo $resultado, int $corte, Closure $fila): void
    {
        $escala = EscalaDeConfianza::desdeConfig();
        $conSenales = new EscalaDeConfianza(['senales_bajan' => true] + config('confianza'));
        $competicion = $fixture->season->competition;
        $menor = in_array(['pais' => $competicion->country, 'nombre' => $competicion->name], config('ligas.confianza_maxima_media'), true);
        $detector = DetectorDePatrones::desdeConfig($this->patrones->muestra($fixture, $corte));
        // LoNormal guarda en memoria todo lo que lee (sirve en el día a día, con pocos partidos): aquí se usa uno nuevo
        // cada vez y se guarda solo su resultado, una vez por liga y día
        $normal = $this->normales["{$competicion->id}|{$fixture->season->year}|{$corte}"] ??= app(LoNormal::class)->de($fixture, $corte)['local'];
        $this->eventos ??= Eventos::catalogo(config('modelo.lineas'));

        foreach ($opciones as [$mercado, $opcion, $p]) {
            if ($mercado !== '1x2' && round($p, 5) < 0.5) {
                continue;
            }

            $senales = $detector->senales($mercado, $opcion);
            $topes = $escala->topes($mercado, $opcion, $copa, $faltan, $menor);
            $evento = Eventos::deMercado($mercado, $opcion, true);
            $paso = $evento === null ? null : ($this->eventos[$evento]['pasa'])($resultado->propio(), $resultado->rival());

            $fila([
                'fixture_id' => $fixture->id,
                'competition_id' => $competicion->id,
                'modelo' => $modelo,
                'variante' => $variante,
                'mercado' => $mercado,
                'opcion' => $opcion,
                'probabilidad' => round($p, 5),
                'nivel' => $escala->evaluar($p, $senales, $topes)['nivel']->value,
                'nivel_senales' => $conSenales->evaluar($p, $senales, $topes)['nivel']->value,
                'lo_normal' => $evento === null ? null : ($normal[$evento] ?? null),
                'paso' => $paso,
            ]);
        }
    }

    // La regla del Pronosticador: algún equipo con pocos partidos de liga en el último año
    private function pocosPartidos(int $local, int $visita, int $corte): bool
    {
        if ($this->fechasDeLiga === null) {
            $this->fechasDeLiga = [];
            $filas = Fixture::query()
                ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
                ->join('competitions', 'competitions.id', '=', 'seasons.competition_id')
                ->where('competitions.type', 'liga')
                ->whereIn('fixtures.status', Fixture::TERMINADO)
                ->whereNotNull('fixtures.home_goals')
                ->toBase()
                ->get(['fixtures.kickoff_at', 'home_team_id', 'away_team_id']);

            foreach ($filas as $f) {
                $fecha = strtotime($f->kickoff_at.' UTC');
                $this->fechasDeLiga[$f->home_team_id][] = $fecha;
                $this->fechasDeLiga[$f->away_team_id][] = $fecha;
            }
        }

        foreach ([$local, $visita] as $equipo) {
            $cuantos = count(array_filter($this->fechasDeLiga[$equipo] ?? [],
                fn (int $f) => $f >= $corte - 365 * self::DIA && $f <= $corte));

            if ($cuantos < config('modelo.pocos_partidos')) {
                return true;
            }
        }

        return false;
    }

    private static function clave(int $fecha, int $local, int $visita): string
    {
        return "{$fecha}|{$local}|{$visita}";
    }
}
