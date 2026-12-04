<?php

namespace App\Console\Commands;

use App\Futbol\Calibracion\ControlDeConfianza;
use App\Futbol\Calibracion\MedidasDeConfianza as Medidas;
use App\Futbol\Confianza\Nivel;
use App\Models\Competition;
use Illuminate\Console\Command;

class ControlarConfianza extends Command
{
    protected $signature = 'confianza:control';

    protected $description = 'Revisa la escala de confianza con las temporadas de estudio (no cambia nada ni gasta consultas)';

    private const VERSIONES = ['A' => 'A: prob. y topes (actual)', 'B' => 'B: con señales', 'C' => 'C: señales si 2+ en contra'];

    private const GRUPOS = ['1X2 y doble oportunidad', 'Goles totales', 'Goles por equipo', 'Ambos marcan', 'Remates', 'Córners y tarjetas'];

    // Partidos de una jornada de LaLiga o Premier (los CSV no traen el número de jornada)
    private const POR_JORNADA = 10;

    public function handle(ControlDeConfianza $control): int
    {
        ini_set('memory_limit', '1G');
        $this->line('Solo temporadas de estudio ('.implode(' y ', array_map(fn ($a) => "{$a}/".($a + 1 - 2000), config('modelo.estudio'))).'). '
            .'Opciones con 55 % o más; sin goleador.');

        $conCsv = collect(config('ligas.nucleo'))->pluck('csv')->filter()->reject(fn ($c) => str_starts_with($c, 'new/'))->all();
        $ligas = Competition::where('type', 'liga')->whereIn('csv_code', $conCsv)->orderBy('id')->get();
        $secciones = ['ajuste' => ['Ligas de ajuste', $ligas->where('calibration', true)], 'control' => ['Ligas de control', $ligas->where('calibration', false)]];
        $filas = $partidos = $porLiga = [];

        foreach ($secciones as $s => [$titulo, $suyas]) {
            $filas[$s] = [];
            $partidos[$s] = 0;

            foreach ($suyas as $liga) {
                $this->line("Revisando {$liga->name}...");
                $porLiga[$s][$liga->name] = $control->liga($liga, function (array $f) use (&$filas, $s) {
                    $filas[$s][] = $f;
                });
                $partidos[$s] += $porLiga[$s][$liga->name];
            }
        }

        $this->line('Revisando las copas...');
        $filas['copas'] = [];
        $partidos['copas'] = $control->copas(function (array $f) use (&$filas) {
            $filas['copas'][] = $f;
        });
        $secciones['copas'] = ['Copas (modelo cruzado, solo goles)', collect()];

        foreach ($secciones as $s => [$titulo, $suyas]) {
            if ($filas[$s] === []) {
                continue;
            }

            $this->newLine();
            $nombres = $suyas->isEmpty() ? '' : ': '.$suyas->pluck('name')->join(', ');
            $this->info("=== {$titulo}{$nombres} · {$partidos[$s]} partidos ===");
            $this->porNivel($filas[$s]);
            $this->porBanda($filas[$s]);
            $this->porGrupo($filas[$s]);
            $this->efecto($filas[$s]);
        }

        $this->brier($filas['ajuste'], $filas['control']);
        $this->jornadas($porLiga['ajuste'] ?? [], $filas['ajuste']);

        return self::SUCCESS;
    }

    // De Alta a Baja
    private function niveles(): array
    {
        return array_reverse(Nivel::cases());
    }

    private function nombre(Nivel $n): string
    {
        return ['alta' => 'Alta', 'media_alta' => 'Media-alta', 'media' => 'Media', 'baja' => 'Baja'][$n->value];
    }

    private function pct(float $x): string
    {
        return sprintf('%.1f', $x * 100);
    }

    private function celda(array $filas, bool $conBrier = false): string
    {
        $r = Medidas::resumen($filas);

        return $r === null ? '-' : "{$this->pct($r['dijo'])}→{$this->pct($r['paso'])} (n={$r['n']})".($conBrier ? sprintf(' B=%.3f', $r['brier']) : '');
    }

    private function de(array $filas, string $version, Nivel $n): array
    {
        return array_filter($filas, fn (array $f) => $f[$version] === $n->orden());
    }

    private function porNivel(array $filas): void
    {
        $this->line('Por nivel (dijo = probabilidad media del modelo; pasó = lo que ocurrió):');
        $tabla = [];

        foreach (self::VERSIONES as $v => $version) {
            foreach ($this->niveles() as $n) {
                if ($r = Medidas::resumen($this->de($filas, $v, $n))) {
                    $tabla[] = [$version, $this->nombre($n), $r['n'], $this->pct($r['dijo']), $this->pct($r['paso']),
                        sprintf('%+.1f', ($r['paso'] - $r['dijo']) * 100), sprintf('%.4f', $r['brier'])];
                }
            }
        }

        $this->table(['Versión', 'Nivel', 'Casos', 'Dijo', 'Pasó', 'Pasó − dijo', 'Brier'], $tabla);
    }

