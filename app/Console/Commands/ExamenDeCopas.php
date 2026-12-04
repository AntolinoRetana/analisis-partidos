<?php

namespace App\Console\Commands;

use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Examen\CopasDelExamen;
use App\Futbol\Examen\MedidasDelExamen;
use App\Futbol\Examen\ModeloCongelado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 6: el modelo cruzado en las copas del examen 1 (2024/25) contra el estudio (2023/24), por tipo de
// copa, cruce entre ligas, divisiones y campo neutral; el modelo con y sin tipo de cambio; y el marcador de 90 minutos.
// Solo lee; no cambia el modelo ni guarda nada (la clasificación va en una tabla temporal).
class ExamenDeCopas extends Command
{
    protected $signature = 'examen:copas';

    protected $description = 'El modelo cruzado en las copas: estudio contra examen 1 (Fase 4; no cambia nada)';

    private const PERIODOS = ['estudio' => 'Estudio (2023/24)', 'examen_1' => 'Examen 1 (2024/25)'];

    private const TIPOS = ['nacional' => 'Copas nacionales (Europa)', 'europea' => 'Copas europeas (UEFA)', 'america' => 'Copas de América'];

    private const CRUCES = ['misma_liga' => 'Misma liga', 'mismo_pais' => 'Mismo país, otra liga', 'otro_pais' => 'Otro país'];

    private const DIVISIONES = ['igual' => 'Misma división', '1' => '1 división de diferencia', '2_o_mas' => '2 o más divisiones'];

    private const CAMBIOS = ['ninguno' => 'Misma liga (sin cambio)', 'chico' => 'Chico (menos de ×1.28)', 'medio' => 'Medio (×1.28 a ×1.65)',
        'grande' => 'Grande (×1.65 o más)'];

    private const FRANJAS = ['menos de 55', '55-65', '65-75', '75-85', '85 o más'];

    private float $z;

    public function handle(CopasDelExamen $copas, MedidasDelExamen $medidas): int
    {
        // Recalcula las copas con y sin tipo de cambio: solo con el modelo congelado
        if ($rechazo = ModeloCongelado::rechazo()) {
            $this->error($rechazo);

            return self::FAILURE;
        }

        if (! DB::table('examen_opciones')->where('grupo', 'copas')->exists()) {
            $this->error('No hay copas en el examen. Corre primero: php artisan examen:correr');

            return self::FAILURE;
        }

        FactoresDelEstudio::masMemoria();
        $this->z = config('examenes.errores_estandar');
        $this->line('Clasificando los partidos de copa…');
        $n = $copas->clasificar();
        $this->line("{$n} partidos de copa. Margen: ± {$this->z} errores estándar, agrupando por partido. "
            .'Las copas van siempre en Media o menos (tope de copas).');

        $this->tabla($medidas, 'tipo', self::TIPOS, 'Por tipo de copa');
        $this->franjas($medidas);
        $this->tabla($medidas, 'cruce', self::CRUCES, 'Por cruce: equipos de la misma liga o de ligas distintas (donde trabaja el tipo de cambio)', true);
        $this->tabla($medidas, 'division', self::DIVISIONES, 'Por diferencia de división (según el código del CSV de la liga de cada equipo)', true);
        $this->tabla($medidas, 'cambio', self::CAMBIOS, 'Por tamaño del tipo de cambio entre las dos ligas', true);
        $sinCambio = $this->conYSinTipoDeCambio($copas);
        $this->neutrales($medidas);
        $this->noventaMinutos($copas);
        $this->conclusion($medidas, $sinCambio);

        DB::statement('DROP TABLE IF EXISTS '.CopasDelExamen::TABLA);

        return self::SUCCESS;
    }

    // Columna de la clasificación para agrupar las opciones
    private static function clase(string $columna): string
    {
        return '(SELECT k.'.$columna.' FROM '.CopasDelExamen::TABLA.' k WHERE k.fixture_id = examen_opciones.fixture_id)';
    }

