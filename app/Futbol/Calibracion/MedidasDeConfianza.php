<?php

namespace App\Futbol\Calibracion;

// Cuentas sobre las filas del control de confianza. Las opciones de un mismo partido van juntas:
// el margen de error se mide por partido, no por opción.
final class MedidasDeConfianza
{
    // Cortes de las bandas de probabilidad parecida
    private const BANDAS = [0.65, 0.75, 0.85];

    public const NOMBRES_DE_BANDA = ['55-65 %', '65-75 %', '75-85 %', '85 % o más'];

    public static function banda(float $p): int
    {
        return count(array_filter(self::BANDAS, fn (float $corte) => $p >= $corte - 1e-9));
    }

    // ['n', 'dijo', 'paso', 'brier'] o null sin filas
    public static function resumen(array $filas): ?array
    {
        $n = count($filas);

        if ($n === 0) {
            return null;
        }

        $dijo = $paso = $brier = 0.0;

        foreach ($filas as $f) {
            $dijo += $f['p'];
            $paso += $f['paso'];
            $brier += ($f['p'] - $f['paso']) ** 2;
        }

        return ['n' => $n, 'dijo' => $dijo / $n, 'paso' => $paso / $n, 'brier' => $brier / $n];
    }

    // [media, error estándar] de un valor por fila, agrupando por partido
    public static function mediaPorPartido(array $filas, callable $valor): array
    {
        $n = count($filas);
        $sumas = $cuantas = [];

        foreach ($filas as $f) {
            $sumas[$f['partido']] = ($sumas[$f['partido']] ?? 0) + $valor($f);
            $cuantas[$f['partido']] = ($cuantas[$f['partido']] ?? 0) + 1;
        }

        $media = array_sum($sumas) / $n;
        $varianza = 0.0;

        foreach ($sumas as $partido => $suma) {
            $varianza += ($suma - $media * $cuantas[$partido]) ** 2;
        }

        return [$media, sqrt($varianza) / $n];
    }

    // Compara "lo que pasó menos lo que dijo" entre las opciones que las señales bajaron en $version y las que no,
    // dentro de cada banda de probabilidad. Negativo: las bajadas fallan más, o sea que las señales avisan bien.
    // ['bajadas', 'sin_bajar', 'diferencia', 'margen' (2 errores)] o null si no hay con qué comparar.
    public static function efectoDeBajar(array $filas, string $version): ?array
    {
        $grupos = [];

        foreach ($filas as $f) {
            $grupos[self::banda($f['p'])][(int) ($f[$version] < $f['A'])][] = $f;
        }

        $peso = $suma = $varianza = 0.0;
        $bajadas = $sinBajar = 0;

        foreach ($grupos as $g) {
            $bajadas += count($g[1] ?? []);
            $sinBajar += count($g[0] ?? []);

            if (! isset($g[0], $g[1])) {
                continue;
            }

            [$m1, $e1] = self::mediaPorPartido($g[1], fn (array $f) => $f['paso'] - $f['p']);
            [$m0, $e0] = self::mediaPorPartido($g[0], fn (array $f) => $f['paso'] - $f['p']);
            $w = count($g[0]) * count($g[1]) / (count($g[0]) + count($g[1]));
            $peso += $w;
            $suma += $w * ($m1 - $m0);
            $varianza += $w ** 2 * ($e0 ** 2 + $e1 ** 2);
        }

        return $peso === 0.0 ? null : [
            'bajadas' => $bajadas, 'sin_bajar' => $sinBajar,
            'diferencia' => $suma / $peso, 'margen' => 2 * sqrt($varianza) / $peso,
        ];
    }

    // ¿Saber el nivel mejora el pronóstico? Con las filas de $aprender se mide cuánto se desvía cada casilla
    // (grupo de mercado, banda y nivel), se corrige así la probabilidad en $probar y se compara el Brier contra
    // corregir solo por grupo y banda. ['sin_nivel', versión => [brier, diferencia, margen]]
    public static function brierConNivel(array $aprender, array $probar, array $versiones): array
    {
        $celda = fn (array $f, ?string $v) => $f['grupo'].'|'.self::banda($f['p']).($v === null ? '' : '|'.$f[$v]);
        $ajustes = function (?string $v) use ($aprender, $celda) {
            $suma = $n = [];

            foreach ($aprender as $f) {
                $k = $celda($f, $v);
                $suma[$k] = ($suma[$k] ?? 0) + $f['paso'] - $f['p'];
                $n[$k] = ($n[$k] ?? 0) + 1;
            }

            return array_combine(array_keys($suma), array_map(fn ($k) => $suma[$k] / $n[$k], array_keys($suma)));
        };

        $base = $ajustes(null);
        $error = fn (array $f, float $ajuste) => (min(1.0, max(0.0, $f['p'] + $ajuste)) - $f['paso']) ** 2;
        $errorBase = fn (array $f) => $error($f, $base[$celda($f, null)] ?? 0.0);
        $salida = ['sin_nivel' => self::mediaPorPartido($probar, $errorBase)[0]];

        foreach ($versiones as $v) {
            $con = $ajustes($v);
            // Una casilla que no se vio al aprender usa la corrección sin nivel
            $errorCon = fn (array $f) => $error($f, $con[$celda($f, $v)] ?? $base[$celda($f, null)] ?? 0.0);
            [$diferencia, $e] = self::mediaPorPartido($probar, fn (array $f) => $errorCon($f) - $errorBase($f));
            $salida[$v] = [self::mediaPorPartido($probar, $errorCon)[0], $diferencia, 2 * $e];
        }

        return $salida;
    }
}
