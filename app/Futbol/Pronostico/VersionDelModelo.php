<?php

namespace App\Futbol\Pronostico;

// Qué modelo hizo un pronóstico: la versión escrita a mano y una huella de los parámetros
final class VersionDelModelo
{
    public static function version(): string
    {
        return (string) config('modelo.version');
    }

    // Cambia si cambia cualquier parámetro de config/modelo.php o de la escala de confianza
    public static function huella(): string
    {
        $parametros = config('modelo');
        unset($parametros['version'], $parametros['faltan']);

        return substr(md5(json_encode([$parametros, config('confianza'), config('ligas.confianza_maxima_media')])), 0, 12);
    }
}
