<?php

namespace App\Services\Presentacion;

// Escribe una opción de mercado en pantalla con los nombres que usa Bet365 ("Resultado final", "Tiros de esquina"...).
// Solo cambia lo que se ve: los códigos internos (1x2, corners_total, mas_9.5...) no cambian.
class NombreDeOpcion
{
    private const CONTEOS = ['corners' => 'Tiros de esquina', 'tarjetas' => 'Tarjetas', 'remates' => 'Remates', 'remates_a_puerta' => 'Remates al arco'];

    // Una línea: "Resultado final: Chelsea", "Tiros de esquina: Más de 9.5 (10 o más)"
    public static function texto(string $mercado, string $opcion, string $local, string $visita): string
    {
        $p = self::partes($mercado, $opcion, $local, $visita);

        return "{$p['mercado']}: {$p['opcion']}";
    }

    // ['mercado' => nombre del mercado, 'opcion' => la opción, 'nota' => cuándo se pierde (doble oportunidad) o null,
    //  'bet365' => cómo aparece la línea en Bet365 (córners y tarjetas totales) o null]
    public static function partes(string $mercado, string $opcion, string $local, string $visita): array
    {
        $linea = fn (string $o) => str_replace(['mas_', 'menos_'], ['Más de ', 'Menos de '], $o);
        $equipo = fn (string $lado) => $lado === 'local' ? $local : $visita;
        $nota = null;
        $bet365 = null;

        if (preg_match('/^(.+)_(total|local|visita|quien_mas)$/', $mercado, $m) && isset(self::CONTEOS[$m[1]])) {
            $dato = self::CONTEOS[$m[1]];

            [$nombre, $texto] = match ($m[2]) {
                'total' => [$dato, $linea($opcion)],
                'local', 'visita' => ["{$equipo($m[2])} · {$dato}", $linea($opcion)],
                'quien_mas' => ["{$dato} · Mayor número", $opcion === 'iguales' ? 'Empate' : $equipo($opcion)],
            };

            if ($traduccion = LineaDeBet365::traducir($mercado, $opcion)) {
                $texto .= " ({$traduccion['rango']})";
                $bet365 = "En Bet365: {$traduccion['texto']}";
            }

            return ['mercado' => $nombre, 'opcion' => $texto, 'nota' => null, 'bet365' => $bet365];
        }

        [$nombre, $texto] = match (true) {
            $mercado === '1x2' => ['Resultado final', ['local' => $local, 'empate' => 'Empate', 'visita' => $visita][$opcion]],
            $mercado === 'doble_oportunidad' => ['Doble oportunidad', ['1x' => "{$local} o Empate", 'x2' => "Empate o {$visita}", '12' => "{$local} o {$visita}"][$opcion]],
            $mercado === 'goles' => ['Goles · Más/Menos de', $linea($opcion)],
            $mercado === 'ambos_marcan' => ['Ambos equipos anotarán', $opcion === 'si' ? 'Sí' : 'No'],
            in_array($mercado, ['goles_local', 'goles_visita'], true) => in_array($opcion, ['marca', 'no_marca'], true)
                ? [$equipo(substr($mercado, 6)).' · Anotará', $opcion === 'marca' ? 'Sí' : 'No']
                : [$equipo(substr($mercado, 6)).' · Goles Más/Menos de', $linea($opcion)],
            $mercado === 'tarjetas_ambos' => ['Ambos equipos recibirán tarjetas', $opcion === 'si' ? 'Sí' : 'No'],
            str_starts_with($mercado, 'goleador_') => ['Anotará en cualquier momento', $opcion],
            str_starts_with($mercado, 'doblete_') => ['Marca 2 o más goles', $opcion],
            $mercado === 'marcador' => ['Marcador correcto', $opcion],
            default => [$mercado, $opcion],
        };

        // Doble oportunidad: cuándo se pierde
        if ($mercado === 'doble_oportunidad') {
            $nota = ['1x' => "Pierdes solo si gana {$visita}", 'x2' => "Pierdes solo si gana {$local}", '12' => 'Pierdes con empate'][$opcion];
        }

        return ['mercado' => $nombre, 'opcion' => $texto, 'nota' => $nota, 'bet365' => $bet365];
    }
}
