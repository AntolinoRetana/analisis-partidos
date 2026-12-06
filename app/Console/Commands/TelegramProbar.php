<?php

namespace App\Console\Commands;

use App\Telegram\ClienteTelegram;
use Illuminate\Console\Command;

// Manda un mensaje de prueba al chat del .env (o al canal, con --canal)
class TelegramProbar extends Command
{
    protected $signature = 'telegram:probar {--canal : Mandarlo al canal (TELEGRAM_CANAL_ID) en vez del chat}';

    protected $description = 'Manda "Conexión lista ✅" al chat de Telegram del .env (o al canal)';

    public function handle(ClienteTelegram $cliente): int
    {
        $destino = $this->option('canal') ? ClienteTelegram::CANAL : ClienteTelegram::CHAT;

        if (! $cliente->configurado($destino)) {
            $this->error('Faltan TELEGRAM_BOT_TOKEN o '.($this->option('canal') ? 'TELEGRAM_CANAL_ID' : 'TELEGRAM_CHAT_ID').' en .env.');

            return self::FAILURE;
        }

        if (! $cliente->enviar('Conexión lista ✅', $destino)) {
            $this->error('No se pudo enviar (el detalle está en el log).');

            return self::FAILURE;
        }

        $this->info('Enviado. Revisa Telegram.');

        return self::SUCCESS;
    }
}
