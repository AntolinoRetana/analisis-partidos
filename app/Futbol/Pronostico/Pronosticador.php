<?php

namespace App\Futbol\Pronostico;

use App\Futbol\Bajas\AjustePorBajas;
use App\Futbol\Bajas\ParteDelJugador;
use App\Futbol\Confianza\EscalaDeConfianza;
use App\Futbol\Conteos\FactorDeArbitro;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Cruzado\HistorialDeCopas;
use App\Futbol\Fuerza\AjusteDeFuerzas;
use App\Futbol\Fuerza\Fuerzas;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Fuerza\PartidoJugado;
use App\Futbol\Goles\Goleadores;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Futbol\Patrones\DetectorDePatrones;
use App\Futbol\Patrones\Eventos;
use App\Futbol\Patrones\HistorialDePatrones;
use App\Futbol\Patrones\LoNormal;
use App\Models\Absence;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Injury;
use App\Models\Scorer;
use Illuminate\Support\Carbon;

// Calcula todos los mercados de un partido con el modelo que le toca:
// el de liga para un partido de liga, el cruzado para uno de copa.
final class Pronosticador
{
    private const DIA = 86400;

    // Con menos partidos contra otras ligas, el tipo de cambio de la liga es poco fiable
    private const POCOS_CRUCES = 20;

    // Mercados que cambian con las bajas (córners, tarjetas y remates no se ajustan)
    private const CON_BAJAS = ['1x2', 'doble_oportunidad', 'ambos_marcan', 'goles_local', 'goles_visita', 'goles', 'marcador',
        'goleador_local', 'goleador_visita', 'doblete_local', 'doblete_visita'];

    // Lo ya calculado en esta corrida, para no repetirlo con cada partido de la misma liga
    private array $partidos = [];

    private array $fuerzas = [];

    public function __construct(
        private AjusteDeFuerzas $ajuste,
        private HistorialDeLiga $historial,
        private HistorialDeCopas $copas,
        private FactoresDelEstudio $estudio,
        private HistorialDePatrones $patrones,
        private LoNormal $normal,
        private ParteDelJugador $partes,
    ) {}

    // $corte: solo se usan partidos anteriores a este momento (timestamp)
    public function pronosticar(Fixture $partido, int $corte): Pronostico
    {
        $competicion = $partido->season->competition;
        [$modelo, $gl, $gv, $mercados, $faltan, $detalles] = $competicion->type === 'liga' && $competicion->csv_code
            ? $this->deLiga($partido, $competicion, $corte)
            : $this->cruzado($partido, $competicion);

        // Bajas marcadas por el administrador: cambian los goles esperados y quitan al jugador del goleador.
        // Se guarda también la probabilidad sin el ajuste, para que el historial compare.
        [$estadoBajas, $ajuste, $ausentes] = $this->bajas($partido);
        $sinAjuste = null;

        if ($ajuste !== null) {
            $sinAjuste = [...array_values(array_filter($mercados, fn ($m) => in_array($m['mercado'], self::CON_BAJAS, true))),
                ...$this->goleadores($partido, $corte, $gl, $gv)[0]['mercados']];
            $detalles['bajas'] = ['esperados_sin' => [$gl, $gv], 'jugadores' => $ajuste['jugadores'], 'clave' => $ajuste['clave']];
            [$gl, $gv] = AjustePorBajas::golesEsperados($gl, $gv, $ajuste);
            $mercados = [...array_values(array_filter($mercados, fn ($m) => ! in_array($m['mercado'], self::CON_BAJAS, true))),
                ...$this->mercadosDeGoles($gl, $gv)];
        }

        $detalles['bajas'] = ['estado' => $estadoBajas] + ($detalles['bajas'] ?? []);

        [$filas, $sinGoleadores] = $this->goleadores($partido, $corte, $gl, $gv, $ausentes);
        $detalles['goleadores'] = $filas['detalle'];

        // Patrones: se guarda la muestra (para la tabla del reporte) y las rachas fuertes
        $muestra = $this->patrones->muestra($partido, $corte);
        $detalles['patrones'] = $muestra->aArreglo();
        $detector = DetectorDePatrones::desdeConfig($muestra);
        $detalles['rachas'] = $detector->rachas();
        // Lo normal en la liga, para ordenar la lista y comparar rachas
        $detalles['normal'] = $this->normal->de($partido, $corte);

        $faltan = [
            ...$faltan,
            ...($sinGoleadores ? ['goleadores'] : []),
            ...($this->pocosPartidos($partido, $corte) ? ['pocos_partidos'] : []),
            // Con plan gratis no hay lesionados; las alineaciones aún no se guardan
            ...(Injury::where('fixture_id', $partido->id)->exists() ? [] : ['lesionados']),
            'alineaciones',
        ];

        $faltan = array_values(array_unique($faltan));
        $mercados = $this->conConfianza([...$mercados, ...$filas['mercados']], $detector, $competicion, $faltan,
            $detalles['normal']['local'], ($ajuste['clave'] ?? []) !== []);

        if ($sinAjuste !== null) {
            $antes = [];

            foreach ($sinAjuste as $m) {
                $antes["{$m['mercado']}|{$m['opcion']}"] = $m['probabilidad'];
            }

            $mercados = array_map(fn (array $m) => in_array($m['mercado'], self::CON_BAJAS, true)
                ? $m + ['sin_bajas' => $antes["{$m['mercado']}|{$m['opcion']}"] ?? null] : $m, $mercados);
        }

        return new Pronostico($modelo, $gl, $gv, $mercados, $faltan, $detalles);
    }

