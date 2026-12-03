<?php

namespace App\Console\Commands;

use App\Futbol\Cruzado\AjusteCruzado;
use App\Futbol\Cruzado\CalibradorCruzado;
use App\Futbol\Cruzado\FactoresCruzados;
use App\Futbol\Cruzado\FactoresDelEstudio;
use App\Futbol\Cruzado\HistorialDeCopas;
use App\Futbol\Cruzado\ParametrosCruzados;
use App\Futbol\Fuerza\Calibrador;
use App\Models\Competition;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CalibrarCruzado extends Command
{
    protected $signature = 'modelo:calibrar-cruzado';

    protected $description = 'Busca los parámetros del modelo cruzado con las copas de 2022/23 y 2023/24 (no gasta consultas)';

    // Valores que se prueban para cada parámetro
    private const OPCIONES = [
        'acercarLiga' => [5.0, 10.0, 20.0, 40.0, 80.0],
        'acercarCompeticion' => [5.0, 20.0, 80.0, 200.0, 500.0, 2000.0],
        'vidaMedia' => [null, 180.0, 365.0, 730.0],
    ];

    // Tan grande que todas las ligas quedan iguales: sirve de referencia
    private const LIGAS_IGUALES = 1e9;

    private array $probados = [];

    public function handle(HistorialDeCopas $copas, CalibradorCruzado $calibrador, AjusteCruzado $ajuste): int
    {
        FactoresDelEstudio::masMemoria();
        $limite = Carbon::parse(config('modelo.examenes_desde'), 'UTC');
        $desde = Carbon::parse(config('modelo.cruzado.evaluar_desde'), 'UTC')->getTimestamp();
        $rho = (float) config('modelo.parametros.rho');

        $this->line('Calculando la fuerza de cada equipo en su liga antes de cada partido de copa...');
        [$partidos, $saltados] = $copas->partidos($limite);
        $evaluados = count(array_filter($partidos, fn ($x) => $x->fecha >= $desde));

        $this->info(sprintf('Partidos de copa anteriores al %s: %d con datos de liga de los dos equipos, %d sin datos (no se usan). Se pronostican %d (desde el %s).',
            $limite->toDateString(), count($partidos), $saltados, $evaluados, config('modelo.cruzado.evaluar_desde')));

        if ($evaluados === 0) {
            $this->error('No hay partidos de copa para calibrar.');

            return self::FAILURE;
        }

        $mejor = $this->probar($calibrador, $partidos, $desde, ParametrosCruzados::desdeConfig(), $rho);

        // Búsqueda por turnos: se mueve un parámetro a la vez, dos vueltas
        for ($vuelta = 1; $vuelta <= 2; $vuelta++) {
            foreach (self::OPCIONES as $nombre => $valores) {
                foreach ($valores as $valor) {
                    $prueba = $this->probar($calibrador, $partidos, $desde, $mejor['parametros']->con([$nombre => $valor]), $rho);

                    if ($prueba['puntaje'] > $mejor['puntaje']) {
                        $mejor = $prueba;
                    }
                }

                $this->line(sprintf('Vuelta %d, %-18s → %s', $vuelta, $nombre, $this->describir($mejor)));
            }
        }

        $p = $mejor['parametros'];
        $this->resumen($mejor['pronosticos'], $this->probar($calibrador, $partidos, $desde, $p->con(['acercarLiga' => self::LIGAS_IGUALES]), $rho)['pronosticos'], $rho);
        $this->factores($ajuste->ajustar($partidos, $limite->getTimestamp(), $p));

        $this->line(sprintf("Para config/modelo.php ('cruzado'): 'acercar_liga' => %s, 'acercar_competicion' => %s, 'vida_media' => %s",
            $p->acercarLiga, $p->acercarCompeticion, $p->vidaMedia ?? 'null'));

        return self::SUCCESS;
    }

    private function probar(CalibradorCruzado $calibrador, array $partidos, int $desde, ParametrosCruzados $p, float $rho): array
    {
        $clave = json_encode(get_object_vars($p));

        if (! isset($this->probados[$clave])) {
            $pronosticos = $calibrador->pronosticar($partidos, $desde, $p);
            $puntaje = Calibrador::puntajes($pronosticos, [$rho])[(string) $rho];
            $this->probados[$clave] = ['parametros' => $p, 'puntaje' => $puntaje, 'pronosticos' => $pronosticos];
        }

        return $this->probados[$clave];
    }

    private function describir(array $r): string
    {
        $p = $r['parametros'];

        return sprintf('acercar liga %.0f, acercar competición %.0f, vida media %s | %.3f%%',
            $p->acercarLiga, $p->acercarCompeticion, $p->vidaMedia === null ? 'sin decaimiento' : $p->vidaMedia.' días', exp($r['puntaje']) * 100);
    }

    // Aciertos por competición, contra dos referencias
    private function resumen(array $pronosticos, array $ligasIguales, float $rho): void
    {
        $nombres = Competition::pluck('name', 'id')->all();
        $paises = Competition::pluck('country', 'id')->all();
        $porCopa = [];

        foreach ($pronosticos as $x) {
            $porCopa[$x[4]->competicion][] = $x;
        }

        $filas = [];

        foreach ($porCopa as $id => $lista) {
            $filas[] = ["{$nombres[$id]} ({$paises[$id]})", count($lista), ...$this->medidas($lista, $rho)];
        }

        $filas[] = ['Total', count($pronosticos), ...$this->medidas($pronosticos, $rho)];
        $filas[] = ['Sin diferencia entre ligas (referencia)', count($ligasIguales), ...$this->medidas($ligasIguales, $rho)];
        $filas[] = ['Sin equipos: promedio de cada copa (referencia)', count($pronosticos), ...$this->medidas($this->sinEquipos($porCopa), $rho)];

        $this->newLine();
        $this->table(['Competición', 'Partidos', 'Prob. media del marcador real', 'Acierto del favorito 1X2', 'Brier 1X2 (menor es mejor)'], $filas);
    }

    // Factores ajustados con todo el estudio (los que se usan para pronosticar)
    private function factores(FactoresCruzados $f): void
    {
        $nombres = Competition::get()->mapWithKeys(fn ($c) => [$c->id => "{$c->name} ({$c->country})"])->all();
        $ligas = $f->liga;
        arsort($ligas);

        $this->newLine();
        $this->info(sprintf('Con todo el estudio: %.2f goles de media por equipo, localía ×%.2f, se traslada el %.0f%% de la fuerza en su liga.',
            exp($f->media), exp($f->localia), $f->peso * 100));
        $this->table(['Liga', 'Factor', 'Partidos contra otras ligas'], array_map(
            fn ($id) => [$nombres[$id], sprintf('×%.2f', exp($ligas[$id])), $f->partidosLiga[$id] ?? 0], array_keys($ligas)));
        $this->table(['Competición', 'Goles (sobre la media)', 'Localía (sobre la media)'], array_map(
            fn ($id) => [$nombres[$id], sprintf('×%.2f', exp($f->mediaCompeticion[$id])), sprintf('×%.2f', exp($f->localiaCompeticion[$id]))],
            array_keys($f->mediaCompeticion)));
    }

    // Referencia que no conoce a los equipos: promedio de local y de visita de cada copa
    private function sinEquipos(array $porCopa): array
    {
        return array_merge(...array_values(array_map(function (array $lista) {
            $mediaL = max(array_sum(array_column($lista, 2)) / count($lista), 0.05);
            $mediaV = max(array_sum(array_column($lista, 3)) / count($lista), 0.05);

            return array_map(fn ($x) => [$mediaL, $mediaV, $x[2], $x[3]], $lista);
        }, $porCopa)));
    }

    private function medidas(array $lista, float $rho): array
    {
        [$prob, $aciertos, $brier] = Calibrador::medidas($lista, $rho);

        return [sprintf('%.2f%%', $prob * 100), sprintf('%.1f%%', $aciertos * 100), sprintf('%.4f', $brier)];
    }
}