    // Acierto del favorito, Brier 1X2, dijo/pasó de 55 %+ y contra lo normal, por clase y periodo.
    // Con $fuerte: lo que dijo y pasó con la victoria del equipo de la liga más fuerte.
    private function tabla(MedidasDelExamen $medidas, string $columna, array $clases, string $titulo, bool $fuerte = false): void
    {
        $c = ['clase' => self::clase($columna), 'periodo' => 'periodo'];
        $llave = fn ($f) => "{$f['clase']}|{$f['periodo']}";
        $acierto = $medidas->aciertoDelFavorito(self::clase($columna));
        $brier = collect($medidas->medir($c, "grupo = 'copas' AND mercado = '1x2'"))->keyBy($llave);
        $media = collect($medidas->medir($c, "grupo = 'copas' AND probabilidad >= 0.55"))->keyBy($llave);
        $normal = collect($medidas->contraLoNormal($c, "grupo = 'copas'"))->keyBy($llave);
        $fuertes = $fuerte ? collect($medidas->medir($c, "grupo = 'copas' AND mercado = '1x2' AND opcion = ".self::clase('fuerte')))->keyBy($llave) : collect();
        $tabla = [];

        foreach ($clases as $clase => $nombre) {
            foreach (self::PERIODOS as $periodo => $nombreDelPeriodo) {
                $k = "{$clase}|{$periodo}";

                if (! isset($acierto[$k])) {
                    continue;
                }

                [$partidos, $a, $se] = $acierto[$k];
                $b = $brier[$k];
                $fila = [$nombre, $nombreDelPeriodo, $partidos,
                    sprintf('%.1f %% ± %.1f', 100 * $a, 100 * $this->z * $se),
                    sprintf('%.3f ± %.3f', 3 * $b['brier'], 3 * $this->z * $b['brier_se']),
                    $this->dijoPaso($media[$k] ?? null),
                    $this->mejora($normal[$k] ?? null),
                ];

                if ($fuerte) {
                    $fila[] = $this->dijoPaso($fuertes[$k] ?? null);
                }

                $tabla[] = $fila;
            }
        }

        $this->newLine();
        $this->info("=== {$titulo} ===");
        $this->table(['Clase', 'Periodo', 'Partidos', 'Acierto del favorito', 'Brier 1X2', 'Opciones 55 %+ (Media): dijo / pasó',
            'Contra lo normal', ...($fuerte ? ['Gana el de la liga más fuerte: dijo / pasó'] : [])], $tabla);
    }

    // "Dijo contra pasó" por franja (todas Media o menos por el tope de copas) en cada tipo de copa
    private function franjas(MedidasDelExamen $medidas): void
    {
        $filas = collect($medidas->medir(['tipo' => self::clase('tipo'), 'franja' => MedidasDelExamen::FRANJA, 'periodo' => 'periodo'], "grupo = 'copas'"))
            ->keyBy(fn ($f) => "{$f['tipo']}|{$f['franja']}|{$f['periodo']}");
        $tabla = [];

        foreach (self::TIPOS as $tipo => $nombre) {
            foreach (self::FRANJAS as $franja) {
                $fila = [$nombre, $franja === 'menos de 55' ? 'menos de 55 (Baja)' : "{$franja} (Media)"];

                foreach (array_keys(self::PERIODOS) as $periodo) {
                    $fila[] = $this->dijoPaso($filas["{$tipo}|{$franja}|{$periodo}"] ?? null);
                }

                $tabla[] = $fila;
            }
        }

        $this->newLine();
        $this->info('=== Dijo contra pasó por franja y nivel (todas las opciones de goles de las copas) ===');
        $this->table(['Tipo de copa', 'Franja', ...array_values(self::PERIODOS)], $tabla);
    }

