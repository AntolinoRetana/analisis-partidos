<?php

namespace App\Telegram;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

// Manda un aviso una sola vez (tabla avisos_telegram, tipo + clave únicos) si su interruptor está encendido.
// Primero lo anota y después lo manda: si el envío falla, lo borra para que se intente otra vez más tarde.
// Cada destino es un tipo aparte ('dia' al chat, 'dia_canal' al canal): si uno falla, el otro no se repite.
// Al canal solo va el resumen del día; resultados y fallos son privados. Nunca rompe a quien lo llama.
final class Avisos
{
    // Interruptor de .env que manda en cada tipo
    private const INTERRUPTOR = [
        'dia' => 'dia',
        'dia_canal' => 'dia',
        'resultado' => 'resultados',
        'fallo_copia' => 'fallos',
        'copia_vieja' => 'fallos',
        'fallo_tarea' => 'fallos',
    ];

    // Tipos que van al canal; todos los demás, solo al chat personal
    private const AL_CANAL = ['dia_canal'];

    public function __construct(private ClienteTelegram $cliente) {}

    public static function destino(string $tipo): string
    {
        return in_array($tipo, self::AL_CANAL, true) ? ClienteTelegram::CANAL : ClienteTelegram::CHAT;
    }

    public function encendido(string $tipo): bool
    {
        return (bool) config('services.telegram.avisos.'.self::INTERRUPTOR[$tipo]);
    }

    public function yaEnviado(string $tipo, string $clave): bool
    {
        return DB::table('avisos_telegram')->where('tipo', $tipo)->where('clave', $clave)->exists();
    }

    // Claves de un tipo ya enviadas
    public function enviadas(string $tipo): array
    {
        return DB::table('avisos_telegram')->where('tipo', $tipo)->pluck('clave')->all();
    }

    // true solo si se mandó ahora
    public function unaVez(string $tipo, string $clave, string $texto): bool
    {
        return $this->unaVezVarias($tipo, [$clave], $texto);
    }

    // Un solo mensaje para varias claves (por ejemplo, varias apuestas liquidadas juntas)
    public function unaVezVarias(string $tipo, array $claves, string $texto): bool
    {
        if ($claves === [] || ! $this->encendido($tipo)) {
            return false;
        }

        if (! $this->cliente->configurado(self::destino($tipo))) {
            Log::info("Telegram: aviso '{$tipo}' sin enviar, falta TELEGRAM_BOT_TOKEN o el chat en .env.");

            return false;
        }

        try {
            // Se anota cada clave; las que otra corrida ya anotó no cuentan. Si alguna ya estaba, no se manda nada.
            $mias = [];

            foreach ($claves as $clave) {
                if (DB::table('avisos_telegram')->insertOrIgnore(['tipo' => $tipo, 'clave' => (string) $clave, 'enviado_at' => now()])) {
                    $mias[] = (string) $clave;
                }
            }

            if (count($mias) < count($claves)) {
                DB::table('avisos_telegram')->where('tipo', $tipo)->whereIn('clave', $mias)->delete();

                return false;
            }

            if (! $this->cliente->enviar($texto, self::destino($tipo))) {
                DB::table('avisos_telegram')->where('tipo', $tipo)->whereIn('clave', $mias)->delete();

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::warning("Telegram: aviso '{$tipo}' sin enviar (".ClienteTelegram::sinToken($e->getMessage()).').');

            return false;
        }
    }
}
