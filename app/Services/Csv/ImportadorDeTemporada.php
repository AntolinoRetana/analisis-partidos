<?php

namespace App\Services\Csv;

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\OddsReference;
use App\Models\Season;
use App\Models\Team;
use App\Models\TeamAlias;
use App\Services\Equipos\Equivalencias;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

// Descarga de football-data.co.uk una temporada, o los próximos partidos, y los guarda
class ImportadorDeTemporada
{
    private const BASE = 'https://www.football-data.co.uk';

    // Columna del CSV para el local y para la visita
    private const ESTADISTICAS = [
        'shots' => ['HS', 'AS'],
        'shots_on_target' => ['HST', 'AST'],
        'corners' => ['HC', 'AC'],
        'fouls' => ['HF', 'AF'],
        'yellow_cards' => ['HY', 'AY'],
        'red_cards' => ['HR', 'AR'],
    ];

    // Solo Bet365, la de antes del partido y la de cierre (columnas con C). El resto de columnas de cuotas se ignora.
    private const CUOTAS = [
        'B365H' => ['1x2', 'local', 'antes'],
        'B365D' => ['1x2', 'empate', 'antes'],
        'B365A' => ['1x2', 'visita', 'antes'],
        'B365>2.5' => ['goles_2.5', 'mas', 'antes'],
        'B365<2.5' => ['goles_2.5', 'menos', 'antes'],
        'B365CH' => ['1x2', 'local', 'cierre'],
        'B365CD' => ['1x2', 'empate', 'cierre'],
        'B365CA' => ['1x2', 'visita', 'cierre'],
        'B365C>2.5' => ['goles_2.5', 'mas', 'cierre'],
        'B365C<2.5' => ['goles_2.5', 'menos', 'cierre'],
    ];

    // Archivos "new/": todas las temporadas en uno. Columnas con otro nombre. Solo traen la cuota de cierre.
    private const COLUMNAS_NUEVAS = ['Home' => 'HomeTeam', 'Away' => 'AwayTeam', 'HG' => 'FTHG', 'AG' => 'FTAG',
        'B365CH' => 'B365CH', 'B365CD' => 'B365CD', 'B365CA' => 'B365CA'];

    // Un partido por jugar que cambió de fecha se busca hasta estos días de distancia
    private const DIAS_APLAZADO = 45;

    // Días después del fin de temporada (según la API) en que aún puede haber partidos (playoffs)
    private const MARGEN_DE_TEMPORADA = 60;

    // Último archivo "new/" descargado (uno sirve para todas las temporadas de esa liga)
    private array $descargado = [];

    public function __construct(private Equivalencias $equivalencias) {}

    // Devuelve cuántos partidos se guardaron
    public function importar(Competition $competicion, int $anio): int
    {
        $nuevo = str_starts_with($competicion->csv_code, 'new/');
        $url = $this->url($competicion, $anio);

        if ($nuevo && ! isset($this->descargado[$url])) {
            // Solo uno a la vez: son archivos grandes
            $this->descargado = [$url => $this->leerNuevo($this->descargar($url))];
        }

        $filas = $nuevo ? $this->descargado[$url] : $this->leer($this->descargar($url));

        return DB::transaction(function () use ($competicion, $anio, $filas, $nuevo) {
            $temporada = $competicion->seasons()->firstOrCreate(['year' => $anio]);
            $guardados = 0;

            foreach ($filas as $fila) {
                $deEstaTemporada = $nuevo
                    ? (int) substr($fila['Season'] ?? '', 0, 4) === $anio
                    : ($fila['Div'] ?? '') === $competicion->csv_code;

                // Sin marcador todavía no es un partido jugado
                if ($deEstaTemporada && is_numeric($fila['FTHG'] ?? null)) {
                    $this->guardar($competicion, $temporada, $fila, $nuevo);
                    $guardados++;
                }
            }

            return $guardados;
        });
    }

    // Partidos ya jugados (empezaron hace más de 2 horas) de la temporada a los que les faltan córners, tarjetas o
    // remates de algún equipo
    public function sinEstadisticas(Season $temporada): Collection
    {
        return Fixture::where('season_id', $temporada->id)
            ->where('kickoff_at', '<', now()->subHours(2))
            ->whereNotIn('status', ['PST', 'CANC'])
            ->where(fn ($q) => $q->has('stats', '<', 2)
                ->orWhereHas('stats', fn ($e) => $e->whereNull('corners')->orWhereNull('yellow_cards')->orWhereNull('shots')))
            ->get();
    }