    // Examen 1: el mismo modelo sin tipo de cambio (todas las ligas valen lo mismo) en los mismos partidos
    private function conYSinTipoDeCambio(CopasDelExamen $copas): array
    {
        $this->line('Calculando el examen 1 con y sin tipo de cambio (~1-2 minutos)…');
        [$partidos, $mayor] = $copas->conYSinTipoDeCambio();
        $brier = fn ($p, $paso) => array_sum(array_map(fn ($o) => ($p[$o] - $paso[$o]) ** 2, array_keys($paso)));
        $acierto = fn ($p, $paso) => $paso[array_search(max($p), $p)];
        $tabla = [];
        $resultado = [];

        foreach (['ligas_distintas' => 'Ligas distintas', 'misma_liga' => 'Misma liga', null => 'Todos'] as $cruce => $nombre) {
            $lista = array_filter($partidos, fn ($x) => ! $cruce || $x['cruce'] === $cruce);

            if (! $lista) {
                continue;
            }

            $bCon = array_map(fn ($x) => $brier($x['con'], $x['paso']), $lista);
            $bSin = array_map(fn ($x) => $brier($x['sin'], $x['paso']), $lista);
            [$aFavor, $se] = self::promedio(array_map(fn ($a, $b) => $b - $a, $bCon, $bSin));
            [$aCon] = self::promedio(array_map(fn ($x) => $acierto($x['con'], $x['paso']), $lista));
            [$aSin] = self::promedio(array_map(fn ($x) => $acierto($x['sin'], $x['paso']), $lista));
            $resultado[$cruce ?: 'todos'] = [$aFavor, $se];

            $tabla[] = [$nombre, count($lista), sprintf('%.1f %% / %.1f %%', 100 * $aCon, 100 * $aSin),
                sprintf('%.3f / %.3f', array_sum($bCon) / count($bCon), array_sum($bSin) / count($bSin)),
                sprintf('%+.4f ± %.4f %s', $aFavor, $this->z * $se, $this->veredicto($aFavor, $se, 'CON CAMBIO MEJOR', 'SIN CAMBIO MEJOR'))];
        }

        // Partidos de ligas distintas por tamaño del cambio
        foreach (['chico', 'medio', 'grande'] as $tamano) {
            $lista = array_filter($partidos, fn ($x) => $x['cruce'] === 'ligas_distintas' && CopasDelExamen::tamanoDelCambio($x['diferencia']) === $tamano);

            if ($lista) {
                [$aFavor, $se] = self::promedio(array_map(fn ($x) => $brier($x['sin'], $x['paso']) - $brier($x['con'], $x['paso']), $lista));
                $tabla[] = ['  cambio '.$tamano, count($lista), '', '', sprintf('%+.4f ± %.4f %s', $aFavor, $this->z * $se,
                    $this->veredicto($aFavor, $se, 'CON CAMBIO MEJOR', 'SIN CAMBIO MEJOR'))];
            }
        }

        $this->newLine();
        $this->info('=== Examen 1: el modelo con tipo de cambio contra el mismo modelo sin él (todas las ligas valen lo mismo) ===');
        $this->table(['Partidos', 'Cuántos', 'Acierto del favorito: con / sin', 'Brier 1X2: con / sin', 'A favor del tipo de cambio'], $tabla);
        $this->line(sprintf('Comprobación: el 1X2 recalculado "con" difiere de lo guardado en %.6f como máximo.', $mayor));

        return $resultado;
    }

