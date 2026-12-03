<?php

namespace App\Futbol\Examen;

use App\Futbol\Pronostico\VersionDelModelo;
use RuntimeException;

// Fase 4: los exámenes solo corren con el modelo congelado en config/examenes.php (versión y huella).
// Así ningún cambio hecho después de ver un examen se cuela en sus resultados.
final class ModeloCongelado
{
    // Lista de diferencias con el modelo actual (vacía si es el mismo)
    public static function diferencias(): array
    {
        $congelado = config('examenes.congelado');
        $diferencias = [];

        if (VersionDelModelo::version() !== $congelado['version']) {
            $diferencias[] = "versión {$congelado['version']} congelada, la actual es ".VersionDelModelo::version();
        }

        if (VersionDelModelo::huella() !== $congelado['huella']) {
            $diferencias[] = "huella {$congelado['huella']} congelada, la actual es ".VersionDelModelo::huella()
                .' (cambió config/modelo.php, config/confianza.php o los topes de config/ligas.php)';
        }

        return $diferencias;
    }

    public static function revisar(): void
    {
        if ($diferencias = self::diferencias()) {
            throw new RuntimeException('El modelo no es el congelado para los exámenes: '.implode('; ', $diferencias).'.');
        }
    }
}
