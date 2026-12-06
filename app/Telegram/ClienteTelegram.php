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

    // Destinos: el chat personal o el canal de solo lectura
    public const CHAT = 'chat';

    public const CANAL = 'canal';

    private const CLAVE = [self::CHAT => 'chat_id', self::CANAL => 'canal_id'];

    public function configurado(string $destino = self::CHAT): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.'.self::CLAVE[$destino]));
    }

    // Manda el texto (HTML de Telegram) al chat o al canal del .env, partido en varios mensajes si es largo
    public function enviar(string $texto, string $destino = self::CHAT): bool
    {
        if (! $this->configurado($destino)) {
            Log::info('Telegram: falta TELEGRAM_BOT_TOKEN o '.($destino === self::CANAL ? 'TELEGRAM_CANAL_ID' : 'TELEGRAM_CHAT_ID').' en .env; el aviso no se envió.');

            return false;
        }

        foreach (self::partir($texto) as $parte) {
            $respuesta = $this->pedir('sendMessage', [
                'chat_id' => config('services.telegram.'.self::CLAVE[$destino]),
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

    // Parte un texto largo entre partidos o entre ligas, nunca dentro de una etiqueta: un renglón con sangría va
    // pegado al de arriba (los picks con su partido) y, si se puede, se corta en un renglón en blanco (entre ligas).
    // Cada parte queda con sus etiquetas cerradas: un <blockquote> abierto se cierra y se vuelve a abrir en la siguiente.
    public static function partir(string $texto, int $maximo = self::MAXIMO): array
    {
        $partes = [];
        $prefijo = '';
        $actual = [];

        foreach (self::unidades($texto, $maximo) as $unidad) {
            if ($actual !== [] && mb_strlen(self::cerrada($prefijo, [...$actual, $unidad])) > $maximo) {
                $corte = count($actual);
                $blanco = self::ultimoBlanco($actual);

                if ($blanco > 0) {
                    $abierto = self::reabrir($prefijo.implode("\n", array_slice($actual, 0, $blanco)));

                    if (mb_strlen(self::cerrada($abierto, [...array_slice($actual, $blanco), $unidad])) <= $maximo) {
                        $corte = $blanco;
                    }
                }

                $partes[] = self::cerrada($prefijo, array_slice($actual, 0, $corte));
                $prefijo = self::reabrir($prefijo.implode("\n", array_slice($actual, 0, $corte)));
                $actual = array_slice($actual, $corte);
            }

            $actual[] = $unidad;
        }

        $partes[] = self::cerrada($prefijo, $actual);

        return array_values(array_filter($partes, fn ($p) => trim(strip_tags($p)) !== ''));
    }

    // Quita el token de cualquier texto (mensajes de error, salidas de comandos)
    public static function sinToken(string $texto): string
    {
        $token = (string) config('services.telegram.token');
        $texto = $token !== '' ? str_replace($token, '***', $texto) : $texto;

        return preg_replace('/bot\d+:[A-Za-z0-9_-]+/', 'bot***', $texto);
    }

    // Renglones, con los de sangría pegados al de arriba. Una unidad que no cabe sola se parte por caracteres, sin
    // etiquetas (solo pasaría con un renglón larguísimo).
    private static function unidades(string $texto, int $maximo): array
    {
        $unidades = [];

        foreach (explode("\n", $texto) as $renglon) {
            if (str_starts_with($renglon, ' ') && $unidades !== [] && end($unidades) !== '') {
                $unidades[count($unidades) - 1] .= "\n".$renglon;
            } else {
                $unidades[] = $renglon;
            }
        }

        // Un renglón que deja una etiqueta abierta (el título de "Ya empezaron") va pegado a lo que sigue
        $juntas = [];
        $pegar = false;

        foreach ($unidades as $unidad) {
            if ($pegar) {
                $juntas[count($juntas) - 1] .= "\n".$unidad;
                $pegar = $unidad === '';
            } else {
                $juntas[] = $unidad;
                $pegar = self::abiertas($unidad) !== [];
            }
        }

        $unidades = $juntas;
        $largo = $maximo - 50;

        return array_merge(...array_map(fn ($u) => mb_strlen($u) <= $largo ? [$u]
            : array_map('e', mb_str_split(html_entity_decode(strip_tags($u)), $largo)), $unidades));
    }

    private static function ultimoBlanco(array $unidades): int
    {
        for ($i = count($unidades) - 1; $i > 0; $i--) {
            if ($unidades[$i] === '') {
                return $i;
            }
        }

        return 0;
    }

    // Una parte: lo que quedó abierto de la anterior, sus renglones (sin blancos en las puntas) y los cierres
    private static function cerrada(string $prefijo, array $unidades): string
    {
        while ($unidades !== [] && $unidades[0] === '') {
            array_shift($unidades);
        }

        while ($unidades !== [] && end($unidades) === '') {
            array_pop($unidades);
        }

        $html = $prefijo.implode("\n", $unidades);

        return $html.implode('', array_map(fn ($t) => "</{$t[0]}>", array_reverse(self::abiertas($html))));
    }

    // Las etiquetas que quedaron abiertas, para abrirlas otra vez al empezar la parte siguiente
    private static function reabrir(string $html): string
    {
        return implode('', array_column(self::abiertas($html), 1));
    }

    // [[nombre, etiqueta completa], ...] de las etiquetas abiertas sin cerrar (el texto de datos va escapado)
    private static function abiertas(string $html): array
    {
        $pila = [];
        preg_match_all('/<(\/?)([a-z]+)[^>]*>/i', $html, $etiquetas, PREG_SET_ORDER);

        foreach ($etiquetas as [$completa, $cierra, $nombre]) {
            if ($cierra === '') {
                $pila[] = [$nombre, $completa];

                continue;
            }

            for ($i = count($pila) - 1; $i >= 0; $i--) {
                if ($pila[$i][0] === $nombre) {
                    array_splice($pila, $i, 1);
                    break;
                }
            }
        }

        return $pila;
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