    // Completa con el CSV de la temporada solo esos partidos: resultado, estadísticas y cuotas Bet365 (aparte, en
    // odds_reference, igual que importar()). Los que ya tienen sus datos no se tocan, y no crea partidos ni equipos
    // (eso lo hace csv:importar cada semana). Sin partidos pendientes no descarga nada.
    // Devuelve ['completados' => n, 'siguen' => n]
    public function completarRecientes(Competition $competicion, Season $temporada): array
    {
        if (str_starts_with($competicion->csv_code, 'new/')) {
            throw new RuntimeException('Los archivos "new/" no traen córners, tarjetas ni remates.');
        }

        $faltan = $this->sinEstadisticas($temporada)->keyBy('id');

        if ($faltan->isEmpty()) {
            return ['completados' => 0, 'siguen' => 0];
        }

        $filas = $this->leer($this->descargar($this->url($competicion, $temporada->year)));

        $completados = DB::transaction(function () use ($competicion, $temporada, $filas, $faltan) {
            $completados = 0;

            foreach ($filas as $fila) {
                if (($fila['Div'] ?? '') !== $competicion->csv_code || ! is_numeric($fila['FTHG'] ?? null)) {
                    continue;
                }

                $local = $this->equipoConocido($competicion, $fila['HomeTeam']);
                $visita = $this->equipoConocido($competicion, $fila['AwayTeam']);
                $partido = $local && $visita ? $this->existente($temporada, $local, $visita, $this->fecha($fila)) : null;

                if ($partido && $faltan->has($partido->id)) {
                    $this->guardar($competicion, $temporada, $fila);
                    $completados++;
                }
            }

            return $completados;
        });

        return ['completados' => $completados, 'siguen' => $this->sinEstadisticas($temporada)->count()];
    }

    private function url(Competition $competicion, int $anio): string
    {
        $codigo = sprintf('%02d%02d', $anio % 100, ($anio + 1) % 100);

        return str_starts_with($competicion->csv_code, 'new/')
            ? self::BASE."/{$competicion->csv_code}.csv"
            : self::BASE."/mmz4281/{$codigo}/{$competicion->csv_code}.csv";
    }

    private function descargar(string $url): string
    {
        try {
            // Reintentar por si la red falla un momento
            $respuesta = Http::timeout(120)->retry(3, 2000, throw: false)->get($url);
        } catch (ConnectionException) {
            throw new RuntimeException("No se pudo conectar para descargar {$url}.");
        }

        if ($respuesta->failed()) {
            throw new RuntimeException("No se pudo descargar {$url} (error {$respuesta->status()}).");
        }

        // Un archivo cortado a la mitad dejaría la temporada incompleta
        $tamano = $respuesta->header('Content-Length');

        if (is_numeric($tamano) && (int) $tamano !== strlen($respuesta->body())) {
            throw new RuntimeException("La descarga de {$url} llegó incompleta. Vuelve a intentarlo.");
        }

        return $respuesta->body();
    }

    // Formato "new/": se renombran las columnas para guardarlo igual que los demás, y se deja solo lo que se usa
    private function leerNuevo(string $texto): array
    {
        return array_map(function (array $fila) {
            $util = ['Season' => $fila['Season'], 'Date' => $fila['Date'], 'Time' => $fila['Time'] ?? ''];

            foreach (self::COLUMNAS_NUEVAS as $vieja => $nueva) {
                $util[$nueva] = $fila[$vieja] ?? null;
            }

            return $util;
        }, $this->leer($texto, ['Season', 'Date', 'Home', 'Away', 'HG']));
    }