    // A cada opción le pone su nivel de confianza, las señales, los motivos y lo normal en la liga.
    // Con una baja clave, todas las opciones del partido bajan un nivel.
    private function conConfianza(array $mercados, DetectorDePatrones $detector, Competition $competicion, array $faltan, array $normal, bool $bajaClave = false): array
    {
        $escala = EscalaDeConfianza::desdeConfig();
        $copa = $competicion->type === 'copa';
        $menor = in_array(['pais' => $competicion->country, 'nombre' => $competicion->name], config('ligas.confianza_maxima_media'), true);

        return array_map(function (array $m) use ($escala, $detector, $copa, $menor, $faltan, $normal, $bajaClave) {
            if (! EscalaDeConfianza::llevaNivel($m['mercado'])) {
                return $m;
            }

            $r = $escala->evaluar($m['probabilidad'], $detector->senales($m['mercado'], $m['opcion']),
                $escala->topes($m['mercado'], $m['opcion'], $copa, $faltan, $menor));

            if ($bajaClave && $r['nivel'] !== $r['nivel']->unoMenos()) {
                $r['nivel'] = $r['nivel']->unoMenos();
                $r['motivos'][] = 'baja_clave';
            }

            return $m + ['confianza' => $r['nivel']->value, 'senales' => $r['senales'], 'motivos' => $r['motivos'],
                'normal' => $normal[Eventos::deMercado($m['mercado'], $m['opcion'], true)] ?? null];
        }, $mercados);
    }

    private function deLiga(Fixture $partido, Competition $liga, int $corte): array
    {
        $partidos = $this->partidos["{$liga->id}|{$corte}"] ??= $this->historial->partidos($liga, Carbon::createFromTimestamp($corte));
        $anio = $partido->season->year;
        $ascendidos = HistorialDeLiga::ascendidos($this->historial->equipos($liga, $anio), $this->historial->equipos($liga, $anio - 1));
        $fuerzas = $this->fuerzas($liga, $anio, $corte, $partidos, $ascendidos, 'goles');
        [$gl, $gv] = $fuerzas->golesEsperados($partido->home_team_id, $partido->away_team_id);

        $equipo = fn (int $id) => ['ataque' => exp($fuerzas->ataque($id)), 'recibe' => exp(-$fuerzas->defensa($id)), 'partidos' => $fuerzas->partidos[$id] ?? 0];
        $detalles = ['localia' => exp($fuerzas->localia), 'local' => $equipo($partido->home_team_id), 'visita' => $equipo($partido->away_team_id)];

        $detalles['xg'] = $this->segundaLectura($partido, $liga, $anio, $corte, $partidos, $ascendidos);

        [$conteos, $faltan, $detalles['conteos']] = $this->conteos($partido, $liga, $anio, $corte, $partidos, $ascendidos);

        return ['liga', $gl, $gv, [...$this->mercadosDeGoles($gl, $gv), ...$conteos], $faltan, $detalles];
    }

