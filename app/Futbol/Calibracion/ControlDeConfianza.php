<?php

namespace App\Futbol\Calibracion;

use App\Futbol\Confianza\EscalaDeConfianza;
use App\Futbol\Confianza\Nivel;
use App\Futbol\Conteos\FactorDeArbitro;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Futbol\Cruzado\CalibradorCruzado;
use App\Futbol\Cruzado\HistorialDeCopas;
use App\Futbol\Cruzado\ParametrosCruzados;
use App\Futbol\Fuerza\Calibrador;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Futbol\Patrones\DetectorDePatrones;
use App\Futbol\Patrones\Eventos;
use App\Futbol\Patrones\HistorialDePatrones;
use App\Futbol\Patrones\PartidoDelEquipo;
use App\Models\Competition;
use App\Models\Fixture;
use Closure;
use Illuminate\Support\Carbon;
use RuntimeException;

// Repite las temporadas de estudio, le pone confianza a cada opción y mira si pasó. No guarda ni cambia nada.
// Nunca lee partidos de las temporadas de examen. El goleador no entra: no hay goleadores de esas temporadas.
// Cada fila que entrega: ['liga', 'partido', 'grupo', 'p', 'paso' (0 o 1), 'A', 'B', 'C'] (niveles como números).
//  A: probabilidad y topes (la que se usa desde la versión 2.3). B: probabilidad, señales y topes.
//  C: las señales solo bajan el nivel si hay 2 o más en contra.
final class ControlDeConfianza
{
    private const DIA = 86400;

    private ?array $fechasDeLiga = null;

    private ?array $eventos = null;

    public function __construct(
        private Calibrador $calibrador,
        private HistorialDeLiga $historial,
        private HistorialDeCopas $copas,
        private CalibradorCruzado $cruzado,
        private HistorialDePatrones $patrones,
    ) {}

    // Devuelve cuántos partidos se revisaron
    public function liga(Competition $liga, Closure $fila): int
    {
        $partidos = $this->historial->partidos($liga, $this->limite());
        $estudio = config('modelo.estudio');
        $clave = fn (int $fecha, int $local, int $visita) => "{$fecha}|{$local}|{$visita}";
        $porPartido = [];

        foreach ($this->calibrador->pronosticar([$liga->name => $partidos], Parametros::desdeConfig(), $estudio)[$liga->name] as [$l, $v, , , $x]) {
            $porPartido[$clave($x->fecha, $x->local, $x->visita)] = ['x' => $x, 'opciones' => $this->opcionesDeGoles($l, $v)];
        }

        $fechas = [];

        foreach (array_keys(config('modelo.conteos')) as $dato) {
            foreach ($partidos as $x) {
                if ($x->valor($dato) !== null) {
                    $fechas[$dato][$x->local][] = $x->fecha;
                    $fechas[$dato][$x->visita][] = $x->fecha;
                }
            }

            foreach ($this->calibrador->pronosticar([$liga->name => $partidos], Parametros::desdeConfig($dato), $estudio, $dato)[$liga->name] as [$l, $v, , , $x]) {
                $corte = intdiv($x->fecha, self::DIA) * self::DIA;
                $recientes = fn (int $equipo) => count(array_filter($fechas[$dato][$equipo] ?? [],
                    fn (int $f) => $f < $corte && $f >= $corte - 365 * self::DIA));

                // Igual que en los pronósticos: con pocos datos recientes del equipo no se calcula
                if (min($recientes($x->local), $recientes($x->visita)) < config('modelo.minimo_partidos')) {
                    continue;
                }

                if ($dato === 'tarjetas' && $x->arbitro !== null && config('modelo.arbitro_en_tarjetas')) {
                    $factor = FactorDeArbitro::calcular($partidos, $x->arbitro, $corte, config('modelo.arbitro_acercar'))['factor'];
                    [$l, $v] = [$l * $factor, $v * $factor];
                }

                $k = $clave($x->fecha, $x->local, $x->visita);
                $porPartido[$k]['opciones'] = [...$porPartido[$k]['opciones'], ...$this->opcionesDeConteo($dato, $l, $v)];
            }
        }

        $fixtures = Fixture::query()
            ->whereHas('season', fn ($q) => $q->where('competition_id', $liga->id)->whereIn('year', $estudio))
            ->where('kickoff_at', '<', $this->limite())
            ->get()->keyBy(fn (Fixture $f) => $clave($f->kickoff_at->getTimestamp(), $f->home_team_id, $f->away_team_id));

        foreach ($porPartido as $k => ['x' => $x, 'opciones' => $opciones]) {
            $faltan = ['lesionados', 'alineaciones', ...($this->pocosPartidos($x->local, $x->visita, $x->fecha) ? ['pocos_partidos'] : [])];
            $this->partido($liga->name, $fixtures[$k], $opciones, $x->golesLocal, $x->golesVisita, $x->estadisticas, false, $faltan, $fila);
        }

        return count($porPartido);
    }