    private function neutrales(MedidasDelExamen $medidas): void
    {
        $this->tabla($medidas, 'neutral', ['si' => 'Campo neutral', 'no' => 'Con localía'], 'Campo neutral contra partidos con localía');

        $lista = DB::table(CopasDelExamen::TABLA.' AS k')
            ->join('fixtures AS f', 'f.id', '=', 'k.fixture_id')
            ->join('seasons AS s', 's.id', '=', 'f.season_id')
            ->join('competitions AS c', 'c.id', '=', 's.competition_id')
            ->join('teams AS l', 'l.id', '=', 'f.home_team_id')
            ->join('teams AS v', 'v.id', '=', 'f.away_team_id')
            ->where('k.neutral', 'si')->orderBy('f.kickoff_at')
            ->get(['f.id', 'f.kickoff_at', 'c.name AS copa', 'c.country', 'k.ronda', 'l.name AS local', 'v.name AS visita',
                'f.home_goals', 'f.away_goals', 'f.status']);
        $probabilidades = DB::table('examen_opciones')->whereIn('fixture_id', $lista->pluck('id'))->where('mercado', '1x2')
            ->get()->groupBy('fixture_id');

        $this->newLine();
        $this->info('=== Partidos en campo neutral (finales, supercopas, Copa Argentina, semifinales de la FA Cup) ===');
        $this->table(['Fecha', 'Copa', 'Ronda', 'Partido', '1 / X / 2', '90 min', 'Final'], $lista->map(function ($f) use ($probabilidades) {
            $p = $probabilidades[$f->id]->pluck('probabilidad', 'opcion');

            return [substr($f->kickoff_at, 0, 10), $f->country === 'World' ? $f->copa : "{$f->copa} ({$f->country})", $f->ronda,
                "{$f->local} - {$f->visita}", sprintf('%.0f / %.0f / %.0f', 100 * $p['local'], 100 * $p['empate'], 100 * $p['visita']),
                "{$f->home_goals}-{$f->away_goals}", $f->status];
        })->all());
    }

    private function noventaMinutos(CopasDelExamen $copas): void
    {
        [$revisados, $iguales, $prorroga, $distintos, $corregidos] = $copas->marcadorDe90Minutos();
        $total = DB::table(CopasDelExamen::TABLA)->count();

        // Con prórroga o penales y sin empate a los 90: solo puede ser la vuelta de una eliminatoria a dos partidos
        $sinEmpate = DB::table(CopasDelExamen::TABLA.' AS k')->join('fixtures AS f', 'f.id', '=', 'k.fixture_id')
            ->whereIn('f.status', ['AET', 'PEN'])->whereColumn('f.home_goals', '!=', 'f.away_goals')
            ->get(['f.id', 'f.season_id', 'f.home_team_id', 'f.away_team_id', 'f.kickoff_at']);
        $sinIda = $sinEmpate->filter(fn ($f) => ! DB::table('fixtures')->where(['season_id' => $f->season_id,
            'home_team_id' => $f->away_team_id, 'away_team_id' => $f->home_team_id])->where('kickoff_at', '<', $f->kickoff_at)->exists());
        $alargue = DB::table(CopasDelExamen::TABLA.' AS k')->join('fixtures AS f', 'f.id', '=', 'k.fixture_id')
            ->whereIn('f.status', ['AET', 'PEN'])->count();

        $this->newLine();
        $this->info('=== Marcador de 90 minutos (sin prórroga ni penales) ===');
        $this->line("Contra la respuesta original de API-Football: {$revisados} de {$total} partidos revisados, {$iguales} iguales al "
            ."marcador de 90 minutos (\"fulltime\"), {$prorroga} de ellos con prórroga"
            .($corregidos ? "; {$corregidos} corregido(s) a mano porque la API se equivoca (fuentes.correcciones_api_football)" : '')
            .'.'.($distintos ? ' DISTINTOS: '.count($distintos) : ' Ninguno distinto.'));

        foreach (array_slice($distintos, 0, 10) as [$id, $guardado, $api]) {
            $this->warn("  Partido {$id}: guardado {$guardado}, API {$api}.");
        }

        $this->line("Con prórroga o penales: {$alargue}. Sin empate a los 90: {$sinEmpate->count()}, "
            .($sinIda->isEmpty() ? 'todos son la vuelta de una eliminatoria a dos partidos (correcto).' : "{$sinIda->count()} SIN IDA: revisar (ids ".$sinIda->pluck('id')->join(', ').').'));
    }

