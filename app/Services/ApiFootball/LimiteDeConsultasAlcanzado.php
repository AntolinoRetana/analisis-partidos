<?php

namespace App\Services\ApiFootball;

use RuntimeException;

class LimiteDeConsultasAlcanzado extends RuntimeException
{
    public function __construct(string $api, int $limite)
    {
        parent::__construct("Se alcanzó el límite de {$limite} consultas de hoy para {$api}. Se reinicia a las 00:00 UTC.");
    }
}
