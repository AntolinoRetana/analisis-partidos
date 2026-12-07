<?php

namespace App\Services\Presentacion;

use App\Futbol\Confianza\Nivel;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Futbol\Goles\MatrizDeMarcadores;
use App\Futbol\Goles\MercadosDeGoles;
use App\Models\Prediction;

// Rango completo de líneas para "Más datos del partido", solo para ver. Usa los esperados guardados en el pronóstico y
// las mismas fórmulas del modelo (Poisson con Dixon-Coles para goles, MercadosDeConteo para lo demás). Nada se guarda:
// las líneas nuevas no tienen nivel y no entran en la lista, el fantasma, el historial ni la regla dinero_real. Las
// líneas que el modelo ya guarda muestran su probabilidad y su nivel guardados.
class RangoDeLineas
{
    public const DATOS = ['goles', 'corners', 'tarjetas', 'remates', 'remates_a_puerta'];

    // [dato => ['total' => tabla, 'local' => tabla, 'visita' => tabla]] solo con los datos que tienen esperados.
    // Tabla: ['esperado' => float, 'filas' => [fila, ...], 'cercana' => índice de la fila más pareja,
    //         'en_el_celular' y 'en_pc' => [desde, hasta] (índices de las filas que se ven antes de "Ver todas")]
    // Fila: ['linea' => 9.5, 'mas' => p, 'menos' => p, 'del_modelo' => bool, 'nivel_mas' => ?Nivel, 'nivel_menos' => ?Nivel]
    public static function de(Prediction $p): array
    {
        $guardadas = $p->markets->keyBy(fn ($m) => "{$m->market}|{$m->selection}");
        $salida = [];

        foreach (self::DATOS as $dato) {
            $esperados = self::esperados($p, $dato);

            if ($esperados === null) {
                continue;
            }

            [$total, $local, $visita] = self::formulas($dato, $esperados);
            $rango = config("presentacion.rango_de_lineas.{$dato}");

            foreach (['total' => $total, 'local' => $local, 'visita' => $visita] as $lado => $mas) {
                $esperado = $lado === 'total' ? $esperados['local'] + $esperados['visita'] : $esperados[$lado];
                $lineas = self::lineas($rango[$lado === 'total' ? 'total' : 'equipo'], $esperado);
                $mercado = $dato === 'goles' ? ($lado === 'total' ? 'goles' : "goles_{$lado}") : "{$dato}_{$lado}";
                $salida[$dato][$lado] = self::tabla($esperado, array_map(
                    fn (float $l) => self::fila($l, $mas($l), $mercado, $guardadas), $lineas));
            }
        }

        return $salida;
    }

    // Líneas .5 del rango: [desde, hasta] fijo, o alrededor del esperado (con un mínimo opcional)
    public static function lineas(array $rango, float $esperado): array
    {
        if (array_is_list($rango)) {
            [$desde, $hasta] = $rango;
        } else {
            $d = (float) $rango['alrededor'];
            $desde = max(0.5, floor($esperado - $d) + 0.5);
            $hasta = floor($esperado + $d) + 0.5;

            if (isset($rango['minimo'])) {
                [$desde, $hasta] = [min($desde, $rango['minimo'][0]), max($hasta, $rango['minimo'][1])];
            }
        }

        return range((float) $desde, (float) $hasta, 1.0);
    }

    // Total del partido para cualquier línea (Crear apuesta): ['esperado' => total, 'local' => , 'visita' => ,
    // 'mas' => fn (línea .5) => p], con las mismas fórmulas. Null si el dato no tiene esperados (copas: solo goles).
    public static function delTotal(Prediction $p, string $dato): ?array
    {
        $e = self::esperados($p, $dato);

        if ($e === null) {
            return null;
        }

        return ['esperado' => $e['local'] + $e['visita'], 'local' => $e['local'], 'visita' => $e['visita'],
            'mas' => self::formulas($dato, $e)[0]];
    }

    // Goles y los demás datos esperados de cada equipo, tal como quedaron guardados; null si no están
    private static function esperados(Prediction $p, string $dato): ?array
    {
        if ($dato === 'goles') {
            return ['local' => (float) $p->expected_home, 'visita' => (float) $p->expected_away];
        }

        $e = CabeceraDelPartido::esperados($p, $dato);

        return $e ? ['local' => $e['local'], 'visita' => $e['visita']] : null;
    }

    // Las mismas fórmulas del modelo: [total más de, local más de, visita más de], cada una fn (línea) => p
    private static function formulas(string $dato, array $e): array
    {
        if ($dato === 'goles') {
            $m = new MercadosDeGoles(new MatrizDeMarcadores($e['local'], $e['visita'], (float) config('modelo.parametros.rho')));

            return [$m->masDe(...), $m->localMasDe(...), $m->visitaMasDe(...)];
        }

        $m = new MercadosDeConteo($e['local'], $e['visita'], config("modelo.conteos.{$dato}.dispersion"));

        return [$m->totalMasDe(...), $m->localMasDe(...), $m->visitaMasDe(...)];
    }

    // Si el modelo ya guarda esa línea, su probabilidad y su nivel guardados; si no, la calculada y sin nivel
    private static function fila(float $linea, float $mas, string $mercado, $guardadas): array
    {
        // En goles de un equipo, "más de 0.5" se guarda como "anotará" (marca / no_marca)
        [$selMas, $selMenos] = str_starts_with($mercado, 'goles_') && $linea === 0.5
            ? ['marca', 'no_marca']
            : ["mas_{$linea}", "menos_{$linea}"];
        $gMas = $guardadas->get("{$mercado}|{$selMas}");
        $gMenos = $guardadas->get("{$mercado}|{$selMenos}");

        if ($gMas && $gMenos) {
            return ['linea' => $linea, 'mas' => (float) $gMas->probability, 'menos' => (float) $gMenos->probability, 'del_modelo' => true,
                'nivel_mas' => Nivel::tryFrom((string) $gMas->confidence), 'nivel_menos' => Nivel::tryFrom((string) $gMenos->confidence)];
        }

        return ['linea' => $linea, 'mas' => $mas, 'menos' => 1 - $mas, 'del_modelo' => false, 'nivel_mas' => null, 'nivel_menos' => null];
    }

    // La fila más pareja (más cerca de 50 %) y las que se ven alrededor de ella en el celular y en PC
    private static function tabla(float $esperado, array $filas): array
    {
        $cercana = 0;

        foreach ($filas as $i => $f) {
            if (abs($f['mas'] - 0.5) < abs($filas[$cercana]['mas'] - 0.5)) {
                $cercana = $i;
            }
        }

        $ventana = function (int $ver) use ($cercana, $filas): array {
            $desde = max(0, min($cercana - intdiv($ver, 2), count($filas) - $ver));

            return [$desde, min(count($filas), $desde + $ver) - 1];
        };

        return ['esperado' => $esperado, 'filas' => $filas, 'cercana' => $cercana,
            'en_el_celular' => $ventana((int) config('presentacion.rango_de_lineas.en_el_celular')),
            'en_pc' => $ventana((int) config('presentacion.rango_de_lineas.en_pc'))];
    }
}