    private function leer(string $texto, array $necesarias = ['Div', 'Date', 'HomeTeam', 'AwayTeam', 'FTHG']): array
    {
        // Quitar la marca invisible del inicio y pasar a UTF-8 si hace falta
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);

        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }

        $lineas = preg_split('/\r\n|\n|\r/', trim($texto));
        $columnas = str_getcsv(array_shift($lineas), ',', '"', '');

        if (array_diff($necesarias, $columnas)) {
            throw new RuntimeException('El archivo descargado no tiene el formato esperado.');
        }

        $filas = [];

        foreach ($lineas as $linea) {
            $valores = str_getcsv($linea, ',', '"', '');
            $valores = array_pad(array_slice($valores, 0, count($columnas)), count($columnas), '');
            $filas[] = array_combine($columnas, $valores);
        }

        return $filas;
    }

    private function guardar(Competition $competicion, Season $temporada, array $fila, bool $nuevo = false): void
    {
        $local = $this->equipo($competicion, $fila['HomeTeam']);
        $visita = $this->equipo($competicion, $fila['AwayTeam']);
        $fecha = $this->fecha($fila);
        $clave = ['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id];

        // El mismo cruce puede repetirse en una temporada (Escocia, playoffs de Bélgica y Grecia, Apertura y
        // Clausura, liguilla): cada partido se distingue por la fecha
        $existente = $this->existente($temporada, $local, $visita, $fecha);
        $clave = $existente ? ['id' => $existente->id] : $clave + ['kickoff_at' => $fecha];

        $datos = [
            'kickoff_at' => $fecha,
            'status' => 'FT',
            'referee' => ($fila['Referee'] ?? '') ?: null,
            'home_goals' => $this->numero($fila, 'FTHG'),
            'away_goals' => $this->numero($fila, 'FTAG'),
            'home_goals_ht' => $this->numero($fila, 'HTHG'),
            'away_goals_ht' => $this->numero($fila, 'HTAG'),
        ];

        // Los archivos "new/" traen solo el resultado: no borrar lo que haya traído otra fuente.
        // El árbitro vacío tampoco borra el que llegó con los próximos partidos.
        if ($nuevo) {
            $datos = array_filter($datos, fn ($v) => $v !== null);
        } elseif ($datos['referee'] === null) {
            unset($datos['referee']);
        }

        $partido = Fixture::updateOrCreate($clave, $datos);
        $this->guardarCuotas($partido, $fila);

        if ($nuevo) {
            return;
        }

        foreach ([0 => $local, 1 => $visita] as $lado => $equipo) {
            $datos = array_map(fn (array $columnas) => $this->numero($fila, $columnas[$lado]), self::ESTADISTICAS);

            // El xG solo viene en algunas temporadas: no borrar el que ya hubiera
            $xg = $fila[['HxG', 'AxG'][$lado]] ?? null;

            if (is_numeric($xg)) {
                $datos['xg'] = $xg;
            }

            $partido->stats()->updateOrCreate(['team_id' => $equipo->id], $datos);
        }
    }

    // Próximos partidos de todas las ligas con CSV (fixtures.csv y new_league_fixtures.csv: solo unos días).
    // Devuelve [[liga => partidos guardados], [archivos o ligas que no tenemos]]
    public function proximos(): array
    {
        $europeas = Competition::whereNotNull('csv_code')->where('csv_code', 'not like', 'new/%')->get()->keyBy('csv_code');
        // En los archivos "new/" hay una liga por país
        $nuevas = Competition::where('csv_code', 'like', 'new/%')->get()->keyBy('country');
        $filas = [];

        foreach ($this->leer($this->descargar(self::BASE.'/fixtures.csv'), ['Div', 'Date', 'HomeTeam', 'AwayTeam']) as $f) {
            $filas[] = [$europeas[$f['Div']] ?? null, $f, $f['Div']];
        }

        foreach ($this->leer($this->descargar(self::BASE.'/new_league_fixtures.csv'), ['Country', 'League', 'Date', 'Home', 'Away']) as $f) {
            $filas[] = [$nuevas[$f['Country']] ?? null, $f + ['HomeTeam' => $f['Home'], 'AwayTeam' => $f['Away']], "{$f['Country']} {$f['League']}"];
        }

        return DB::transaction(function () use ($filas) {
            $guardados = $faltan = [];

            foreach ($filas as [$liga, $fila, $nombre]) {
                if (blank($fila['HomeTeam']) || blank($fila['AwayTeam'])) {
                    continue;
                }

                if (! $liga || ! $this->guardarProximo($liga, $fila)) {
                    $faltan[$nombre] = true;

                    continue;
                }

                $clave = "{$liga->name} ({$liga->country})";
                $guardados[$clave] = ($guardados[$clave] ?? 0) + 1;
            }

            return [$guardados, array_keys($faltan)];
        });
    }

    // false si no hay temporada para esa fecha
    private function guardarProximo(Competition $liga, array $fila): bool
    {
        $fecha = $this->fecha($fila);
        $temporada = $this->temporadaDe($liga, $fecha);

        if (! $temporada) {
            return false;
        }

        $local = $this->equipo($liga, $fila['HomeTeam']);
        $visita = $this->equipo($liga, $fila['AwayTeam']);
        $partido = $this->existente($temporada, $local, $visita, $fecha);

        // Ya jugado: el resultado manda
        if ($partido && in_array($partido->status, Fixture::TERMINADO, true)) {
            return true;
        }

        $partido ??= new Fixture(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id]);
        $partido->fill(['kickoff_at' => $fecha, 'status' => 'NS']);

        if (($fila['Referee'] ?? '') !== '') {
            $partido->referee = $fila['Referee'];
        }

        $partido->save();
        $this->guardarCuotas($partido, $fila);

        return true;
    }

    // La temporada que incluye la fecha. Si las fechas de la API se quedaron cortas, la última que empezó,
    // con margen para playoffs. Nunca una temporada que aún no está cargada.
    private function temporadaDe(Competition $liga, Carbon $fecha): ?Season
    {
        $dia = $fecha->toDateString();

        return $liga->seasons()->whereDate('starts_on', '<=', $dia)->whereDate('ends_on', '>=', $dia)->orderByDesc('year')->first()
            ?? $liga->seasons()->whereDate('starts_on', '<=', $dia)
                ->whereDate('ends_on', '>=', $fecha->copy()->subDays(self::MARGEN_DE_TEMPORADA)->toDateString())
                ->orderByDesc('year')->first()
            ?? $liga->seasons()->where('current', true)->whereNull('starts_on')->orderByDesc('year')->first();
    }

    // Mismo cruce en la misma temporada: es el mismo partido si la fecha está cerca.
    // Uno aún sin jugar se busca más lejos, por si se aplazó.
    private function existente(Season $temporada, Team $local, Team $visita, Carbon $fecha): ?Fixture
    {
        $cruce = fn () => Fixture::where(['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id]);

        return $cruce()->whereBetween('kickoff_at', [$fecha->copy()->subDays(3), $fecha->copy()->addDays(3)])->first()
            ?? $cruce()->whereNotIn('status', Fixture::TERMINADO)
                ->whereBetween('kickoff_at', [$fecha->copy()->subDays(self::DIAS_APLAZADO), $fecha->copy()->addDays(self::DIAS_APLAZADO)])
                ->first();
    }

    private function guardarCuotas(Fixture $partido, array $fila): void
    {
        foreach (self::CUOTAS as $columna => [$mercado, $opcion, $momento]) {
            if (is_numeric($fila[$columna] ?? null)) {
                OddsReference::updateOrCreate(
                    ['fixture_id' => $partido->id, 'bookmaker' => 'Bet365', 'market' => $mercado, 'selection' => $opcion, 'moment' => $momento],
                    ['odd' => $fila[$columna], 'source' => 'csv'],
                );
            }
        }
    }

    private function equipo(Competition $competicion, string $nombre): Team
    {
        $nombre = trim($nombre);

        return Team::where(['csv_name' => $nombre, 'country' => $competicion->country])->first()
            ?? $this->equivalencias->equipo('csv', "{$competicion->country}|{$nombre}", $nombre, $competicion->country);
    }

    // Solo busca: un nombre que no conocemos no crea un equipo (null)
    private function equipoConocido(Competition $competicion, string $nombre): ?Team
    {
        $nombre = trim($nombre);

        return Team::where(['csv_name' => $nombre, 'country' => $competicion->country])->first()
            ?? TeamAlias::where(['source' => 'csv', 'external_id' => "{$competicion->country}|{$nombre}"])->first()?->team;
    }

    // Los CSV traen hora del Reino Unido; se guarda en UTC
    private function fecha(array $fila): Carbon
    {
        $formato = strlen($fila['Date']) === 8 ? 'd/m/y H:i' : 'd/m/Y H:i';
        $hora = ($fila['Time'] ?? '') ?: '12:00';

        return Carbon::createFromFormat($formato, "{$fila['Date']} {$hora}", 'Europe/London')->utc();
    }

    private function numero(array $fila, string $columna): ?int
    {
        return is_numeric($fila[$columna] ?? null) ? (int) $fila[$columna] : null;
    }
}
