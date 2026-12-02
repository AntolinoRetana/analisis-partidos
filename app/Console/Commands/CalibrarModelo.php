<?php

namespace App\Console\Commands;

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
    protected $signature = 'modelo:calibrar';

    protected $description = 'Busca los mejores parámetros con las temporadas de estudio (no gasta consultas)';

    // Valores que se prueban para cada parámetro
    private const OPCIONES = [
        'vidaMedia' => [60, 90, 120, 180, 240, 365, 540, 730],
        'refuerzo' => [1.0, 1.25, 1.5, 2.0, 3.0],
        'acercar' => [1.0, 2.0, 4.0, 6.0, 8.0, 12.0, 20.0],
        'ascendido' => [0.0, 0.1, 0.2, 0.3, 0.4],
    ];

    private array $probados = [];

    public function handle(Calibrador $calibrador, HistorialDeLiga $historial): int
    {
        $limite = Carbon::parse(config('modelo.examenes_desde'), 'UTC');
        $estudio = config('modelo.estudio');
        $rhos = array_map(fn ($i) => round($i / 100, 2), range(-20, 10));

        $ligas = Competition::where('active', true)->where('type', 'liga')->get()
            ->mapWithKeys(fn ($c) => [$c->name => $historial->partidos($c, $limite)])
            ->filter()
            ->all();

        $this->info('Partidos leídos (todos anteriores al '.$limite->toDateString().'): '
            .collect($ligas)->map(fn ($x, $n) => "{$n} ".count($x))->join(', '));

        // Búsqueda por turnos: se mueve un parámetro a la vez, dos vueltas
        $actual = Parametros::desdeConfig()->con(['refuerzo' => 1.0, 'rho' => 0.0]);
        $mejor = $this->probar($calibrador, $ligas, $actual, $estudio, $rhos);

        for ($vuelta = 1; $vuelta <= 2; $vuelta++) {
            foreach (self::OPCIONES as $nombre => $valores) {
                foreach ($valores as $valor) {
                    $prueba = $this->probar($calibrador, $ligas, $mejor['parametros']->con([$nombre => $valor]), $estudio, $rhos);

                    if ($prueba['puntaje'] > $mejor['puntaje']) {
                        $mejor = $prueba;
                    }
                }

                $this->line(sprintf('Vuelta %d, %-9s → %s', $vuelta, $nombre, $this->describir($mejor)));
            }
        }

        $this->resumen($calibrador, $ligas, $estudio, $mejor);

        return self::SUCCESS;
    }

    private function probar(Calibrador $calibrador, array $ligas, Parametros $p, array $estudio, array $rhos): array
    {
        $clave = json_encode([$p->vidaMedia, $p->refuerzo, $p->acercar, $p->ascendido]);

        if (! isset($this->probados[$clave])) {
            $todos = array_merge(...array_values($calibrador->pronosticar($ligas, $p, $estudio)));
            $puntajes = Calibrador::puntajes($todos, $rhos);
            $rho = array_keys($puntajes, max($puntajes))[0];

            $this->probados[$clave] = [
                'parametros' => $p->con(['rho' => (float) $rho]),
                'puntaje' => $puntajes[$rho],
            ];
        }

        return $this->probados[$clave];
    }

    private function describir(array $r): string
    {
        $p = $r['parametros'];

        return sprintf('vida media %d días, refuerzo ×%.2f, acercar %.0f, ascendido %.1f, rho %.2f | %.3f%%',
            $p->vidaMedia, $p->refuerzo, $p->acercar, $p->ascendido, $p->rho, exp($r['puntaje']) * 100);
    }

    private function resumen(Calibrador $calibrador, array $ligas, array $estudio, array $mejor): void
    {
        $p = $mejor['parametros'];
        $porLiga = $calibrador->pronosticar($ligas, $p, $estudio);
        $filas = [];

        foreach ($porLiga + ['Total' => array_merge(...array_values($porLiga))] as $nombre => $lista) {
            $filas[] = [$nombre, count($lista), ...$this->medidas($lista, $p->rho)];
        }

        // Referencia sin equipos: solo el promedio de goles de local y de visita de la liga
        $base = array_map(function (array $lista) {
            $mediaL = array_sum(array_column($lista, 2)) / count($lista);
            $mediaV = array_sum(array_column($lista, 3)) / count($lista);

            return array_map(fn ($x) => [$mediaL, $mediaV, $x[2], $x[3]], $lista);
        }, $porLiga);
        $filas[] = ['Sin equipos (referencia)', count(array_merge(...array_values($base))),
            ...$this->medidas(array_merge(...array_values($base)), 0.0)];

        $this->newLine();
        $this->info('Mejor combinación: '.$this->describir($mejor));
        $this->table(['Liga', 'Partidos', 'Prob. media del marcador real', 'Acierto del favorito 1X2', 'Brier 1X2 (menor es mejor)'], $filas);
        $this->line(sprintf("Para config/modelo.php: 'vida_media' => %d, 'refuerzo' => %s, 'acercar' => %s, 'ascendido' => %s, 'rho' => %s",
            $p->vidaMedia, $p->refuerzo, $p->acercar, $p->ascendido, $p->rho));
    }

    private function medidas(array $lista, float $rho): array
    {
        $log = $aciertos = $brier = 0.0;

        foreach ($lista as [$l, $v, $gl, $gv]) {
            $log += Calibrador::logProbabilidad($l, $v, $gl, $gv, $rho);
            $m = new MercadosDeGoles(new MatrizDeMarcadores($l, $v, $rho));
            $prob = [$m->local(), $m->empate(), $m->visita()];
            $real = $gl <=> $gv;
            $real = [1 => 0, 0 => 1, -1 => 2][$real];
            $aciertos += array_keys($prob, max($prob))[0] === $real ? 1 : 0;

            foreach ($prob as $i => $q) {
                $brier += ($q - ($i === $real ? 1 : 0)) ** 2;
            }
        }

        $n = count($lista);

        return [sprintf('%.2f%%', exp($log / $n) * 100), sprintf('%.1f%%', $aciertos / $n * 100), sprintf('%.4f', $brier / $n)];
    }
}
