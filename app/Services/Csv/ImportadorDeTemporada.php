<?php

namespace App\Services\Csv;

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\OddsReference;
use App\Models\Season;
use App\Models\Team;
use App\Services\Equipos\Equivalencias;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

// Descarga una temporada de football-data.co.uk y la guarda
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

    // Solo Bet365. El resto de columnas de cuotas se ignora.
    private const CUOTAS = [
        'B365H' => ['1x2', 'local'],
        'B365D' => ['1x2', 'empate'],
        'B365A' => ['1x2', 'visita'],
        'B365>2.5' => ['goles_2.5', 'mas'],
        'B365<2.5' => ['goles_2.5', 'menos'],
    ];

    // Archivos "new/": todas las temporadas en uno. Columnas con otro nombre.
    private const COLUMNAS_NUEVAS = ['Home' => 'HomeTeam', 'Away' => 'AwayTeam', 'HG' => 'FTHG', 'AG' => 'FTAG',
        'B365CH' => 'B365H', 'B365CD' => 'B365D', 'B365CA' => 'B365A'];

    // Último archivo "new/" descargado (uno sirve para todas las temporadas de esa liga)
    private array $descargado = [];

    public function __construct(private Equivalencias $equivalencias) {}

    // Devuelve cuántos partidos se guardaron
    public function importar(Competition $competicion, int $anio): int
    {
        $nuevo = str_starts_with($competicion->csv_code, 'new/');
        $codigo = sprintf('%02d%02d', $anio % 100, ($anio + 1) % 100);
        $url = $nuevo ? self::BASE."/{$competicion->csv_code}.csv" : self::BASE."/mmz4281/{$codigo}/{$competicion->csv_code}.csv";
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

        // En las ligas europeas cada local recibe a cada visita una vez por temporada. En las de "new/" puede
        // repetirse (Apertura y Clausura, liguilla, MLS): se distinguen por la fecha.
        if ($nuevo) {
            $existente = Fixture::where($clave)
                ->whereBetween('kickoff_at', [$fecha->copy()->subDays(3), $fecha->copy()->addDays(3)])
                ->first();
            $clave = $existente ? ['id' => $existente->id] : $clave + ['kickoff_at' => $fecha];
        }

        $datos = [
            'kickoff_at' => $fecha,
            'status' => 'FT',
            'referee' => ($fila['Referee'] ?? '') ?: null,
            'home_goals' => $this->numero($fila, 'FTHG'),
            'away_goals' => $this->numero($fila, 'FTAG'),
            'home_goals_ht' => $this->numero($fila, 'HTHG'),
            'away_goals_ht' => $this->numero($fila, 'HTAG'),
        ];

        // Los archivos "new/" traen solo el resultado: no borrar lo que haya traído otra fuente
        $partido = Fixture::updateOrCreate($clave, $nuevo ? array_filter($datos, fn ($v) => $v !== null) : $datos);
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

    private function guardarCuotas(Fixture $partido, array $fila): void
    {
        foreach (self::CUOTAS as $columna => [$mercado, $opcion]) {
            if (is_numeric($fila[$columna] ?? null)) {
                OddsReference::updateOrCreate(
                    ['fixture_id' => $partido->id, 'bookmaker' => 'Bet365', 'market' => $mercado, 'selection' => $opcion],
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
