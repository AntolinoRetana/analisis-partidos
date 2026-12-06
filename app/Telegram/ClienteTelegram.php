<?php

namespace App\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

// Habla con la API de Telegram (sendMessage y getUpdates) con el cliente Http de Laravel. Nunca rompe a quien lo
// llama: si falta el token, no hay internet o Telegram falla, deja una nota en el log (sin el token) y devuelve false.
final class ClienteTelegram
{
    // Telegram acepta hasta 4096 caracteres por mensaje; se deja un poco de margen
    public const MAXIMO = 4000;

    public function configurado(): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.chat_id'));
    }

    // Manda el texto (HTML de Telegram) al chat del .env, partido en varios mensajes si es largo
    public function enviar(string $texto): bool
    {
        if (! $this->configurado()) {
            Log::info('Telegram: falta TELEGRAM_BOT_TOKEN o TELEGRAM_CHAT_ID en .env; el aviso no se envió.');

            return false;
        }

        foreach (self::partir($texto) as $parte) {
            $respuesta = $this->pedir('sendMessage', [
                'chat_id' => config('services.telegram.chat_id'),
                'text' => $parte,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            if (! $respuesta) {
                return false;
            }
        }

        return true;
    }

    // Mensajes que recibió el bot (para averiguar el chat_id). Solo necesita el token.
    public function actualizaciones(): ?array
    {
        if (blank(config('services.telegram.token'))) {
            return null;
        }

        return $this->pedir('getUpdates')?->json('result');
    }

    // Parte un texto largo por renglones (y un renglón larguísimo, por caracteres)
    public static function partir(string $texto, int $maximo = self::MAXIMO): array
    {
        $partes = [];
        $actual = '';

        foreach (explode("\n", $texto) as $renglon) {
            foreach (mb_str_split($renglon, $maximo) ?: [''] as $trozo) {
                $junto = $actual === '' ? $trozo : "{$actual}\n{$trozo}";

                if (mb_strlen($junto) > $maximo) {
                    $partes[] = $actual;
                    $junto = $trozo;
                }

                $actual = $junto;
            }
        }

        $partes[] = $actual;

        return array_values(array_filter($partes, fn ($p) => trim($p) !== ''));
    }

    // Quita el token de cualquier texto (mensajes de error, salidas de comandos)
    public static function sinToken(string $texto): string
    {
        $token = (string) config('services.telegram.token');
        $texto = $token !== '' ? str_replace($token, '***', $texto) : $texto;

        return preg_replace('/bot\d+:[A-Za-z0-9_-]+/', 'bot***', $texto);
    }

    // Una llamada con 10 s de tiempo máximo y 2 reintentos (solo si no hubo conexión o Telegram falló de su lado)
    private function pedir(string $metodo, array $datos = []): ?Response
    {
        $url = rtrim(config('services.telegram.base_url'), '/').'/bot'.config('services.telegram.token').'/'.$metodo;
        $reintentar = fn (Throwable $e) => $e instanceof ConnectionException
            || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429));

        try {
            $respuesta = Http::timeout(config('services.telegram.timeout'))
                ->connectTimeout(config('services.telegram.timeout'))
                ->retry(config('services.telegram.intentos'), config('services.telegram.espera_ms'), $reintentar, throw: false)
                ->asJson()
                ->post($url, $datos);
        } catch (Throwable $e) {
            Log::warning('Telegram: no se pudo conectar ('.self::sinToken(class_basename($e).': '.$e->getMessage()).').');

            return null;
        }

        if (! $respuesta->successful() || $respuesta->json('ok') !== true) {
            Log::warning('Telegram: respondió '.$respuesta->status().' ('.self::sinToken((string) $respuesta->json('description', 'sin detalle')).').');

            return null;
        }

        return $respuesta;
    }
}
