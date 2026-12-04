<?php

namespace App\Futbol\Examen;

use App\Futbol\Calibracion\ControlDeConfianza;
use App\Futbol\Cruzado\FactoresCruzados;
use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Cruzado\FuerzaEnSuLiga;
use App\Futbol\Cruzado\HistorialDeCopas;
use App\Futbol\Cruzado\PartidoDeCopa;
use App\Models\ApiResponse;
use App\Models\Competition;
use App\Models\Fixture;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 6: datos para medir el modelo cruzado en las copas del examen. Solo lee; no cambia el modelo.
// Clasifica cada partido de copa guardado en examen_opciones (tipo de copa, cruce entre ligas, divisiones, tamaño
// del tipo de cambio, campo neutral) con las mismas reglas del modelo, y lo deja en una tabla temporal (copas_clase)
// para agrupar con MedidasDelExamen.
final class CopasDelExamen
{
    private const DIA = 86400;

    public const TABLA = 'copas_clase';

    public function __construct(
        private FuerzaEnSuLiga $fuerza,
        private HistorialDeCopas $copas,
        private FactoresDelEstudio $estudio,
        private ControlDeConfianza $opciones,
    ) {}

    // Crea la tabla temporal y devuelve cuántos partidos clasificó.
    // Columnas: fixture_id, tipo (nacional, europea, america), cruce (misma_liga, mismo_pais, otro_pais),
    // division (igual, 1, 2_o_mas), cambio (tamaño del tipo de cambio entre las dos ligas), neutral (si, no), fuerte (local o
    // visita: el de la liga con más fuerza; null si es la misma liga), ronda.
    public function clasificar(): int
    {
        DB::statement('DROP TABLE IF EXISTS '.self::TABLA);
        DB::statement('CREATE TEMPORARY TABLE '.self::TABLA.' (fixture_id BIGINT PRIMARY KEY, tipo VARCHAR(20), cruce VARCHAR(20),
            division VARCHAR(20), cambio VARCHAR(20), neutral VARCHAR(2), fuerte VARCHAR(10), ronda VARCHAR(255))');

        $factores = $this->estudio->factores();
        $copas = $this->copas->competiciones();
        $ligas = Competition::where('type', 'liga')->get()->keyBy('id');
        $ids = DB::table('examen_opciones')->where('grupo', 'copas')->distinct()->pluck('fixture_id');
        $filas = [];

        foreach (Fixture::with('season')->whereIn('id', $ids)->get() as $f) {
            $copa = $copas[$f->season->competition_id];
            $corte = intdiv($f->kickoff_at->getTimestamp(), self::DIA) * self::DIA;
            $l = $this->fuerza->ligaDe($f->home_team_id, $corte)[0] ?? null;
            $v = $this->fuerza->ligaDe($f->away_team_id, $corte)[0] ?? null;
            $diferencia = $l && $v ? $factores->fuerzaDeLiga($l) - $factores->fuerzaDeLiga($v) : 0.0;
            $paisL = $ligas[$l]->country ?? null;
            $paisV = $ligas[$v]->country ?? null;

            $filas[] = [
                'fixture_id' => $f->id,
                'tipo' => self::tipoDeCopa($copa),
                'cruce' => $l === $v ? 'misma_liga' : ($paisL === $paisV ? 'mismo_pais' : 'otro_pais'),
                'division' => self::diferenciaDeDivision($ligas[$l]->csv_code ?? null, $ligas[$v]->csv_code ?? null),
                'cambio' => $l === $v ? 'ninguno' : self::tamanoDelCambio($diferencia),
                'neutral' => $this->copas->esNeutral($copa, $f->round, $f->neutral) ? 'si' : 'no',
                'fuerte' => $l === $v ? null : ($diferencia >= 0 ? 'local' : 'visita'),
                'ronda' => $f->round,
            ];
        }

        foreach (array_chunk($filas, 500) as $bloque) {
            DB::table(self::TABLA)->insert($bloque);
        }

        return count($filas);
    }

    // Copas nacionales de Europa, copas europeas (UEFA) y copas de América (incluye Copa do Brasil y Copa Argentina)
    public static function tipoDeCopa(Competition $copa): string
    {
        return match (true) {
            str_starts_with($copa->name, 'UEFA') => 'europea',
            str_starts_with($copa->name, 'CONMEBOL'), str_starts_with($copa->name, 'CONCACAF'),
            in_array($copa->country, ['Brazil', 'Argentina', 'Mexico', 'USA'], true) => 'america',
            default => 'nacional',
        };
    }

    // División por el código del CSV: E0 = 1ª inglesa, E1 = 2ª, E2 = 3ª, E3 = 4ª; SC0 = 1ª escocesa; SP2, I2, D2,
    // F2 = 2ª; los archivos new/ y los demás, 1ª
    public static function division(?string $csv): ?int
    {
        return match (true) {
            $csv === null => null,
            str_starts_with($csv, 'new/') => 1,
            (bool) preg_match('/^(E|SC)(\d)$/', $csv, $m) => (int) $m[2] + 1,
            (bool) preg_match('/(\d)$/', $csv, $m) => (int) $m[1],
            default => 1,
        };
    }

