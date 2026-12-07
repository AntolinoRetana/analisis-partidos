<?php

namespace App\Apuestas;

use App\Models\Fixture;
use App\Models\FixtureStat;
use App\Models\Prediction;
use App\Services\Presentacion\RangoDeLineas;

// Líneas libres de "Crear apuesta" (totales del partido): Más o Menos de cualquier línea, .5 o entera.
// "Más de 6" = 7 o más; "Menos de 6" = 5 o menos (con 6 justos, las dos pierden).
// La probabilidad sale de los esperados guardados y las mismas fórmulas del modelo (RangoDeLineas). Solo se muestra y
// se guarda con la apuesta: no tiene nivel, no cambia el modelo ni entra en el historial.
final class LineaLibre
{
    // dato => [nombre en pantalla, mercado guardado del total]
    public const DATOS = [
        'goles' => ['Goles', 'goles'],
        'corners' => ['Córners', 'corners_total'],
        'tarjetas' => ['Tarjetas', 'tarjetas_total'],
        'remates' => ['Remates', 'remates_total'],
        'remates_a_puerta' => ['Remates al arco', 'remates_a_puerta_total'],
    ];

    public const LADOS = ['mas' => 'Más de', 'menos' => 'Menos de'];

    public const LINEA_MAXIMA = 99.5;

    public static function nombre(string $dato): string
    {
        return self::DATOS[$dato][0];
    }

    public static function mercado(string $dato): string
    {
        return self::DATOS[$dato][1];
    }

    // "Córners: Más de 6"
    public static function texto(string $dato, string $lado, float $linea): string
    {
        return self::nombre($dato).': '.self::LADOS[$lado].' '.self::linea($linea);
    }

    public static function linea(float $linea): string
    {
        return rtrim(rtrim(number_format($linea, 1, '.', ''), '0'), '.');
    }

    // Opción guardada en el pronóstico con esa misma línea ("mas_9.5"), si es .5
    public static function opcion(string $lado, float $linea): string
    {
        return "{$lado}_".self::linea($linea);
    }

    // Null si la línea vale; si no, el motivo
    public static function error(string $dato, string $lado, float $linea): ?string
    {
        if (! isset(self::DATOS[$dato]) || ! isset(self::LADOS[$lado])) {
            return 'Elige el mercado y Más o Menos.';
        }

        if (fmod($linea * 2, 1.0) !== 0.0 || $linea < 0 || $linea > self::LINEA_MAXIMA) {
            return 'La línea va de 0.5 en 0.5 (por ejemplo 6 o 6.5).';
        }

        if ($lado === 'menos' && $linea < 0.5) {
            return '"Menos de 0" no puede pasar.';
        }

        return null;
    }

    // ¿Gana con este número? Más de L: más de L. Menos de L: menos de L.
    public static function gana(string $lado, float $linea, int $numero): bool
    {
        return $lado === 'mas' ? $numero > $linea : $numero < $linea;
    }

    // ['esperado' => total esperado, 'p' => probabilidad] o null si el pronóstico no tiene ese dato (copas: solo goles)
    public static function calcular(Prediction $p, string $dato, string $lado, float $linea): ?array
    {
        $total = RangoDeLineas::delTotal($p, $dato);

        if ($total === null) {
            return null;
        }

        // Más de L = pasar floor(L) + 0.5; Menos de L = no pasar ceil(L) − 0.5
        $prob = $lado === 'mas' ? ($total['mas'])(floor($linea) + 0.5) : 1 - ($total['mas'])(ceil($linea) - 0.5);

        return ['esperado' => $total['esperado'], 'p' => max(0.0, min(1.0, $prob))];
    }

    // Para la página (se muestra al momento, sin ir al servidor): [dato => ['esperado' => , 'local' => , 'visita' => ,
    // 'mas' => [línea => p], 'menos' => [línea => p]]] con líneas de 0 a esperado × 2 + 6
    public static function tabla(Prediction $p): array
    {
        $salida = [];

        foreach (array_keys(self::DATOS) as $dato) {
            $total = RangoDeLineas::delTotal($p, $dato);

            if ($total === null) {
                continue;
            }

            $hasta = min(self::LINEA_MAXIMA, ceil($total['esperado'] * 2) + 6);
            $mas = [];

            // p(más de x.5) una vez por línea .5; las enteras salen de ahí
            for ($l = 0.5; $l <= $hasta + 1; $l++) {
                $mas[self::linea($l)] = ($total['mas'])($l);
            }

            $fila = ['esperado' => round($total['esperado'], 2), 'local' => round($total['local'], 2), 'visita' => round($total['visita'], 2), 'mas' => [], 'menos' => []];

            for ($l = 0.0; $l <= $hasta; $l += 0.5) {
                $clave = self::linea($l);
                $fila['mas'][$clave] = round($mas[self::linea(floor($l) + 0.5)], 4);

                if ($l >= 0.5) {
                    $fila['menos'][$clave] = round(1 - $mas[self::linea(ceil($l) - 0.5)], 4);
                }
            }

            $salida[$dato] = $fila;
        }

        return $salida;
    }

    // Número real del partido (90 minutos): goles del marcador; lo demás, la suma de los dos equipos en fixture_stats.
    // Null si falta algún equipo o el dato.
    public static function numeroReal(Fixture $partido, string $dato): ?int
    {
        if ($dato === 'goles') {
            return $partido->home_goals === null || $partido->away_goals === null ? null : $partido->home_goals + $partido->away_goals;
        }

        $filas = FixtureStat::where('fixture_id', $partido->id)
            ->whereIn('team_id', [$partido->home_team_id, $partido->away_team_id])->get();

        if ($filas->count() < 2) {
            return null;
        }

        $suma = 0;

        foreach ($filas as $f) {
            $n = match ($dato) {
                'corners' => $f->corners,
                'tarjetas' => $f->yellow_cards === null || $f->red_cards === null ? null : $f->yellow_cards + $f->red_cards,
                'remates' => $f->shots,
                'remates_a_puerta' => $f->shots_on_target,
            };

            if ($n === null) {
                return null;
            }

            $suma += $n;
        }

        return $suma;
    }
}
