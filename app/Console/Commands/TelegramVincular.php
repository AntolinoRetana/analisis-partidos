<?php

namespace App\Console\Commands;

use App\Telegram\ClienteTelegram;
use Illuminate\Console\Command;

// Muestra el chat_id de quien le escribió al bot, para ponerlo a mano en TELEGRAM_CHAT_ID. No escribe el .env.
class TelegramVincular extends Command
{
    protected $signature = 'telegram:vincular';

    protected $description = 'Muestra el chat_id de quien le escribió al bot (no cambia el .env)';

    public function handle(ClienteTelegram $cliente): int
    {
        if (blank(config('services.telegram.token'))) {
            $this->error('Falta TELEGRAM_BOT_TOKEN en .env.');

            return self::FAILURE;
        }

        $actualizaciones = $cliente->actualizaciones();

        if ($actualizaciones === null) {
            $this->error('No se pudo hablar con Telegram (revisa el token y el internet; el detalle está en el log).');

            return self::FAILURE;
        }

        $chats = collect($actualizaciones)
            ->map(fn ($a) => $a['message']['chat'] ?? $a['edited_message']['chat'] ?? $a['my_chat_member']['chat'] ?? null)
            ->filter()->unique('id')->values();

        if ($chats->isEmpty()) {
            $this->warn('Nadie le ha escrito al bot todavía. Mándale cualquier mensaje en Telegram y vuelve a correr esto.');

            return self::SUCCESS;
        }

        $this->table(['chat_id', 'Nombre', 'Tipo'], $chats->map(fn ($c) => [
            $c['id'], trim(($c['first_name'] ?? '').' '.($c['last_name'] ?? '')) ?: ($c['title'] ?? $c['username'] ?? '-'), $c['type'] ?? '-',
        ])->all());
        $this->line('Copia el chat_id en TELEGRAM_CHAT_ID del .env y después corre: php artisan telegram:probar');

        return self::SUCCESS;
    }
}