    // Copas con el modelo cruzado (solo goles)
    public function copas(Closure $fila): int
    {
        [$partidos] = $this->copas->partidos($this->limite());
        $desde = Carbon::parse(config('modelo.cruzado.evaluar_desde'), 'UTC')->getTimestamp();
        $lista = $this->cruzado->pronosticar($partidos, $desde, ParametrosCruzados::desdeConfig());

        foreach ($lista as [$l, $v, $gl, $gv, $x]) {
            $fixture = Fixture::where(['home_team_id' => $x->local, 'away_team_id' => $x->visita])
                ->where('kickoff_at', Carbon::createFromTimestamp($x->fecha))->firstOrFail();
            $faltan = ['lesionados', 'alineaciones', ...($this->pocosPartidos($x->local, $x->visita, $x->fecha) ? ['pocos_partidos'] : [])];
            $this->partido('Copas', $fixture, $this->opcionesDeGoles($l, $v), $gl, $gv, [], true, $faltan, $fila);
        }

        return count($lista);
    }

    // Las mismas opciones que guarda un pronóstico: [[mercado, opción, probabilidad], ...]
    public function opcionesDeGoles(float $gl, float $gv): array
    {
        $m = (new MercadosDeGoles(new MatrizDeMarcadores($gl, $gv, (float) config('modelo.parametros.rho'))))->todos();
        $opciones = [];

        foreach (['1x2', 'doble_oportunidad', 'ambos_marcan', 'goles_local', 'goles_visita'] as $mercado) {
            foreach ($m[$mercado] as $opcion => $p) {
                $opciones[] = [$mercado, $opcion, $p];
            }
        }

        foreach ($m['goles_totales'] as $linea => $p) {
            $opciones[] = ['goles', "mas_{$linea}", $p['mas']];
            $opciones[] = ['goles', "menos_{$linea}", $p['menos']];
        }

        return $opciones;
    }

    public function opcionesDeConteo(string $dato, float $local, float $visita): array
    {
        $m = (new MercadosDeConteo($local, $visita, config("modelo.conteos.{$dato}.dispersion")))->todos(config("modelo.lineas.{$dato}"));
        $opciones = [];

        foreach (['total' => $m['total_mas'], 'local' => $m['local_mas'], 'visita' => $m['visita_mas']] as $lado => $lineas) {
            foreach ($lineas as $linea => $p) {
                $opciones[] = ["{$dato}_{$lado}", "mas_{$linea}", $p];
                $opciones[] = ["{$dato}_{$lado}", "menos_{$linea}", 1 - $p];
            }
        }

        foreach ($m['quien_mas'] as $opcion => $p) {
            $opciones[] = ["{$dato}_quien_mas", $opcion, $p];
        }

        if ($dato === 'tarjetas') {
            $opciones[] = ['tarjetas_ambos', 'si', $m['ambos_al_menos_uno']];
            $opciones[] = ['tarjetas_ambos', 'no', 1 - $m['ambos_al_menos_uno']];
        }

        return $opciones;
    }

