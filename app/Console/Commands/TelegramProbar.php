<?php

namespace App\Console\Commands;

use App\Telegram\ClienteTelegram;
use Illuminate\Console\Command;

// Manda un mensaje de prueba al chat del .env
class TelegramProbar extends Command
{
    protected $signature = 'telegram:probar';

    protected $description = 'Manda "Conexión lista ✅" al chat de Telegram del .env';

    public function handle(ClienteTelegram $cliente): int
    {
        if (! $cliente->configurado()) {
            $this->error('Faltan TELEGRAM_BOT_TOKEN o TELEGRAM_CHAT_ID en .env.');

            return self::FAILURE;
        }

        if (! $cliente->enviar('Conexión lista ✅')) {
            $this->error('No se pudo enviar (el detalle está en el log).');

            return self::FAILURE;
        }

        $this->info('Enviado. Revisa Telegram.');

        return self::SUCCESS;
    }
}
