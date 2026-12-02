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
    private const BASE = 'https://www.football-data.co.uk/mmz4281';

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

    public function __construct(private Equivalencias $equivalencias) {}

    // Devuelve cuántos partidos se guardaron
    public function importar(Competition $competicion, int $anio): int
    {
        $codigo = sprintf('%02d%02d', $anio % 100, ($anio + 1) % 100);
        $url = self::BASE."/{$codigo}/{$competicion->csv_code}.csv";

        try {
            // Reintentar por si la red falla un momento
            $respuesta = Http::timeout(60)->retry(3, 2000, throw: false)->get($url);
        } catch (ConnectionException) {
            throw new RuntimeException("No se pudo conectar para descargar {$url}.");
        }

        if ($respuesta->failed()) {
            throw new RuntimeException("No se pudo descargar {$url} (error {$respuesta->status()}).");
        }

        $filas = $this->leer($respuesta->body());

        return DB::transaction(function () use ($competicion, $anio, $filas) {
            $temporada = $competicion->seasons()->firstOrCreate(['year' => $anio]);
            $guardados = 0;

            foreach ($filas as $fila) {
                // Sin marcador todavía no es un partido jugado
                if (($fila['Div'] ?? '') === $competicion->csv_code && is_numeric($fila['FTHG'] ?? null)) {
                    $this->guardar($competicion, $temporada, $fila);
                    $guardados++;
                }
            }

            return $guardados;
        });
    }

    private function leer(string $texto): array
    {
        // Quitar la marca invisible del inicio y pasar a UTF-8 si hace falta
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);

        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }

        $lineas = preg_split('/\r\n|\n|\r/', trim($texto));
        $columnas = str_getcsv(array_shift($lineas), ',', '"', '');

        if (array_diff(['Div', 'Date', 'HomeTeam', 'AwayTeam', 'FTHG'], $columnas)) {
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

    private function guardar(Competition $competicion, Season $temporada, array $fila): void
    {
        $local = $this->equipo($competicion, $fila['HomeTeam']);
        $visita = $this->equipo($competicion, $fila['AwayTeam']);

        // En una liga, cada local recibe a cada visita una vez por temporada
        $partido = Fixture::updateOrCreate(
            ['season_id' => $temporada->id, 'home_team_id' => $local->id, 'away_team_id' => $visita->id],
            [
                'kickoff_at' => $this->fecha($fila),
                'status' => 'FT',
                'referee' => ($fila['Referee'] ?? '') ?: null,
                'home_goals' => $this->numero($fila, 'FTHG'),
                'away_goals' => $this->numero($fila, 'FTAG'),
                'home_goals_ht' => $this->numero($fila, 'HTHG'),
                'away_goals_ht' => $this->numero($fila, 'HTAG'),
            ],
        );

        foreach ([0 => $local, 1 => $visita] as $lado => $equipo) {
            $datos = array_map(fn (array $columnas) => $this->numero($fila, $columnas[$lado]), self::ESTADISTICAS);

            // El xG solo viene en algunas temporadas: no borrar el que ya hubiera
            $xg = $fila[['HxG', 'AxG'][$lado]] ?? null;

            if (is_numeric($xg)) {
                $datos['xg'] = $xg;
            }

            $partido->stats()->updateOrCreate(['team_id' => $equipo->id], $datos);
        }

        $this->guardarCuotas($partido, $fila);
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
