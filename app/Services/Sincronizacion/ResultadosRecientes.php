<?php

namespace App\Services\Sincronizacion;

use App\Apuestas\LiquidadorDeApuestas;
use App\Models\Competition;
use App\Models\Fixture;
use App\Services\FootballDataOrg\ClienteFootballDataOrg;
use App\Services\Historial\MarcadorDeAciertos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// Resultado final sin esperar al día siguiente. Busca los partidos con pronóstico que empezaron hace más de 2 horas y
// aún no tienen resultado, y los pide a football-data.org en UNA sola consulta (todas sus competiciones y fechas
// juntas). Si no hay ninguno pendiente, no consulta nada. Las ligas que solo llegan por CSV no se tocan.
// Con los resultados nuevos marca el historial de esos partidos y liquida las apuestas.
final class ResultadosRecientes
{
    // Estados que ya no esperan resultado
    private const SIN_ESPERA = [...Fixture::TERMINADO, 'PST', 'CANC', 'SUSP'];

    public function __construct(
        private ClienteFootballDataOrg $cliente,
        private SincronizadorFootballDataOrg $sincronizador,
        private MarcadorDeAciertos $marcador,
        private LiquidadorDeApuestas $liquidador,
    ) {}

    // Partidos que esperan su resultado de football-data.org (solo los que esa fuente conoce: con fdo_id)
    public function pendientes(?Carbon $ahora = null): Collection
    {
        $ahora ??= now();
        $c = config('tareas.resultados_recientes');

        return Fixture::query()
            ->whereHas('predictions')
            ->whereNotNull('fdo_id')
            ->whereNotIn('status', self::SIN_ESPERA)
            ->whereBetween('kickoff_at', [$ahora->copy()->subHours($c['horas_maximo']), $ahora->copy()->subHours($c['horas_despues'])])
            ->whereHas('season.competition', fn ($q) => $q->whereIn('api_football_id', array_keys(self::codigos())))
            ->with('season.competition')
            ->orderBy('kickoff_at')
            ->get();
    }

    // Devuelve ['pendientes' => , 'consultas' => , 'con_resultado' => , 'apuestas' => conteo de liquidarTodas o null]
    public function traer(?Carbon $ahora = null): array
    {
        $pendientes = $this->pendientes($ahora);

        if ($pendientes->isEmpty()) {
            return ['pendientes' => 0, 'consultas' => 0, 'con_resultado' => 0, 'apuestas' => null];
        }

        $codigos = self::codigos();
        $deLosPendientes = $pendientes->map(fn (Fixture $f) => $codigos[$f->season->competition->api_football_id])->unique()->sort()->values();

        // Un día más al final: el filtro de la fuente va por fecha UTC
        $desde = $pendientes->min('kickoff_at')->copy()->utc()->toDateString();
        $hasta = $pendientes->max('kickoff_at')->copy()->utc()->addDay()->toDateString();
        $respuesta = $this->cliente->get("matches?competitions={$deLosPendientes->implode(',')}&dateFrom={$desde}&dateTo={$hasta}", fresca: true);

        // Se guarda con el mismo sincronizador de datos:actualizar, competición por competición
        $calendario = config('fuentes.calendario');

        foreach (collect($respuesta['matches'] ?? [])->groupBy(fn ($m) => $m['competition']['code'] ?? '') as $codigo => $partidos) {
            $id = array_search($codigo, $codigos, true);
            $temporada = $id === false ? null
                : Competition::where('api_football_id', $id)->first()?->seasons()->where('current', true)->orderByDesc('year')->first();

            if ($temporada) {
                $this->sincronizador->partidos($temporada, ['matches' => $partidos->all()], soloConCsv: isset($calendario[$id]));
            }
        }

        // Historial de los partidos que ya tienen resultado (o se aplazaron o cancelaron), y después las apuestas
        $conResultado = Fixture::whereIn('id', $pendientes->pluck('id'))->whereIn('status', self::SIN_ESPERA)
            ->with('predictions.markets')->get();

        foreach ($conResultado as $partido) {
            foreach ($partido->predictions as $p) {
                $this->marcador->marcar($p, $partido);
            }
        }

        return [
            'pendientes' => $pendientes->count(),
            'consultas' => 1,
            'con_resultado' => $conResultado->count(),
            'apuestas' => $conResultado->isEmpty() ? null : $this->liquidador->liquidarTodas(),
        ];
    }

    // Competiciones que trae football-data.org con el plan gratis: id de API-Football => código
    private static function codigos(): array
    {
        $propias = config('services.api_football.plan') === 'pro'
            ? array_diff_key(config('fuentes.football_data_org'), array_flip(config('fuentes.pro_completar')))
            : config('fuentes.football_data_org');

        return $propias + config('fuentes.calendario');
    }
}
