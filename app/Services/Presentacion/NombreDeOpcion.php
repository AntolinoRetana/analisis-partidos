<?php

namespace App\Services\Presentacion;

// Escribe una opción de mercado en español: "Gana Chelsea", "Más de 2.5 goles", "Liverpool no marca"...
class NombreDeOpcion
{
    private const CONTEOS = ['corners' => 'córners', 'tarjetas' => 'tarjetas', 'remates' => 'remates', 'remates_a_puerta' => 'remates a puerta'];

    public static function texto(string $mercado, string $opcion, string $local, string $visita): string
    {
        $linea = fn (string $o) => str_replace(['mas_', 'menos_'], ['Más de ', 'Menos de '], $o);
        $equipo = fn (string $lado) => $lado === 'local' ? $local : $visita;

        if (preg_match('/^(.+)_(total|local|visita|quien_mas)$/', $mercado, $m) && isset(self::CONTEOS[$m[1]])) {
            $dato = self::CONTEOS[$m[1]];

            return match ($m[2]) {
                'total' => "{$linea($opcion)} {$dato}",
                'local', 'visita' => "{$equipo($m[2])}: ".mb_strtolower($linea($opcion))." {$dato}",
                'quien_mas' => $opcion === 'iguales' ? "Mismos {$dato} los dos" : "Más {$dato}: {$equipo($opcion)}",
            };
        }

        return match (true) {
            $mercado === '1x2' => ['local' => "Gana {$local}", 'empate' => 'Empate', 'visita' => "Gana {$visita}"][$opcion],
            $mercado === 'doble_oportunidad' => ['1x' => "{$local} gana o empata", 'x2' => "{$visita} gana o empata", '12' => 'Gana cualquiera (no hay empate)'][$opcion],
            $mercado === 'goles' => "{$linea($opcion)} goles",
            $mercado === 'ambos_marcan' => $opcion === 'si' ? 'Ambos marcan' : 'No marcan los dos',
            in_array($mercado, ['goles_local', 'goles_visita'], true) => $equipo(substr($mercado, 6)).': '.match ($opcion) {
                'marca' => 'marca',
                'no_marca' => 'no marca',
                default => mb_strtolower($linea($opcion)).' goles',
            },
            $mercado === 'tarjetas_ambos' => $opcion === 'si' ? 'Tarjeta para cada equipo' : 'Algún equipo sin tarjeta',
            str_starts_with($mercado, 'goleador_') => "Marca {$opcion}",
            default => "{$mercado}: {$opcion}",
        };
    }
}
