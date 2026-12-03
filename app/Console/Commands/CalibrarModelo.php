<?php

namespace App\Console\Commands;

use App\Futbol\Conteos\BinomialNegativa;
use App\Futbol\Conteos\FactorDeArbitro;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Futbol\Fuerza\Calibrador;
use App\Futbol\Fuerza\HistorialDeLiga;
use App\Futbol\Fuerza\Parametros;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Models\Competition;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CalibrarModelo extends Command
{
    protected $signature = 'modelo:calibrar {--dato=goles : goles, corners, tarjetas, remates o remates_a_puerta}';

    protected $description = 'Busca los mejores parámetros con las temporadas de estudio (no gasta consultas)';

    // Valores que se prueban para cada parámetro
    private const OPCIONES = [
        'vidaMedia' => [60, 90, 120, 180, 240, 365, 540, 730],
        'refuerzo' => [1.0, 1.25, 1.5, 2.0, 3.0],
        'acercar' => [1.0, 2.0, 4.0, 6.0, 8.0, 12.0, 20.0],
        'ascendido' => [0.0, 0.1, 0.2, 0.3, 0.4],
    ];

    private const OPCIONES_CONTEO = [
        'vidaMedia' => [120, 240, 365, 540, 730],
        'acercar' => [4.0, 8.0, 12.0, 20.0, 40.0, 60.0, 100.0, 160.0],
        'ascendido' => [0.0, 0.1, 0.2, 0.3],
    ];

    // null = Poisson (sin variación extra)
    private const DISPERSIONES = [2.0, 3.0, 4.0, 5.0, 6.0, 8.0, 10.0, 13.0, 16.0, 20.0, 30.0, 50.0, 100.0, null];

    private const ARBITRO_ACERCAR = [0.0, 5.0, 10.0, 20.0, 40.0, 80.0];

    private array $probados = [];

    public function handle(Calibrador $calibrador, HistorialDeLiga $historial): int
    {
        $dato = $this->option('dato');

        if ($dato !== 'goles' && ! config("modelo.conteos.{$dato}")) {
            $this->error("Dato desconocido: {$dato}");

            return self::FAILURE;
        }

        $limite = Carbon::parse(config('modelo.examenes_desde'), 'UTC');
        $estudio = config('modelo.estudio');

        $ligas = Competition::where('active', true)->where('type', 'liga')->get()
            ->mapWithKeys(fn ($c) => [$c->name => $historial->partidos($c, $limite)])
            ->filter()
            ->all();

        $this->info('Partidos leídos (todos anteriores al '.$limite->toDateString().'): '
            .collect($ligas)->map(fn ($x, $n) => "{$n} ".count($x))->join(', '));

        $conteo = $dato !== 'goles';
        $opciones = $conteo ? self::OPCIONES_CONTEO : self::OPCIONES;
        $actual = Parametros::desdeConfig($dato)->con(['refuerzo' => 1.0, 'rho' => 0.0]);
        $mejor = $this->probar($calibrador, $ligas, $actual, $estudio, $dato);

        // Búsqueda por turnos: se mueve un parámetro a la vez, dos vueltas
        for ($vuelta = 1; $vuelta <= 2; $vuelta++) {
            foreach ($opciones as $nombre => $valores) {
                foreach ($valores as $valor) {
                    $prueba = $this->probar($calibrador, $ligas, $mejor['parametros']->con([$nombre => $valor]), $estudio, $dato);

                    if ($prueba['puntaje'] > $mejor['puntaje']) {
                        $mejor = $prueba;
                    }
                }

                $this->line(sprintf('Vuelta %d, %-9s → %s', $vuelta, $nombre, $this->describir($mejor)));
            }
        }

        $conteo ? $this->resumenDeConteo($calibrador, $ligas, $estudio, $dato, $mejor) : $this->resumen($calibrador, $ligas, $estudio, $mejor);

        return self::SUCCESS;
    }

    private function probar(Calibrador $calibrador, array $ligas, Parametros $p, array $estudio, string $dato): array
    {
        $clave = json_encode([$p->vidaMedia, $p->refuerzo, $p->acercar, $p->ascendido]);

        if (! isset($this->probados[$clave])) {
            $todos = array_merge(...array_values($calibrador->pronosticar($ligas, $p, $estudio, $dato)));

            if ($dato === 'goles') {
                $puntajes = Calibrador::puntajes($todos, array_map(fn ($i) => round($i / 100, 2), range(-20, 10)));
                $rho = array_keys($puntajes, max($puntajes))[0];
                $this->probados[$clave] = ['parametros' => $p->con(['rho' => (float) $rho]), 'puntaje' => $puntajes[$rho], 'dispersion' => null];
            } else {
                $puntajes = Calibrador::puntajesDeConteo($todos, self::DISPERSIONES);
                $d = array_keys($puntajes, max($puntajes))[0];
                $this->probados[$clave] = ['parametros' => $p, 'puntaje' => $puntajes[$d], 'dispersion' => $d === 'poisson' ? null : (float) $d];
            }
        }

        return $this->probados[$clave];
    }

    private function describir(array $r): string
    {
        $p = $r['parametros'];
        $extra = $this->option('dato') === 'goles'
            ? sprintf('refuerzo ×%.2f, rho %.2f', $p->refuerzo, $p->rho)
            : 'dispersión '.($r['dispersion'] ?? 'Poisson');

        return sprintf('vida media %d días, acercar %.0f, ascendido %.1f, %s | %.3f%%',
            $p->vidaMedia, $p->acercar, $p->ascendido, $extra, exp($r['puntaje']) * 100);
    }

    private function resumen(Calibrador $calibrador, array $ligas, array $estudio, array $mejor): void
    {
        $p = $mejor['parametros'];
        $porLiga = $calibrador->pronosticar($ligas, $p, $estudio);
        $filas = [];

        foreach ($porLiga + ['Total' => array_merge(...array_values($porLiga))] as $nombre => $lista) {
            $filas[] = [$nombre, count($lista), ...$this->medidas($lista, $p->rho)];
        }

        $base = $this->sinEquipos($porLiga);
        $filas[] = ['Sin equipos (referencia)', count($base), ...$this->medidas($base, 0.0)];

        $this->newLine();
        $this->info('Mejor combinación: '.$this->describir($mejor));
        $this->table(['Liga', 'Partidos', 'Prob. media del marcador real', 'Acierto del favorito 1X2', 'Brier 1X2 (menor es mejor)'], $filas);
        $this->line(sprintf("Para config/modelo.php: 'vida_media' => %d, 'refuerzo' => %s, 'acercar' => %s, 'ascendido' => %s, 'rho' => %s",
            $p->vidaMedia, $p->refuerzo, $p->acercar, $p->ascendido, $p->rho));
    }

    private function resumenDeConteo(Calibrador $calibrador, array $ligas, array $estudio, string $dato, array $mejor): void
    {
        $p = $mejor['parametros'];
        $d = $mejor['dispersion'];
        $porLiga = $calibrador->pronosticar($ligas, $p, $estudio, $dato);
        $lineas = config("modelo.lineas.{$dato}.total");
        $filas = [];

        foreach ($porLiga + ['Total' => array_merge(...array_values($porLiga))] as $nombre => $lista) {
            $filas[] = [$nombre, count($lista), ...$this->medidasDeConteo($lista, $d, $lineas)];
        }

        $base = $this->sinEquipos($porLiga);
        $filas[] = ['Sin equipos (referencia)', count($base), ...$this->medidasDeConteo($base, $d, $lineas)];

        $this->newLine();
        $this->info('Mejor combinación: '.$this->describir($mejor));
        $this->table(['Liga', 'Partidos', 'Prob. media del valor real (por equipo)', 'Error medio del total', 'Brier más/menos (líneas '.implode(', ', $lineas).')'], $filas);
        $this->line(sprintf("Para config/modelo.php ('%s'): 'vida_media' => %d, 'acercar' => %s, 'ascendido' => %s, 'dispersion' => %s",
            $dato, $p->vidaMedia, $p->acercar, $p->ascendido, $d ?? 'null'));

        if ($dato === 'tarjetas') {
            $this->arbitro($porLiga, $ligas, $d);
        }
    }

    // ¿Ayuda el historial del árbitro? Solo hay árbitros en algunas ligas.
    private function arbitro(array $porLiga, array $ligas, ?float $dispersion): void
    {
        $filas = [];

        foreach (self::ARBITRO_ACERCAR as $acercar) {
            $suma = 0.0;
            $n = 0;

            foreach ($porLiga as $nombre => $lista) {
                foreach ($lista as [$l, $v, $rl, $rv, $partido]) {
                    if ($partido->arbitro === null) {
                        continue;
                    }

                    $factor = $acercar > 0
                        ? FactorDeArbitro::calcular($ligas[$nombre], $partido->arbitro, intdiv($partido->fecha, 86400) * 86400, $acercar)['factor']
                        : 1.0;
                    $suma += BinomialNegativa::logProbabilidad($l * $factor, $dispersion, (int) $rl)
                        + BinomialNegativa::logProbabilidad($v * $factor, $dispersion, (int) $rv);
                    $n += 2;
                }
            }

            $filas[] = [$acercar > 0 ? $acercar : 'sin árbitro', $n / 2, $n ? sprintf('%.3f%%', exp($suma / $n) * 100) : '-'];
        }

        $this->newLine();
        $this->info('Árbitro (solo partidos con árbitro conocido)');
        $this->table(['Acercar (partidos imaginarios)', 'Partidos', 'Prob. media del valor real'], $filas);
    }

    // Referencia que no conoce a los equipos: promedio de local y de visita de la liga
    private function sinEquipos(array $porLiga): array
    {
        return array_merge(...array_values(array_map(function (array $lista) {
            $mediaL = array_sum(array_column($lista, 2)) / count($lista);
            $mediaV = array_sum(array_column($lista, 3)) / count($lista);

            return array_map(fn ($x) => [$mediaL, $mediaV, $x[2], $x[3]], $lista);
        }, $porLiga)));
    }

    private function medidas(array $lista, float $rho): array
    {
        $log = $aciertos = $brier = 0.0;

        foreach ($lista as [$l, $v, $gl, $gv]) {
            $log += Calibrador::logProbabilidad($l, $v, $gl, $gv, $rho);
            $m = new MercadosDeGoles(new MatrizDeMarcadores($l, $v, $rho));
            $prob = [$m->local(), $m->empate(), $m->visita()];
            $real = [1 => 0, 0 => 1, -1 => 2][$gl <=> $gv];
            $aciertos += array_keys($prob, max($prob))[0] === $real ? 1 : 0;

            foreach ($prob as $i => $q) {
                $brier += ($q - ($i === $real ? 1 : 0)) ** 2;
            }
        }

        $n = count($lista);

        return [sprintf('%.2f%%', exp($log / $n) * 100), sprintf('%.1f%%', $aciertos / $n * 100), sprintf('%.4f', $brier / $n)];
    }

    private function medidasDeConteo(array $lista, ?float $d, array $lineas): array
    {
        $log = $error = $brier = 0.0;

        foreach ($lista as [$l, $v, $rl, $rv]) {
            $log += BinomialNegativa::logProbabilidad($l, $d, (int) $rl) + BinomialNegativa::logProbabilidad($v, $d, (int) $rv);
            $error += abs($l + $v - $rl - $rv);
            $m = new MercadosDeConteo($l, $v, $d);

            foreach ($lineas as $linea) {
                $brier += ($m->totalMasDe($linea) - ($rl + $rv > $linea ? 1 : 0)) ** 2;
            }
        }

        $n = count($lista);

        return [sprintf('%.2f%%', exp($log / (2 * $n)) * 100), sprintf('%.2f', $error / $n), sprintf('%.4f', $brier / ($n * count($lineas)))];
    }
}
