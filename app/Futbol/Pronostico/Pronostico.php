<?php

namespace App\Futbol\Pronostico;

// Lo que el modelo dice de un partido, listo para guardar
final readonly class Pronostico
{
    public function __construct(
        // 'liga' o 'cruzado'
        public string $modelo,
        public float $golesLocal,
        public float $golesVisita,
        // [['mercado' => , 'opcion' => , 'probabilidad' => ], ...]; las que llevan nivel de confianza traen además
        // 'confianza' => , 'senales' => , 'motivos' =>
        public array $mercados,
        // Códigos de los datos que faltaron (config/modelo.php, 'faltan')
        public array $faltan,
        // Números para el reporte
        public array $detalles,
    ) {}

    public function probabilidad(string $mercado, string $opcion): ?float
    {
        foreach ($this->mercados as $m) {
            if ($m['mercado'] === $mercado && $m['opcion'] === $opcion) {
                return $m['probabilidad'];
            }
        }

        return null;
    }
}
