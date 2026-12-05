<?php

namespace App\Services\Presentacion;

use App\Futbol\Confianza\Nivel;
use App\Futbol\Patrones\DetectorDePatrones;
use App\Futbol\Patrones\Eventos;
use App\Futbol\Patrones\MuestraDePatrones;
use App\Models\Prediction;
use App\Models\PredictionMarket;

// Lo que el reporte muestra de la confianza, los patrones y las rachas (con el pronóstico guardado, sin recalcular)
class ConfianzaDelPartido
{
    // Tipos con tabla de patrones
    private const CON_PATRONES = ['ganador', 'doble', 'goles', 'ambos', 'por_equipo'];

    public function __construct(private Prediction $p, private string $local, private string $visita) {}

    // Sin lesionados ni sancionados y sin revisión del administrador: hay que revisar las bajas por fuera
    public function sinDatosDeBajas(): bool
    {
        return $this->p->absences === 'sin_revisar' && in_array('lesionados', $this->p->missing ?? [], true);
    }

    // Para el reporte: todas las opciones con nivel en dos partes, lo que se apuesta tal cual en Bet365 y "Otros
    // datos". En cada parte, una caja por mercado tal como se nombra en pantalla ("Tiros de esquina", "Chelsea ·
    // Anotará"...). En Bet365, las cajas van en el orden fijo de presentacion.en_bet365 (los "Mayor número" al final);
    // en "Otros datos", en el orden de los tipos de mercado y, dentro del tipo, la caja con la mejor opción primero.
    // Las filas van de la mejor a la peor; las de nivel Baja aparte, para esconderlas detrás de un botón.
    // ['bet365' => [['nombre' => , 'esperados' => texto o null, 'opciones' => [fila, ...], 'bajas' => [fila, ...]], ...],
    //  'otros' => [...]]
    public function porMercado(): array
    {
        $porCaja = ['bet365' => [], 'otros' => []];

        foreach (MejoresOpciones::visibles($this->p, Nivel::Baja, null, false) as $m) {
            $parte = TiposDeMercado::enBet365($m->market) ? 'bet365' : 'otros';
            $nombre = NombreDeOpcion::partes($m->market, $m->selection, $this->local, $this->visita)['mercado'];
            $porCaja[$parte][$nombre]['mercado'] ??= $m->market;
            $porCaja[$parte][$nombre]['filas'][] = $m;
        }

        $orden = array_flip(array_keys(TiposDeMercado::EN_PANTALLA));
        $ordenBet365 = array_flip(config('presentacion.en_bet365'));
        $salida = ['bet365' => [], 'otros' => []];

        foreach ($porCaja as $parte => $cajas) {
            foreach ($cajas as $nombre => $caja) {
                usort($caja['filas'], fn ($a, $b) => MejoresOpciones::puntaje($b) <=> MejoresOpciones::puntaje($a));
                $filas = array_map($this->fila(...), $caja['filas']);
                $salida[$parte][] = [
                    'nombre' => $nombre,
                    'esperados' => $this->esperados($caja['mercado']),
                    'opciones' => array_values(array_filter($filas, fn ($f) => $f['nivel'] !== Nivel::Baja)),
                    'bajas' => array_values(array_filter($filas, fn ($f) => $f['nivel'] === Nivel::Baja)),
                    // Para ordenar: en Bet365, su lugar fijo; en "Otros datos", el tipo de mercado. Después, la mejor
                    // opción de la caja (cuando dos cajas comparten lugar)
                    'orden' => [
                        -($parte === 'bet365' ? $ordenBet365[$caja['mercado']] : $orden[TiposDeMercado::de($caja['mercado'])]),
                        MejoresOpciones::puntaje($caja['filas'][0]),
                    ],
                ];
            }

            usort($salida[$parte], fn ($a, $b) => $b['orden'] <=> $a['orden']);
            $salida[$parte] = array_map(fn ($c) => array_diff_key($c, ['orden' => 0]), $salida[$parte]);
        }

        return $salida;
    }

    // Cuánto se espera de lo que mide ese mercado (goles, córners, tarjetas, remates y remates al arco): el total del partido, lo de un
    // equipo o, en "Mayor número", los dos ("5.3 – 5.2"). Sale de lo guardado en el pronóstico; null si no está.
    public function esperados(string $mercado): ?string
    {
        $uno = fn (float $x) => number_format($x, 1);

        if ($mercado === 'goles' || in_array($mercado, ['goles_local', 'goles_visita'], true)) {
            $e = ['local' => (float) $this->p->expected_home, 'visita' => (float) $this->p->expected_away];
            $e['total'] = $e['local'] + $e['visita'];
            $lado = $mercado === 'goles' ? 'total' : substr($mercado, 6);

            return $uno($e[$lado]);
        }

        if (! preg_match('/^(corners|tarjetas|remates_a_puerta|remates)_(total|local|visita|quien_mas)$/', $mercado, $x)
            || ! $e = CabeceraDelPartido::esperados($this->p, $x[1])) {
            return null;
        }

        return $x[2] === 'quien_mas' ? $uno($e['local']).' – '.$uno($e['visita']) : $uno($e[$x[2]]);
    }

