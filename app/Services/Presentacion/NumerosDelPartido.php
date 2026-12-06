<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use App\Models\Prediction;

// Números reales de un partido jugado (fixture_stats: córners, tarjetas, remates y remates al arco), al lado de lo
// que esperaba el pronóstico (details.conteos). Solo presentación: no se calcula nada nuevo.
final class NumerosDelPartido
{
    // dato del pronóstico => [nombre en pantalla, columnas de fixture_stats que se suman]
    private const DATOS = [
        'corners' => ['Córners', ['corners']],
        // Tarjetas = amarillas + rojas, como en el modelo
        'tarjetas' => ['Tarjetas', ['yellow_cards', 'red_cards']],
        'remates' => ['Remates', ['shots']],
        'remates_a_puerta' => ['Al arco', ['shots_on_target']],
    ];

    // Lista de ['nombre' => , 'real' => total, 'esperado' => total o null], o [] si aún no hay datos.
    // Necesita la relación 'stats' (se carga si falta).
    public static function delPartido(Fixture $f, ?Prediction $p): array
    {
        $salida = [];

        foreach (self::DATOS as $dato => [$nombre, $columnas]) {
            $local = self::valor($f, $f->home_team_id, $columnas);
            $visita = self::valor($f, $f->away_team_id, $columnas);

            if ($local === null || $visita === null) {
                continue;
            }

            $c = $p?->details['conteos'][$dato] ?? null;
            $esperado = isset($c['local'], $c['visita']) ? (float) $c['local'] + (float) $c['visita'] : null;
            $salida[] = ['nombre' => $nombre, 'real' => $local + $visita, 'esperado' => $esperado];
        }

        return $salida;
    }

    // Total del partido por dato del pronóstico: ['corners' => 12, 'tarjetas' => null, ...]
    public static function totales(Fixture $f): array
    {
        $salida = [];

        foreach (self::DATOS as $dato => [, $columnas]) {
            $local = self::valor($f, $f->home_team_id, $columnas);
            $visita = self::valor($f, $f->away_team_id, $columnas);
            $salida[$dato] = $local === null || $visita === null ? null : $local + $visita;
        }

        return $salida;
    }

    // Desde un equipo: lista de ['nombre' => , 'favor' => , 'contra' => ], o [] si no hay datos. Lleva también las
    // faltas (solo aquí, en el detalle de "Cómo llegan": el modelo no las calcula)
    public static function aFavorYEnContra(Fixture $f, int $equipo): array
    {
        $rival = $f->home_team_id === $equipo ? $f->away_team_id : $f->home_team_id;
        $salida = [];

        foreach ([...self::DATOS, 'faltas' => ['Faltas', ['fouls']]] as [$nombre, $columnas]) {
            $favor = self::valor($f, $equipo, $columnas);
            $contra = self::valor($f, $rival, $columnas);

            if ($favor !== null && $contra !== null) {
                $salida[] = ['nombre' => $nombre, 'favor' => $favor, 'contra' => $contra];
            }
        }

        return $salida;
    }

    private static function valor(Fixture $f, int $equipo, array $columnas): ?int
    {
        $fila = $f->stats->firstWhere('team_id', $equipo);
        $suma = 0;

        foreach ($columnas as $columna) {
            if ($fila?->{$columna} === null) {
                return null;
            }

            $suma += (int) $fila->{$columna};
        }

        return $suma;
    }
}