    private function porBanda(array $filas): void
    {
        $this->line('Probabilidades parecidas (dijo→pasó):');
        $tabla = [];

        foreach (Medidas::NOMBRES_DE_BANDA as $i => $banda) {
            $enBanda = array_filter($filas, fn (array $f) => Medidas::banda($f['p']) === $i);

            foreach (self::VERSIONES as $v => $version) {
                $tabla[] = [$banda, $version, ...array_map(fn (Nivel $n) => $this->celda($this->de($enBanda, $v, $n)), $this->niveles())];
            }
        }

        $this->table(['Banda', 'Versión', ...array_map($this->nombre(...), $this->niveles())], $tabla);
    }

    private function porGrupo(array $filas): void
    {
        $this->line('Por grupo de mercado (dijo→pasó, B = Brier):');
        $tabla = [];

        foreach (self::GRUPOS as $grupo) {
            $suyas = array_filter($filas, fn (array $f) => $f['grupo'] === $grupo);

            if ($suyas === []) {
                continue;
            }

            foreach (self::VERSIONES as $v => $version) {
                $tabla[] = [$grupo, $v, ...array_map(fn (Nivel $n) => $this->celda($this->de($suyas, $v, $n), true), $this->niveles())];
            }
        }

        $this->table(['Grupo', 'Ver.', ...array_map($this->nombre(...), $this->niveles())], $tabla);
    }

    private function efecto(array $filas): void
    {
        $this->line('Lo que bajan las señales contra lo que dejan igual, a probabilidad parecida (puntos de "pasó − dijo"; negativo = avisan bien):');
        $tabla = [];

        foreach (['Todos', ...self::GRUPOS] as $grupo) {
            $suyas = $grupo === 'Todos' ? $filas : array_filter($filas, fn (array $f) => $f['grupo'] === $grupo);

            foreach (['B', 'C'] as $v) {
                if ($suyas !== [] && $e = Medidas::efectoDeBajar($suyas, $v)) {
                    $tabla[] = [$grupo, $v, $e['bajadas'], $e['sin_bajar'], sprintf('%+.1f ± %.1f', $e['diferencia'] * 100, $e['margen'] * 100),
                        abs($e['diferencia']) <= $e['margen'] ? 'no se distingue del azar' : ($e['diferencia'] < 0 ? 'avisan bien' : 'AL REVÉS')];
                }
            }
        }

        $this->table(['Grupo', 'Ver.', 'Bajadas', 'Sin bajar', 'Diferencia', 'Veredicto'], $tabla);
    }

    private function brier(array $ajuste, array $control): void
    {
        if ($ajuste === [] || $control === []) {
            return;
        }

        $this->newLine();
        $this->info('=== ¿Saber el nivel mejora el pronóstico? (Brier; más bajo es mejor) ===');
        $this->line('La corrección de cada casilla se aprende en unas ligas y se prueba en las otras.');
        $tabla = [];

        foreach (['Aprende en ajuste, prueba en control' => [$ajuste, $control], 'Aprende en control, prueba en ajuste' => [$control, $ajuste]] as $titulo => [$aprender, $probar]) {
            $r = Medidas::brierConNivel($aprender, $probar, array_keys(self::VERSIONES));
            $tabla[] = [$titulo, 'sin nivel', sprintf('%.5f', $r['sin_nivel']), '-'];

            foreach (self::VERSIONES as $v => $version) {
                $tabla[] = [$titulo, $version, sprintf('%.5f', $r[$v][0]), sprintf('%+.5f ± %.5f', $r[$v][1], $r[$v][2])];
            }
        }

        $this->table(['Prueba', 'Versión', 'Brier', 'Contra "sin nivel"'], $tabla);
    }

    private function jornadas(array $ligas, array $filas): void
    {
        if ($ligas === []) {
            return;
        }

        $this->newLine();
        $this->info('=== Promedio por jornada (10 partidos), sin córners ni tarjetas ===');
        $alta = Nivel::Alta->orden();
        $mediaAlta = Nivel::MediaAlta->orden();
        $tabla = [];

        foreach (['con remates' => ['Córners y tarjetas'], 'sin remates' => ['Córners y tarjetas', 'Remates']] as $cuales => $fuera) {
            foreach ($ligas as $liga => $partidos) {
                $suyas = array_filter($filas, fn (array $f) => $f['liga'] === $liga && ! in_array($f['grupo'], $fuera, true));
                $jornadas = $partidos / self::POR_JORNADA;

                foreach (self::VERSIONES as $v => $version) {
                    $opciones = fn (int $nivel) => count(array_filter($suyas, fn (array $f) => $f[$v] === $nivel));
                    $conAlguna = fn (int $desde) => count(array_unique(array_column(array_filter($suyas, fn (array $f) => $f[$v] >= $desde), 'partido')));
                    $tabla[] = [$cuales, $liga, $version,
                        sprintf('%.1f', $opciones($alta) / $jornadas), sprintf('%.1f', $opciones($mediaAlta) / $jornadas),
                        sprintf('%.1f', $conAlguna($alta) / $jornadas), sprintf('%.1f', $conAlguna($mediaAlta) / $jornadas)];
                }
            }
        }

        $this->table(['Mercados', 'Liga', 'Versión', 'Opciones Alta', 'Opciones Media-alta', 'Partidos con alguna Alta', 'Partidos con Alta o Media-alta'], $tabla);
    }
}