    private function cruzado(Fixture $partido, Competition $copa): array
    {
        $neutral = $this->copas->esNeutral($copa, $partido->round, $partido->neutral);
        $x = $this->copas->armar($copa, $partido->home_team_id, $partido->away_team_id, $partido->kickoff_at->getTimestamp(), $neutral);

        if (! $x) {
            throw new SinDatosParaPronosticar('A uno de los dos equipos le faltan partidos de liga recientes.');
        }

        $f = $this->estudio->factores();
        [$gl, $gv] = $f->golesEsperados($x);
        $faltan = ['corners', 'tarjetas', 'remates', 'remates_a_puerta'];

        if ($x->ligaLocal !== $x->ligaVisita && min($f->partidosLiga[$x->ligaLocal] ?? 0, $f->partidosLiga[$x->ligaVisita] ?? 0) < self::POCOS_CRUCES) {
            $faltan[] = 'liga_poco_fiable';
        }

        if (! isset($f->mediaCompeticion[$copa->id])) {
            $faltan[] = 'copa_sin_calibrar';
        }

        $equipo = fn (int $liga, float $ataque, float $defensa) => [
            'liga' => $liga, 'factor_liga' => exp($f->fuerzaDeLiga($liga)), 'ataque' => exp($ataque), 'recibe' => exp(-$defensa),
        ];
        $detalles = [
            'neutral' => $neutral,
            'peso' => $f->peso,
            'local' => $equipo($x->ligaLocal, $x->ataqueLocal, $x->defensaLocal),
            'visita' => $equipo($x->ligaVisita, $x->ataqueVisita, $x->defensaVisita),
        ];

        return ['cruzado', $gl, $gv, $this->mercadosDeGoles($gl, $gv), $faltan, $detalles];
    }

    // Segunda lectura con xG: se muestra al lado, no cambia la probabilidad oficial. null si hay pocos partidos.
    private function segundaLectura(Fixture $partido, Competition $liga, int $anio, int $corte, array $partidos, array $ascendidos): ?array
    {
        foreach ([$partido->home_team_id, $partido->away_team_id] as $equipo) {
            $conXg = count(array_filter($partidos, fn (PartidoJugado $x) => $x->tieneXg() && in_array($equipo, [$x->local, $x->visita], true)));

            if ($conXg < config('modelo.minimo_partidos')) {
                return null;
            }
        }

        [$gl, $gv] = $this->fuerzas($liga, $anio, $corte, $partidos, $ascendidos, 'xg')->golesEsperados($partido->home_team_id, $partido->away_team_id);
        $m = new MercadosDeGoles(new MatrizDeMarcadores($gl, $gv, (float) config('modelo.parametros.rho')));

        return [
            'goles_local' => $gl, 'goles_visita' => $gv,
            'local' => $m->local(), 'empate' => $m->empate(), 'visita' => $m->visita(),
            'mas_2.5' => $m->masDe(2.5), 'ambos' => $m->ambosMarcan(),
        ];
    }

    private function mercadosDeGoles(float $gl, float $gv): array
    {
        $m = (new MercadosDeGoles(new MatrizDeMarcadores($gl, $gv, (float) config('modelo.parametros.rho'))))->todos();
        $filas = [];

        foreach (['1x2', 'doble_oportunidad', 'ambos_marcan', 'goles_local', 'goles_visita'] as $mercado) {
            foreach ($m[$mercado] as $opcion => $p) {
                $filas[] = self::fila($mercado, $opcion, $p);
            }
        }

        foreach ($m['goles_totales'] as $linea => $p) {
            $filas[] = self::fila('goles', "mas_{$linea}", $p['mas']);
            $filas[] = self::fila('goles', "menos_{$linea}", $p['menos']);
        }

        foreach ($m['marcadores'] as $x) {
            $filas[] = self::fila('marcador', "{$x['local']}-{$x['visita']}", $x['probabilidad']);
        }

        return $filas;
    }

