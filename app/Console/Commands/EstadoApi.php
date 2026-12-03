<?php

namespace App\Console\Commands;

use App\Services\ApiFootball\ClienteApiFootball;
use App\Services\ApiFootball\ContadorDeConsultas;
use Illuminate\Console\Command;
use RuntimeException;

class EstadoApi extends Command
{
    protected $signature = 'api:estado';

    protected $description = 'Muestra el plan y el consumo en API-Football (gasta hasta 1 consulta)';

    public function handle(ClienteApiFootball $api, ContadorDeConsultas $contador): int
    {
        try {
            $estado = $api->get('status')['response'] ?? [];
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // No se muestran los datos personales de la cuenta
        unset($estado['account']);

        $this->table(['Dato', 'Valor'], [
            ['Plan', $estado['subscription']['plan'] ?? '?'],
            ['Activo', ($estado['subscription']['active'] ?? false) ? 'sí' : 'no'],
            ['Vence', $estado['subscription']['end'] ?? '?'],
            ['Consultas hoy según la API', $estado['requests']['current'] ?? '?'],
            // El nuestro cuenta también las rechazadas: es el que bloquea al llegar al límite
            ['Consultas hoy según el sistema', $contador->usadas('football')],
            ['Límite por día', $estado['requests']['limit_day'] ?? '?'],
        ]);

        // Cualquier otro dato que mande la API
        unset($estado['subscription'], $estado['requests']);

        if ($estado !== []) {
            $this->line(json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }

        return self::SUCCESS;
    }
}