    public static function grupo(string $mercado): string
    {
        return match (true) {
            in_array($mercado, ['1x2', 'doble_oportunidad'], true) => '1X2 y doble oportunidad',
            $mercado === 'goles' => 'Goles totales',
            in_array($mercado, ['goles_local', 'goles_visita'], true) => 'Goles por equipo',
            $mercado === 'ambos_marcan' => 'Ambos marcan',
            str_starts_with($mercado, 'remates') => 'Remates',
            default => 'Córners y tarjetas',
        };
    }

    private function partido(string $liga, Fixture $fixture, array $opciones, int $gl, int $gv, array $estadisticas, bool $copa, array $faltan, Closure $fila): void
    {
        $escala = EscalaDeConfianza::desdeConfig();
        // La versión B siempre con señales, sea cual sea la escala en uso
        $conSenales = new EscalaDeConfianza(['senales_bajan' => true] + config('confianza'));
        $detector = DetectorDePatrones::desdeConfig($this->patrones->muestra($fixture, $fixture->kickoff_at->getTimestamp()));
        $this->eventos ??= Eventos::catalogo(config('modelo.lineas'));
        // Lo que pasó, visto desde el local
        $resultado = new PartidoDelEquipo(0, true, $gl, $gv, $estadisticas);

        foreach ($opciones as [$mercado, $opcion, $p]) {
            // Por debajo del mínimo es Baja en las tres versiones: no hay nada que comparar
            if ($escala->porProbabilidad(round($p, 5)) === Nivel::Baja) {
                continue;
            }

            $paso = ($this->eventos[Eventos::deMercado($mercado, $opcion, true)]['pasa'])($resultado->propio(), $resultado->rival());

            if ($paso === null) {
                throw new RuntimeException("Falta el dato para revisar {$mercado} {$opcion}.");
            }

            $topes = $escala->topes($mercado, $opcion, $copa, $faltan);
            $a = array_reduce($topes, fn (Nivel $n, Nivel $tope) => $n->menor($tope), $escala->porProbabilidad(round($p, 5)));
            $b = $conSenales->evaluar($p, $detector->senales($mercado, $opcion), $topes);
            $enContra = count(array_filter($b['senales'] ?? [], fn (array $s) => $s[2] === 'contra'));

            $fila([
                'liga' => $liga, 'partido' => $fixture->id, 'grupo' => self::grupo($mercado), 'p' => round($p, 5), 'paso' => (int) $paso,
                'A' => $a->orden(), 'B' => $b['nivel']->orden(), 'C' => ($enContra >= 2 ? $b['nivel'] : $a)->orden(),
            ]);
        }
    }

    // La misma regla que en los pronósticos: pocos partidos de liga en el último año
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
                ->where('fixtures.kickoff_at', '<', $this->limite())
                ->get(['fixtures.kickoff_at', 'home_team_id', 'away_team_id']);

            foreach ($filas as $f) {
                $this->fechasDeLiga[$f->home_team_id][] = $f->kickoff_at->getTimestamp();
                $this->fechasDeLiga[$f->away_team_id][] = $f->kickoff_at->getTimestamp();
            }
        }

        foreach ([$local, $visita] as $equipo) {
            $cuantos = count(array_filter($this->fechasDeLiga[$equipo] ?? [],
                fn (int $f) => $f <= $corte && $f >= $corte - 365 * self::DIA && $f !== $corte));

            if ($cuantos < config('modelo.pocos_partidos')) {
                return true;
            }
        }

        return false;
    }

    private function limite(): Carbon
    {
        return Carbon::parse(config('modelo.examenes_desde'), 'UTC');
    }
}
