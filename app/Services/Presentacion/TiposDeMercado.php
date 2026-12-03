<?php

namespace App\Services\Presentacion;

// Tipos de mercado de la lista y del reporte (también son los filtros)
class TiposDeMercado
{
    public const TIPOS = [
        'ganador' => 'Ganador',
        'doble' => 'Doble oportunidad',
        'goles' => 'Goles totales',
        'ambos' => 'Ambos marcan',
        'por_equipo' => 'Goles por equipo',
        'remates' => 'Remates',
        'corners' => 'Córners',
        'tarjetas' => 'Tarjetas',
        'goleador' => 'Goleador',
    ];

    // null: no entra en la lista (marcador exacto, doblete)
    public static function de(string $mercado): ?string
    {
        return match (true) {
            $mercado === '1x2' => 'ganador',
            $mercado === 'doble_oportunidad' => 'doble',
            $mercado === 'goles' => 'goles',
            $mercado === 'ambos_marcan' => 'ambos',
            in_array($mercado, ['goles_local', 'goles_visita'], true) => 'por_equipo',
            str_starts_with($mercado, 'remates') => 'remates',
            str_starts_with($mercado, 'corners_') => 'corners',
            str_starts_with($mercado, 'tarjetas_') => 'tarjetas',
            str_starts_with($mercado, 'goleador_') => 'goleador',
            default => null,
        };
    }
}
