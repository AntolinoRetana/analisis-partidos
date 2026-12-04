<?php

namespace App\Console\Commands;

use App\Futbol\Examen\GruposDelExamen;
use App\Futbol\Examen\MedidasDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use App\Models\Competition;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 8: reglas "tope_media" (¿pueden córners y tarjetas subir de Media?) y "arbitro" (¿se queda el factor
// del árbitro?) de config/examenes.php. Además, en cuántos pronósticos del día a día se conocía el árbitro.
// Solo lee examen_opciones y predictions (sin cuotas); no cambia nada.
class ExamenCornersTarjetas extends Command
{
    protected $signature = 'examen:corners-tarjetas';

    protected $description = 'Córners, tarjetas y árbitro en estudio y exámenes (Fase 4, paso 8; no cambia nada)';

    private const PERIODOS = ['estudio' => 'Estudio', 'examen_1' => 'Examen 1 (2024/25)', 'examen_2' => 'Examen 2 (2025/26)'];

    private const TIPOS = ['corners' => 'Córners', 'tarjetas' => 'Tarjetas'];

    private const VEREDICTOS = ['gana' => 'GANA', 'igual' => 'igual', 'pierde' => 'PIERDE', 'pocos' => 'pocos datos'];

    private float $z;

    public function handle(MedidasDelExamen $medidas): int
    {
        // Solo lee lo guardado: con otro modelo avisa y sigue
        if ($aviso = ModeloCongelado::aviso()) {
            $this->warn($aviso);
        }

        if (! DB::table('examen_opciones')->exists()) {
            $this->error('No hay exámenes guardados. Corre primero: php artisan examen:correr');

            return self::FAILURE;
        }

        $this->z = config('examenes.errores_estandar');
        $this->topeMedia($medidas);
        $this->arbitro($medidas);
        $this->arbitroEnElDiaADia();

        return self::SUCCESS;
    }

    // Regla tope_media: por tipo y por lado, en las opciones de 65 % o más, todas las ligas juntas
    private function topeMedia(MedidasDelExamen $medidas): void
    {
        $regla = config('examenes.reglas.tope_media');
        // La regla habla de "los dos exámenes" (no tiene lista propia en la configuración)
        $examenes = ['examen_1', 'examen_2'];
        $condicion = sprintf('probabilidad >= %F AND (%s)', $regla['desde'],
            implode(' OR ', array_map(fn ($t) => "mercado LIKE '{$t}_%'", $regla['mercados'])));
        $columnas = ['tipo' => MedidasDelExamen::TIPO, 'periodo' => 'periodo'];
        $conLado = $columnas + ['lado' => MedidasDelExamen::LADO];

        // "todo" = el tipo completo; luego cada lado
        $llave = fn ($f) => "{$f['tipo']}|".($f['lado'] ?? 'todo')."|{$f['periodo']}";
        $calibracion = collect([...$medidas->medir($columnas, $condicion), ...$medidas->medir($conLado, $condicion)])->keyBy($llave);
        $normal = collect([...$medidas->contraLoNormal($columnas, $condicion), ...$medidas->contraLoNormal($conLado, $condicion)])->keyBy($llave);

        $this->info(sprintf('=== Regla "tope_media": opciones de %d %% o más, todas las ligas juntas ===', 100 * $regla['desde']));
        $this->line(sprintf('Suben de Media solo si en los dos exámenes: "dijo contra pasó" a %d puntos o menos, le ganan a lo normal '
            .'(margen de %d errores estándar que no cruza cero) y hay %d opciones o más. El estudio solo informa.',
            100 * $regla['puntos'], $this->z, config('examenes.opciones_minimas')));

        $suben = $noSuben = [];

        foreach ($regla['mercados'] as $tipo) {
            $lados = $calibracion->filter(fn ($f) => $f['tipo'] === $tipo && isset($f['lado']))->pluck('lado')->unique()->sort()->values();
            $tabla = [];

            foreach (['todo', ...$lados] as $lado) {
                $fila = [self::nombreDelLado($lado)];
                $motivos = [];

                foreach (array_keys(self::PERIODOS) as $p) {
                    $c = $calibracion["{$tipo}|{$lado}|{$p}"] ?? null;
                    $n = $normal["{$tipo}|{$lado}|{$p}"] ?? null;
                    $fila[] = $this->celda($c, $n);

                    if (in_array($p, $examenes, true)) {
                        $motivos = [...$motivos, ...$this->motivos($c, $n, $regla['puntos'], self::PERIODOS[$p])];
                    }
                }

                $fila[] = $motivos ? "no sube:\n".implode("\n", $motivos) : 'PUEDE SUBIR';
                $tabla[] = $fila;
                $nombre = self::TIPOS[$tipo].($lado === 'todo' ? ' (todo)' : ': '.self::nombreDelLado($lado));
                $motivos ? $noSuben[] = $nombre : $suben[] = $nombre;
            }

            $this->newLine();
            $this->info('--- '.self::TIPOS[$tipo].': dijo / pasó (pasó − dijo ± margen) · opciones; mejora sobre lo normal ± margen ---');
            $this->table(['Lado', ...array_values(self::PERIODOS), 'Regla'], $tabla);
        }

        $this->porGrupo($medidas, $condicion);

        $this->newLine();
        $this->info('Pueden subir de Media: '.($suben ? implode(', ', $suben) : 'ninguno').'.');
        $this->line('No suben: '.($noSuben ? implode(', ', $noSuben) : 'ninguno').'.');
    }

    // Lo mismo por grupo de ligas, solo para leerlo (la regla va con todas las ligas juntas)
    private function porGrupo(MedidasDelExamen $medidas, string $condicion): void
    {
        $columnas = ['grupo' => 'grupo', 'tipo' => MedidasDelExamen::TIPO, 'periodo' => 'periodo'];
        $llave = fn ($f) => "{$f['grupo']}|{$f['tipo']}|{$f['periodo']}";
        $calibracion = collect($medidas->medir($columnas, $condicion))->keyBy($llave);
        $normal = collect($medidas->contraLoNormal($columnas, $condicion))->keyBy($llave);
        $tabla = [];

        foreach (array_keys(config('examenes.grupos')) as $grupo) {
            foreach (array_keys(self::TIPOS) as $tipo) {
                $celdas = array_map(fn ($p) => $this->celda($calibracion["{$grupo}|{$tipo}|{$p}"] ?? null, $normal["{$grupo}|{$tipo}|{$p}"] ?? null),
                    array_keys(self::PERIODOS));

                if (array_filter($celdas, fn ($c) => $c !== '-')) {
                    $tabla[] = [GruposDelExamen::nombre($grupo), self::TIPOS[$tipo], ...$celdas];
                }
            }
        }

        $this->newLine();
        $this->info('--- Por grupo de ligas (solo para leer) ---');
        $this->table(['Grupo', 'Tipo', ...array_values(self::PERIODOS)], $tabla);
    }

    // Por qué no sube en un examen (vacío si cumple)
    private function motivos(?array $c, ?array $n, float $puntos, string $examen): array
    {
        if (! $c) {
            return ["{$examen}: sin opciones"];
        }

        $motivos = [];

        if ($c['opciones'] < config('examenes.opciones_minimas')) {
            $motivos[] = "{$examen}: pocos datos";
        }

        if (abs($c['diferencia']) > $puntos) {
            $motivos[] = sprintf('%s: descalibrado (%+.1f)', $examen, 100 * $c['diferencia']);
        }

        $veredicto = $n ? MedidasDelExamen::veredicto($n) : 'pocos';

        if ($veredicto !== 'gana') {
            $motivos[] = $veredicto === 'pocos' ? "{$examen}: pocos datos contra lo normal" : "{$examen}: {$veredicto} que lo normal";
        }

        return $motivos;
    }

    // "dijo 70.1 / pasó 69.0 (−1.1 ± 0.8) · 1,234" y "normal +0.0040 ± 0.0020 GANA"
    private function celda(?array $c, ?array $n): string
    {
        if (! $c) {
            return '-';
        }

        $texto = sprintf('%.1f / %.1f (%+.1f ± %.1f) · %s', 100 * $c['dijo'], 100 * $c['paso'], 100 * $c['diferencia'],
            100 * $this->z * $c['diferencia_se'], number_format($c['opciones']));

        if ($n) {
            $margen = $this->z * $n['mejora_se'];
            $texto .= sprintf("\nnormal %+.4f ± %s (%+.1f %%) %s", $n['mejora'], is_finite($margen) ? sprintf('%.4f', $margen) : '?',
                $n['normal_brier'] > 0 ? 100 * $n['mejora'] / $n['normal_brier'] : 0, self::VEREDICTOS[MedidasDelExamen::veredicto($n)]);
        }

        return $texto;
    }

    private static function nombreDelLado(string $lado): string
    {
        return match ($lado) {
            'todo' => 'TODO EL TIPO',
            'si' => 'ambos reciben: sí',
            'no' => 'ambos reciben: no',
            default => $lado,
        };
    }

    // Regla "arbitro": Brier de tarjetas con árbitro contra sin árbitro, en los partidos donde el árbitro cambió algo
    private function arbitro(MedidasDelExamen $medidas): void
    {
        $examenes = config('examenes.reglas.arbitro.examenes');
        $filas = collect($medidas->contraSinArbitro(['competition_id' => 'competition_id', 'periodo' => 'periodo']))
            ->keyBy(fn ($f) => "{$f['competition_id']}|{$f['periodo']}");
        $premier = Competition::where(['country' => 'England', 'name' => 'Premier League'])->value('id');

        // Partidos con tarjetas de cada liga y periodo (con o sin factor de árbitro)
        $conTarjetas = DB::table('examen_opciones')->where('variante', 'oficial')->where('mercado', 'like', 'tarjetas%')
            ->groupBy('competition_id', 'periodo')->selectRaw('competition_id, periodo, COUNT(DISTINCT fixture_id) AS partidos')
            ->get()->keyBy(fn ($f) => "{$f->competition_id}|{$f->periodo}");

        $ligas = $filas->pluck('competition_id')->unique()->sortBy(fn ($id) => $id === $premier ? 0 : $id)->values();
        $nombres = Competition::whereIn('id', $ligas)->get()->mapWithKeys(fn ($c) => [$c->id => "{$c->name} ({$c->country})"]);
        $tabla = [];

        foreach ($ligas as $liga) {
            $fila = [$nombres[$liga].($liga === $premier ? "\n(la de la regla)" : '')];

            foreach (array_keys(self::PERIODOS) as $p) {
                $f = $filas["{$liga}|{$p}"] ?? null;
                $total = $conTarjetas["{$liga}|{$p}"]->partidos ?? 0;
                $fila[] = $f ? sprintf("%.5f contra %.5f\nmejora %+.5f ± %.5f %s\n%d de %d partidos", $f['brier'], $f['sin_brier'],
                    $f['mejora'], $this->z * $f['mejora_se'], self::VEREDICTOS[MedidasDelExamen::veredicto($f)], $f['partidos'], $total) : '-';
            }

            $mejora = array_map(fn ($p) => $filas["{$liga}|{$p}"]['mejora'] ?? null, $examenes);
            $fila[] = in_array(null, $mejora, true) ? 'sin datos' : (min($mejora) > 0 ? 'mejora en los dos' : 'no mejora en los dos');
            $tabla[] = $fila;
        }

        $this->newLine();
        $this->info('=== Regla "arbitro": Brier de tarjetas con árbitro contra sin árbitro ===');
        $this->line('Solo partidos donde el árbitro cambió algo (tenía historial). Total, por equipo y "ambos reciben"; sin "quién recibe más". '
            .'Mejora = Brier sin árbitro − Brier con árbitro (positivo: el árbitro ayuda). La regla: se queda solo si mejora en los dos exámenes.');
        $this->table(['Liga', ...array_values(self::PERIODOS), 'Exámenes'], $tabla);

        if ($premier === null) {
            return;
        }

        $mejora = array_map(fn ($p) => $filas["{$premier}|{$p}"] ?? null, $examenes);

        if (in_array(null, $mejora, true)) {
            $this->warn('Premier: faltan exámenes con árbitro, no hay veredicto.');
        } elseif (min(array_column($mejora, 'mejora')) > 0) {
            $this->info('Premier: el árbitro mejora el Brier de tarjetas en los dos exámenes: SE QUEDA.');
        } else {
            $this->warn('Premier: el árbitro NO mejora el Brier de tarjetas en los dos exámenes: según la regla, NO SE QUEDA.');
        }

        $this->porMercadoDeLaPremier($medidas, $premier);
    }

    // Premier por mercado de tarjetas, solo para leer
    private function porMercadoDeLaPremier(MedidasDelExamen $medidas, int $premier): void
    {
        $filas = collect($medidas->contraSinArbitro(['competition_id' => 'competition_id', 'mercado_tarjetas' => 'mercado', 'periodo' => 'periodo']))
            ->where('competition_id', $premier)->keyBy(fn ($f) => "{$f['mercado_tarjetas']}|{$f['periodo']}");
        $nombres = ['tarjetas_total' => 'Total', 'tarjetas_local' => 'Local', 'tarjetas_visita' => 'Visita', 'tarjetas_ambos' => 'Ambos reciben'];
        $tabla = [];

        foreach ($nombres as $mercado => $nombre) {
            $tabla[] = [$nombre, ...array_map(function ($p) use ($filas, $mercado) {
                $f = $filas["{$mercado}|{$p}"] ?? null;

                return $f ? sprintf('%+.5f ± %.5f', $f['mejora'], $this->z * $f['mejora_se']) : '-';
            }, array_keys(self::PERIODOS))];
        }

        $this->line('Premier, mejora por mercado (solo para leer):');
        $this->table(['Mercado', ...array_values(self::PERIODOS)], $tabla);
    }

    // En los pronósticos guardados, ¿se conocía el árbitro? Se mira el último cálculo de cada partido hecho antes del
    // inicio (de cualquier versión): su árbitro es el que se sabía en ese momento.
    private function arbitroEnElDiaADia(): void
    {
        $pronosticos = DB::table('predictions')
            ->join('fixtures', 'fixtures.id', '=', 'predictions.fixture_id')
            ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
            ->join('competitions', 'competitions.id', '=', 'seasons.competition_id')
            ->whereColumn('predictions.updated_at', '<', 'fixtures.kickoff_at')
            ->orderBy('predictions.updated_at')
            ->get(['predictions.fixture_id', 'predictions.details', 'predictions.updated_at', 'fixtures.kickoff_at',
                'competitions.name', 'competitions.country']);

        $this->newLine();
        $this->info('=== Árbitro en los pronósticos del día a día (último cálculo antes del inicio) ===');

        if ($pronosticos->isEmpty()) {
            $this->line('Todavía no hay pronósticos guardados.');

            return;
        }

        // El último cálculo de cada partido
        $ultimos = $pronosticos->keyBy('fixture_id');
        $tabla = [];

        foreach ($ultimos->groupBy(fn ($p) => "{$p->name} ({$p->country})") as $liga => $delaLiga) {
            foreach (['jugados' => true, 'por jugar' => false] as $nombre => $jugado) {
                $grupo = $delaLiga->filter(fn ($p) => Carbon::parse($p->kickoff_at, 'UTC')->isPast() === $jugado);

                if ($grupo->isEmpty()) {
                    continue;
                }

                $tarjetas = $grupo->map(fn ($p) => json_decode($p->details, true)['conteos']['tarjetas'] ?? null)->filter();
                $tabla[] = [$liga, $nombre, $grupo->count(), $tarjetas->count(),
                    $tarjetas->filter(fn ($t) => ($t['arbitro'] ?? null) !== null)->count(),
                    $tarjetas->filter(fn ($t) => ($t['partidos_arbitro'] ?? 0) > 0)->count()];
            }
        }

        $this->line(sprintf('Pronósticos guardados desde el %s.', Carbon::parse($pronosticos->min('updated_at'), 'UTC')
            ->setTimezone(config('app.display_timezone'))->format('d/m/Y')));
        $this->table(['Liga', 'Estado', 'Partidos', 'Con tarjetas', 'Árbitro conocido', 'Con historial del árbitro'], $tabla);
        $this->line('"Por jugar": el árbitro aún puede llegar (fixtures.csv lo trae en la Premier unos días antes; '
            .'en LaLiga solo football-data.org, a veces).');
    }
}