    // Córners, tarjetas y remates: "sin datos" si algún equipo tiene pocos partidos con el dato en el último año
    private function conteos(Fixture $partido, Competition $liga, int $anio, int $corte, array $partidos, array $ascendidos): array
    {
        $recientes = array_filter($partidos, fn (PartidoJugado $x) => $x->fecha >= $corte - 365 * self::DIA);
        $filas = $faltan = $detalles = [];

        foreach (array_keys(config('modelo.conteos')) as $dato) {
            $cuantos = fn (int $equipo) => count(array_filter($recientes,
                fn (PartidoJugado $x) => in_array($equipo, [$x->local, $x->visita], true) && $x->valor($dato) !== null));

            if (min($cuantos($partido->home_team_id), $cuantos($partido->away_team_id)) < config('modelo.minimo_partidos')) {
                $faltan[] = $dato;

                continue;
            }

            [$ml, $mv] = $this->fuerzas($liga, $anio, $corte, $partidos, $ascendidos, $dato)->golesEsperados($partido->home_team_id, $partido->away_team_id);
            $detalles[$dato] = ['local' => $ml, 'visita' => $mv];

            if ($dato === 'tarjetas') {
                $arbitro = $partido->referee
                    ? FactorDeArbitro::calcular($partidos, $partido->referee, $corte, config('modelo.arbitro_acercar'))
                    : ['factor' => 1.0, 'partidos' => 0];
                // Desde la 2.6.1 el árbitro solo se muestra (modelo.arbitro_en_tarjetas): no cambia las tarjetas
                $aplicado = (bool) config('modelo.arbitro_en_tarjetas');

                if ($aplicado) {
                    [$ml, $mv] = [$ml * $arbitro['factor'], $mv * $arbitro['factor']];
                }

                $detalles[$dato] = ['local' => $ml, 'visita' => $mv, 'arbitro' => $partido->referee, 'factor_arbitro' => $arbitro['factor'],
                    'partidos_arbitro' => $arbitro['partidos'], 'arbitro_aplicado' => $aplicado];

                if ($aplicado && $arbitro['partidos'] === 0) {
                    $faltan[] = 'arbitro';
                }
            }

            $m = (new MercadosDeConteo($ml, $mv, config("modelo.conteos.{$dato}.dispersion")))->todos(config("modelo.lineas.{$dato}"));

            foreach (['total' => $m['total_mas'], 'local' => $m['local_mas'], 'visita' => $m['visita_mas']] as $lado => $lineas) {
                foreach ($lineas as $linea => $p) {
                    $filas[] = self::fila("{$dato}_{$lado}", "mas_{$linea}", $p);
                    $filas[] = self::fila("{$dato}_{$lado}", "menos_{$linea}", 1 - $p);
                }
            }

            foreach ($m['quien_mas'] as $opcion => $p) {
                $filas[] = self::fila("{$dato}_quien_mas", $opcion, $p);
            }

            if ($dato === 'tarjetas') {
                $filas[] = self::fila('tarjetas_ambos', 'si', $m['ambos_al_menos_uno']);
                $filas[] = self::fila('tarjetas_ambos', 'no', 1 - $m['ambos_al_menos_uno']);
            }
        }

        return [$filas, $faltan, $detalles];
    }

    // Goleador: los goles esperados del equipo se reparten según lo que aporta cada jugador en la temporada.
    // $ausentes: [lado => [nombres]] de baja; salen del mercado y su parte se reparte entre los demás.
    // Devuelve [['mercados' => , 'detalle' => ], si a algún equipo le faltan datos]
    private function goleadores(Fixture $partido, int $corte, float $gl, float $gv, array $ausentes = []): array
    {
        $c = config('modelo.goleador');
        $mercados = $detalle = [];
        $falta = false;

        foreach (['local' => [$partido->home_team_id, $gl], 'visita' => [$partido->away_team_id, $gv]] as $lado => [$equipo, $esperados]) {
            // Partidos del equipo en esta misma temporada y competición
            $jugados = Fixture::where('season_id', $partido->season_id)
                ->whereIn('status', Fixture::TERMINADO)
                ->whereNotNull('home_goals')
                ->where('kickoff_at', '<', Carbon::createFromTimestamp($corte))
                ->where(fn ($q) => $q->where('home_team_id', $equipo)->orWhere('away_team_id', $equipo))
                ->get(['home_team_id', 'home_goals', 'away_goals']);
            $goles = $jugados->sum(fn ($f) => $f->home_team_id === $equipo ? $f->home_goals : $f->away_goals);
            $filasGoleadores = Scorer::where(['season_id' => $partido->season_id, 'team_id' => $equipo])->get();
            $jugadores = $filasGoleadores
                ->map(fn (Scorer $s) => ['nombre' => $s->player_name, 'goles' => $s->goals, 'partidos' => $s->played ?? 0, 'penaltis' => $s->penalties ?? 0])
                ->all();
            // Cuándo se bajó la tabla: el historial compara los goles de antes y de después del partido
            $descargado = $filasGoleadores->max('fetched_at');
            $lista = $jugados->isNotEmpty()
                ? Goleadores::calcular($esperados, $goles / $jugados->count(), $jugados->count(), $jugadores, $c['minimo_partidos'], $c['acercar'])
                : [];

            if ($lista === []) {
                $falta = true;

                continue;
            }

            $lista = self::sinAusentes($lista, $ausentes[$lado] ?? [], $esperados);

            foreach (array_slice($lista, 0, $c['mostrar']) as $j) {
                $mercados[] = self::fila("goleador_{$lado}", $j['nombre'], $j['marca']);
                $mercados[] = self::fila("doblete_{$lado}", $j['nombre'], $j['dos_o_mas']);
                $detalle[$lado][] = ['nombre' => $j['nombre'], 'goles' => $j['goles'], 'partidos' => $j['partidos'], 'penaltis' => $j['penaltis'], 'parte' => $j['parte'],
                    'descargado' => $descargado ? Carbon::parse($descargado)->getTimestamp() : null];
            }
        }

        return [['mercados' => $mercados, 'detalle' => $detalle], $falta];
    }