    // Una opción lista para mostrar
    public function fila(PredictionMarket $m): array
    {
        $sobre = MejoresOpciones::sobreLoNormal($m);

        // Nombre como en Bet365: mercado, opción, cuándo se pierde y la línea en Bet365 (solo en pantalla)
        return NombreDeOpcion::partes($m->market, $m->selection, $this->local, $this->visita) + [
            'texto' => NombreDeOpcion::texto($m->market, $m->selection, $this->local, $this->visita),
            // Para agregarla al fold ('mercado|opción', como OpcionesParaAnotar)
            'valor' => "{$m->market}|{$m->selection}",
            // acierto, fallo, anulada, sin_datos o null (sin jugar)
            'resultado' => $m->outcome,
            'probabilidad' => $m->probability,
            'nivel' => Nivel::from($m->confidence),
            'sobre' => $sobre === null ? null : (int) round($sobre * 100),
            'casi_segura' => MejoresOpciones::casiSegura($m),
        ];
    }

    // Tabla de patrones de la mejor opción de cada tipo principal (solo información):
    // [['opcion' => fila, 'tabla' => DetectorDePatrones::tabla()], ...]
    public function patrones(): array
    {
        $detector = $this->detector();

        if (! $detector) {
            return [];
        }

        $salida = [];

        foreach (MejoresOpciones::de($this->p, Nivel::Media) as $tipo => $m) {
            if (in_array($tipo, self::CON_PATRONES, true) && $tabla = $detector->tabla($m->market, $m->selection)) {
                $salida[] = ['opcion' => $this->fila($m), 'tabla' => $tabla];
            }
        }

        return $salida;
    }

    // Rachas de 10 partidos o más que pasan 15 puntos o más sobre lo esperado: la probabilidad del modelo de esa
    // opción o, si no hay, lo normal en la liga. Sin ninguna de las dos, no se muestra. [['texto' => , 'sobre' => , 'contra' => ], ...]
    public function rachas(): array
    {
        $detector = $this->detector();

        if (! $detector) {
            return [];
        }

        // Probabilidad del modelo de cada evento, visto desde el local y desde el visitante
        $modelo = ['local' => [], 'visita' => []];

        foreach ($this->p->markets as $m) {
            foreach (['local' => true, 'visita' => false] as $lado => $esLocal) {
                if ($evento = Eventos::deMercado($m->market, $m->selection, $esLocal)) {
                    $modelo[$lado][$evento] = $m->probability;
                }
            }
        }

        $normal = $this->p->details['normal'] ?? ['local' => [], 'visita' => []];
        $delModelo = fn (array $r) => $modelo[$r['sujeto'] === 'visita' ? 'visita' : 'local'][$r['evento']] ?? null;
        $config = config('presentacion.rachas');

        $rachas = $detector->rachasSobre(function (array $r) use ($delModelo, $normal, $config) {
            // Sin referencia (null) la racha no se muestra: así quedan fuera las de pocos partidos
            if ($r['partidos'] < $config['partidos_minimo']) {
                return null;
            }

            return $delModelo($r) ?? self::normalDe($r, $normal);
        }, $config['sobre_minimo'], $config['mostrar']);

        return array_map(fn (array $r) => [
            'texto' => TextoDeRachas::texto($r, $this->local, $this->visita),
            'sobre' => (int) round($r['sobre'] * 100),
            'contra' => $delModelo($r) !== null ? 'el modelo' : 'lo normal',
        ], $rachas);
    }

    // Lo normal en la liga para una racha: en casa, lo del local; fuera, lo del visitante; en cualquier campo y en el
    // H2H, el promedio de los dos (si están)
    private static function normalDe(array $r, array $normal): ?float
    {
        $local = $normal['local'][$r['evento']] ?? null;
        $visita = $normal['visita'][$r['evento']] ?? null;

        return match ($r['condicion']) {
            'casa' => $local,
            'fuera' => $visita,
            default => $local === null || $visita === null ? null : ($local + $visita) / 2,
        };
    }

    private function detector(): ?DetectorDePatrones
    {
        $muestra = $this->p->details['patrones'] ?? null;

        return $muestra ? DetectorDePatrones::desdeConfig(MuestraDePatrones::desdeArreglo($muestra)) : null;
    }
}
