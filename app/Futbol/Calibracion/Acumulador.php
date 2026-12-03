<?php

namespace App\Futbol\Calibracion;

// Junta "lo que dijo el modelo" con "lo que pasó", agrupado por mercado y por nivel de probabilidad
final class Acumulador
{
    // Cortes de los niveles (los de la escala de confianza, con uno más arriba)
    private const CORTES = [0.55, 0.65, 0.75, 0.85];

    public const NIVELES = ['<55 %', '55-65 %', '65-75 %', '75-85 %', '85 % o más'];

    // Fila que junta todos los mercados
    public const TODOS = 'Todos';

    // Con menos partidos no se saca conclusión
    private const MINIMO_DE_PARTIDOS = 50;

    // Diferencias menores no importan aunque sean "reales"
    private const MARGEN = 0.03;

    // [grupo][nivel] => ['n' => , 'suma' => , 'aciertos' => , 'partidos' => , 'ultimo' => ]
    private array $celdas = [];

    // $partido: cualquier número que identifique al partido (los de uno se agregan seguidos)
    public function agregar(string $grupo, float $probabilidad, bool $paso, int $partido): void
    {
        $nivel = self::nivel($probabilidad);

        foreach ([$grupo, self::TODOS] as $g) {
            $this->celdas[$g][$nivel] ??= ['n' => 0, 'suma' => 0.0, 'aciertos' => 0, 'partidos' => 0, 'ultimo' => null];
            $c = &$this->celdas[$g][$nivel];
            $c['n']++;
            $c['suma'] += $probabilidad;
            $c['aciertos'] += $paso ? 1 : 0;

            if ($c['ultimo'] !== $partido) {
                $c['partidos']++;
                $c['ultimo'] = $partido;
            }

            unset($c);
        }
    }

    public static function nivel(float $probabilidad): int
    {
        $nivel = 0;

        foreach (self::CORTES as $corte) {
            $nivel += $probabilidad >= $corte - 1e-9 ? 1 : 0;
        }

        return $nivel;
    }

    // Filas en el orden de llegada de los grupos ("Todos" al final):
    // ['grupo', 'nivel', 'casos', 'partidos', 'dijo', 'paso', 'diferencia', 'veredicto']
    public function filas(): array
    {
        $grupos = array_keys($this->celdas);
        usort($grupos, fn ($a, $b) => ($a === self::TODOS) <=> ($b === self::TODOS));
        $filas = [];

        foreach ($grupos as $grupo) {
            ksort($this->celdas[$grupo]);

            foreach ($this->celdas[$grupo] as $nivel => $c) {
                $dijo = $c['suma'] / $c['n'];
                $paso = $c['aciertos'] / $c['n'];
                $filas[] = [
                    'grupo' => $grupo, 'nivel' => self::NIVELES[$nivel], 'casos' => $c['n'], 'partidos' => $c['partidos'],
                    'dijo' => $dijo, 'paso' => $paso, 'diferencia' => $paso - $dijo,
                    'veredicto' => self::veredicto($dijo, $paso, $c['partidos']),
                ];
            }
        }

        return $filas;
    }

    // El azar se mide con los partidos, no con los casos: las líneas de un mismo partido van juntas
    private static function veredicto(float $dijo, float $paso, int $partidos): string
    {
        if ($partidos < self::MINIMO_DE_PARTIDOS) {
            return 'pocos datos';
        }

        $azar = 2 * sqrt($dijo * (1 - $dijo) / $partidos);

        if (abs($paso - $dijo) <= max(self::MARGEN, $azar)) {
            return 'bien';
        }

        return $paso < $dijo ? 'INFLADO' : 'se queda corto';
    }
}