    public static function diferenciaDeDivision(?string $csvL, ?string $csvV): string
    {
        $l = self::division($csvL);
        $v = self::division($csvV);

        return match (true) {
            $l === null || $v === null => 'sin_dato',
            abs($l - $v) === 0 => 'igual',
            abs($l - $v) === 1 => '1',
            default => '2_o_mas',
        };
    }

    // Tamaño del tipo de cambio: cuánto multiplica los goles esperados (e^diferencia)
    public static function tamanoDelCambio(float $diferencia): string
    {
        $d = abs($diferencia);

        return match (true) {
            $d < 0.25 => 'chico',
            $d < 0.5 => 'medio',
            default => 'grande',
        };
    }

    // Examen 1 (factores congelados): 1X2 de cada partido con el tipo de cambio y sin él (todas las ligas valen
    // lo mismo). [fixture_id => [cruce, paso (local, empate, visita), con [p1, px, p2], sin [p1, px, p2], diferencia]]
    // También devuelve la mayor diferencia con lo guardado (debe ser ~0).
    public function conYSinTipoDeCambio(): array
    {
        $limite = Carbon::parse(config('modelo.examenes_desde'), 'UTC');
        $con = $this->estudio->factores();
        $sin = new FactoresCruzados($con->media, $con->localia, $con->peso, $con->mediaCompeticion, $con->localiaCompeticion, [], $con->partidosLiga);
        [$partidos] = $this->copas->partidos(now()->addYear(), $limite);
        $salida = [];
        $mayor = 0.0;

        foreach ($partidos as $x) {
            /** @var PartidoDeCopa $x */
            $fixture = Fixture::where(['home_team_id' => $x->local, 'away_team_id' => $x->visita])
                ->where('kickoff_at', Carbon::createFromTimestamp($x->fecha))->firstOrFail();
            $guardado = DB::table('examen_opciones')->where(['fixture_id' => $fixture->id, 'mercado' => '1x2', 'variante' => 'oficial'])
                ->pluck('probabilidad', 'opcion');
            $pCon = $this->unoEquisDos(...$con->golesEsperados($x));

            foreach ($pCon as $opcion => $p) {
                $mayor = max($mayor, abs($p - ($guardado[$opcion] ?? INF)));
            }

            $gl = $x->golesLocal;
            $gv = $x->golesVisita;
            $salida[$fixture->id] = [
                'cruce' => $x->ligaLocal === $x->ligaVisita ? 'misma_liga' : 'ligas_distintas',
                'paso' => ['local' => (int) ($gl > $gv), 'empate' => (int) ($gl === $gv), 'visita' => (int) ($gl < $gv)],
                'con' => $pCon,
                'sin' => $this->unoEquisDos(...$sin->golesEsperados($x)),
                'diferencia' => $con->fuerzaDeLiga($x->ligaLocal) - $con->fuerzaDeLiga($x->ligaVisita),
            ];
        }

        return [$salida, $mayor];
    }

    // Marcador de 90 minutos: compara lo guardado con la respuesta original de API-Football (score.fulltime, sin
    // prórroga). Los corregidos a mano (fuentes.correcciones_api_football) cuentan aparte: ahí la API se equivoca.
    // [revisados, iguales, con prórroga, distintos: [[fixture_id, guardado, API], ...], corregidos]
    public function marcadorDe90Minutos(): array
    {
        $ids = DB::table('examen_opciones')->where('grupo', 'copas')->distinct()->pluck('fixture_id');
        $guardados = Fixture::whereIn('id', $ids)->whereNotNull('api_football_id')->get()->keyBy('api_football_id');
        $revisados = $iguales = $prorroga = $corregidos = 0;
        $distintos = [];

        foreach (ApiResponse::where('key', 'like', 'fixtures?league=%')->cursor() as $respuesta) {
            foreach ($respuesta->payload['response'] ?? [] as $r) {
                $f = $guardados[$r['fixture']['id']] ?? null;

                if (! $f || ! isset($r['score']['fulltime']['home'])) {
                    continue;
                }

                $revisados++;
                $api = [$r['score']['fulltime']['home'], $r['score']['fulltime']['away']];
                $prorroga += isset($r['score']['extratime']['home']) ? 1 : 0;

                $correccion = config('fuentes.correcciones_api_football')[$f->api_football_id] ?? null;

                if ($api === [$f->home_goals, $f->away_goals]) {
                    $iguales++;
                } elseif ($correccion && [$correccion['home_goals'], $correccion['away_goals']] === [$f->home_goals, $f->away_goals]) {
                    $corregidos++;
                } else {
                    $distintos[] = [$f->id, "{$f->home_goals}-{$f->away_goals}", implode('-', $api)];
                }
            }
        }

        return [$revisados, $iguales, $prorroga, $distintos, $corregidos];
    }

    private function unoEquisDos(float $gl, float $gv): array
    {
        $salida = [];

        foreach ($this->opciones->opcionesDeGoles($gl, $gv) as [$mercado, $opcion, $p]) {
            if ($mercado === '1x2') {
                $salida[$opcion] = $p;
            }
        }

        return $salida;
    }
}