    // Respuesta clara: ¿funciona el tipo de cambio?
    private function conclusion(MedidasDelExamen $medidas, array $sinCambio): void
    {
        $c = ['cruce' => 'CASE WHEN '.self::clase('cruce')." = 'misma_liga' THEN 'misma' ELSE 'distintas' END", 'periodo' => 'periodo'];
        $llave = fn ($f) => "{$f['cruce']}|{$f['periodo']}";
        $brier = collect($medidas->medir($c, "grupo = 'copas' AND mercado = '1x2'"))->keyBy($llave);
        $fuerte = collect($medidas->medir($c, "grupo = 'copas' AND mercado = '1x2' AND opcion = ".self::clase('fuerte')))->keyBy($llave);

        $this->newLine();
        $this->info('=== Conclusión: ¿funciona el tipo de cambio entre ligas? ===');

        foreach (self::PERIODOS as $periodo => $nombre) {
            $m = $brier["misma|{$periodo}"] ?? null;
            $d = $brier["distintas|{$periodo}"] ?? null;
            $f = $fuerte["distintas|{$periodo}"] ?? null;

            if (! $m || ! $d || ! $f) {
                continue;
            }

            $dif = 3 * ($d['brier'] - $m['brier']);
            $margen = 3 * $this->z * sqrt($d['brier_se'] ** 2 + $m['brier_se'] ** 2);
            $calibrado = abs($f['diferencia']) <= $this->z * $f['diferencia_se'];

            $this->line(sprintf('%s: Brier 1X2 ligas distintas %.3f contra misma liga %.3f (%+.3f ± %.3f: %s). '
                .'Gana el de la liga más fuerte: dijo %.1f %%, pasó %.1f %% (%+.1f ± %.1f: %s).',
                $nombre, 3 * $d['brier'], 3 * $m['brier'], $dif, $margen,
                $dif - $margen > 0 ? 'SE EQUIVOCA MÁS en los cruces' : ($dif + $margen < 0 ? 'se equivoca menos en los cruces' : 'no se equivoca más en los cruces'),
                100 * $f['dijo'], 100 * $f['paso'], 100 * $f['diferencia'], 100 * $this->z * $f['diferencia_se'],
                $calibrado ? 'tipo de cambio bien medido' : ($f['diferencia'] > 0 ? 'el tipo de cambio se queda CORTO' : 'el tipo de cambio se PASA')));
        }

        if (isset($sinCambio['ligas_distintas'])) {
            [$aFavor, $se] = $sinCambio['ligas_distintas'];
            $this->line(sprintf('Examen 1, ligas distintas: con tipo de cambio el Brier 1X2 mejora %+.4f ± %.4f respecto de no usarlo: %s.',
                $aFavor, $this->z * $se, $this->veredicto($aFavor, $se, 'el tipo de cambio AYUDA', 'el tipo de cambio EMPEORA el pronóstico')));
        }
    }

    private function dijoPaso(?array $f): string
    {
        return $f ? sprintf('%.1f / %.1f (%+.1f ± %.1f) · %s', 100 * $f['dijo'], 100 * $f['paso'], 100 * $f['diferencia'],
            100 * $this->z * $f['diferencia_se'], number_format($f['opciones'])) : '-';
    }

    private function mejora(?array $f): string
    {
        return $f ? sprintf('%+.4f ± %.4f %s', $f['mejora'], $this->z * $f['mejora_se'],
            ['gana' => 'GANA', 'igual' => 'igual', 'pierde' => 'PIERDE', 'pocos' => 'pocos datos'][MedidasDelExamen::veredicto($f)]) : '-';
    }

    private function veredicto(float $aFavor, float $se, string $si, string $no): string
    {
        $margen = $this->z * $se;

        return match (true) {
            is_nan($margen) => 'igual',
            $aFavor - $margen > 0 => $si,
            $aFavor + $margen < 0 => $no,
            default => 'igual',
        };
    }

    // [promedio, error estándar] de un valor por partido
    private static function promedio(array $valores): array
    {
        $n = count($valores);
        $media = $n ? array_sum($valores) / $n : NAN;
        $varianza = $n > 1 ? array_sum(array_map(fn ($v) => ($v - $media) ** 2, $valores)) / ($n - 1) : NAN;

        return [$media, sqrt($varianza / max(1, $n))];
    }
}
