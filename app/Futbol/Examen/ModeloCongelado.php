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
        if ($mensaje = self::rechazo()) {
            throw new RuntimeException($mensaje);
        }
    }

    // Comandos que recalculan con el modelo: no corren con otro modelo. Devuelve el mensaje o null si se puede.
    public static function rechazo(): ?string
    {
        if (! $diferencias = self::diferencias()) {
            return null;
        }

        return 'El modelo no es el congelado para los exámenes: '.implode('; ', $diferencias).'. '
            .'Los exámenes son de la versión '.config('examenes.congelado.version').' y no se pueden recalcular con otro modelo; '
            .'lo guardado se sigue consultando (examen:resultados, examen:contra-normal, examen:bet365, '
            .'examen:corners-tarjetas, examen:ganancia, examen:senales y examen:ascendidos ya calculados).';
    }

    // Comandos que solo leen lo guardado: aviso claro de que los números no son del modelo actual (null si lo son)
    public static function aviso(): ?string
    {
        if (self::diferencias() === []) {
            return null;
        }

        $c = config('examenes.congelado');

        return "Ojo: estos resultados son del modelo congelado {$c['version']} (huella {$c['huella']}), guardados en la Fase 4. "
            .'El modelo actual es la versión '.VersionDelModelo::version().' (huella '.VersionDelModelo::huella().'): '
            .'sus niveles pueden ser otros. Los exámenes no se repiten con él.';
    }
}
