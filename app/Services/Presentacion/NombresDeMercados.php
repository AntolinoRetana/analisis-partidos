<?php

namespace App\Services\Presentacion;

// Nombre en español de cada opción guardada en un pronóstico
class NombresDeMercados
{
    private const CONTEOS = ['corners' => 'córners', 'tarjetas' => 'tarjetas', 'remates' => 'remates', 'remates_a_puerta' => 'remates a puerta'];

    public function nombre(string $mercado, string $opcion, string $local, string $visita): string
    {
        $linea = fn (string $o) => (str_starts_with($o, 'mas_') ? 'más de ' : 'menos de ').substr($o, strpos($o, '_') + 1);
        $fijos = [
            '1x2' => ['local' => "Gana {$local}", 'empate' => 'Empate', 'visita' => "Gana {$visita}"],
            'doble_oportunidad' => ['1x' => "{$local} o empate", 'x2' => "{$visita} o empate", '12' => 'No hay empate'],
            'ambos_marcan' => ['si' => 'Ambos marcan', 'no' => 'No marcan los dos'],
            'tarjetas_ambos' => ['si' => 'Tarjeta para cada equipo'],
        ];

        if (isset($fijos[$mercado][$opcion])) {
            return $fijos[$mercado][$opcion];
        }

        if ($mercado === 'goles') {
            return ucfirst($linea($opcion)).' goles';
        }

        if ($mercado === 'goles_local' || $mercado === 'goles_visita') {
            $equipo = $mercado === 'goles_local' ? $local : $visita;

            return $opcion === 'marca' ? "{$equipo} marca" : "{$equipo}: ".$linea($opcion).' goles';
        }

        if ($mercado === 'marcador') {
            return "Marcador {$opcion}";
        }

        if (preg_match('/^(goleador|doblete)_(local|visita)$/', $mercado, $m)) {
            return $opcion.($m[1] === 'goleador' ? ' marca' : ' marca 2 o más');
        }

        if (preg_match('/^(.+)_(total|local|visita|quien_mas)$/', $mercado, $m) && isset(self::CONTEOS[$m[1]])) {
            $que = self::CONTEOS[$m[1]];

            return match ($m[2]) {
                'total' => ucfirst($linea($opcion))." {$que} en total",
                'local', 'visita' => ($m[2] === 'local' ? $local : $visita).': '.$linea($opcion)." {$que}",
                default => 'Más '.$que.': '.['local' => $local, 'iguales' => 'iguales', 'visita' => $visita][$opcion],
            };
        }

        return "{$mercado} {$opcion}";
    }
}