    // Quita a los jugadores de baja; los demás hacen una parte mayor de los goles que quedan
    private static function sinAusentes(array $lista, array $fuera, float $esperados): array
    {
        if ($fuera === []) {
            return $lista;
        }

        $parteFuera = array_sum(array_map(fn ($j) => in_array($j['nombre'], $fuera, true) ? $j['parte'] : 0.0, $lista));
        $escala = 1 / (1 - min(0.9, $parteFuera));
        $quedan = [];

        foreach ($lista as $j) {
            if (in_array($j['nombre'], $fuera, true)) {
                continue;
            }

            $parte = min(1.0, $j['parte'] * $escala);
            $media = $esperados * $parte;
            $quedan[] = ['parte' => $parte, 'media' => $media, 'marca' => 1 - exp(-$media), 'dos_o_mas' => 1 - exp(-$media) * (1 + $media)] + $j;
        }

        usort($quedan, fn ($a, $b) => $b['marca'] <=> $a['marca']);

        return $quedan;
    }

    // Bajas del partido: [estado, ajuste de AjustePorBajas o null si no hay, [lado => [nombres]]]
    private function bajas(Fixture $partido): array
    {
        $marcadas = Absence::where('fixture_id', $partido->id)->orderBy('id')->get();

        if ($marcadas->isEmpty()) {
            return [$partido->absences_reviewed_at ? 'revisadas' : 'sin_revisar', null, []];
        }

        $lados = [$partido->home_team_id => 'local', $partido->away_team_id => 'visita'];
        $partes = [];
        $bajas = $ausentes = [];

        foreach ($marcadas as $a) {
            $lado = $lados[$a->team_id] ?? null;

            if ($lado === null) {
                continue;
            }

            $partes[$lado] ??= $this->partes->delEquipo($partido, $a->team_id);
            $bajas[] = ['lado' => $lado, 'nombre' => $a->player_name, 'puesto' => $a->position, 'impacto' => $a->impact,
                'parte' => $partes[$lado][$a->player_name]['parte'] ?? null,
                'ga' => isset($partes[$lado][$a->player_name]) ? $partes[$lado][$a->player_name]['goles'] + $partes[$lado][$a->player_name]['asistencias'] : null];
            $ausentes[$lado][] = $a->player_name;
        }

        return ['con_bajas', AjustePorBajas::desdeConfig()->calcular($bajas), $ausentes];
    }

    // Algún equipo con pocos partidos de liga en el último año (recién llegado, inicio de temporada...)
    private function pocosPartidos(Fixture $partido, int $corte): bool
    {
        foreach ([$partido->home_team_id, $partido->away_team_id] as $equipo) {
            $cuantos = Fixture::query()
                ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
                ->join('competitions', 'competitions.id', '=', 'seasons.competition_id')
                ->where('competitions.type', 'liga')
                ->whereIn('fixtures.status', Fixture::TERMINADO)
                ->whereNotNull('fixtures.home_goals')
                ->whereBetween('fixtures.kickoff_at', [Carbon::createFromTimestamp($corte - 365 * self::DIA), Carbon::createFromTimestamp($corte)])
                ->where(fn ($q) => $q->where('fixtures.home_team_id', $equipo)->orWhere('fixtures.away_team_id', $equipo))
                ->count();

            if ($cuantos < config('modelo.pocos_partidos')) {
                return true;
            }
        }

        return false;
    }

    private function fuerzas(Competition $liga, int $anio, int $corte, array $partidos, array $ascendidos, string $dato): Fuerzas
    {
        return $this->fuerzas["{$liga->id}|{$anio}|{$corte}|{$dato}"] ??=
            // El xG son goles esperados: usa los parámetros de los goles
            $this->ajuste->ajustar($partidos, $corte, Parametros::desdeConfig($dato === 'xg' ? 'goles' : $dato), $ascendidos, dato: $dato);
    }

    private static function fila(string $mercado, string $opcion, float $probabilidad): array
    {
        return ['mercado' => $mercado, 'opcion' => $opcion, 'probabilidad' => $probabilidad];
    }
}
