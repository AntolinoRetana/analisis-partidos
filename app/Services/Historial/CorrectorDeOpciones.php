<?php

namespace App\Services\Historial;

use App\Futbol\Patrones\Eventos;
use App\Futbol\Patrones\PartidoDelEquipo;

// Dice si una opción del pronóstico se cumplió, con el marcador de 90 minutos y las estadísticas del partido.
// Usa los mismos eventos que los patrones. No lee la base.
final class CorrectorDeOpciones
{
    private array $eventos;

    // $lineas: config('modelo.lineas') si no se dan
    public function __construct(?array $lineas = null)
    {
        $this->eventos = Eventos::catalogo($lineas ?? config('modelo.lineas'));
    }

    // Se puede corregir con el partido (sin goleador ni doblete, que van aparte)
    public function corregible(string $mercado, string $opcion): bool
    {
        return $mercado === 'marcador' || isset($this->eventos[Eventos::deMercado($mercado, $opcion, true) ?? '']);
    }

    // true: se cumplió; false: no; null: falta el dato (por ejemplo, córners que aún no llegan)
    public function cumplio(string $mercado, string $opcion, PartidoDelEquipo $delLocal): ?bool
    {
        if ($mercado === 'marcador') {
            return $opcion === "{$delLocal->golesPropios}-{$delLocal->golesRival}";
        }

        $evento = $this->eventos[Eventos::deMercado($mercado, $opcion, true) ?? ''] ?? null;

        return $evento ? ($evento['pasa'])($delLocal->propio(), $delLocal->rival()) : null;
    }
}
