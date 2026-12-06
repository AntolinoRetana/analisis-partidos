<?php

namespace App\Telegram;

use App\Services\Operacion\CopiaDeLaBase;
use Throwable;

// Avisos de fallos: la copia de la base falló o es vieja, o una tarea de ponerse-al-dia terminó con error.
// Uno por día y por motivo, con un mensaje corto y sin datos sensibles. Nunca rompe a quien lo llama.
final class FallosDelSistema
{
    public function __construct(private Avisos $avisos, private CopiaDeLaBase $copia) {}

    public function copiaFallida(string $error): bool
    {
        return $this->avisos->unaVez('fallo_copia', self::hoy(),
            '⚠️ <b>La copia de la base falló</b>'."\n<code>".e(self::corto($error))."</code>\nSe reintenta la próxima hora.");
    }

    // La última copia buena tiene más de 36 horas (o no hay ninguna)
    public function revisarCopia(): bool
    {
        try {
            $ultima = $this->copia->ultima();
        } catch (Throwable) {
            $ultima = null;
        }

        $horas = config('services.telegram.copia_horas');

        if ($ultima && $ultima['fecha']->gt(now()->subHours($horas))) {
            return false;
        }

        $texto = $ultima
            ? "⚠️ <b>La última copia de la base tiene más de {$horas} horas</b>\nEs del ".$ultima['fecha']->copy()->local()->format('d/m H:i').'.'
            : '⚠️ <b>No hay ninguna copia de la base</b>'."\nRevisa BACKUP_DIR en .env.";

        return $this->avisos->unaVez('copia_vieja', self::hoy(), $texto);
    }

    public function tareaFallida(string $tarea, string $salida): bool
    {
        return $this->avisos->unaVez('fallo_tarea', "{$tarea}:".self::hoy(),
            '⚠️ <b>Falló '.e($tarea).'</b>'."\n<code>".e(self::corto($salida))."</code>\nSe reintenta la próxima hora.");
    }

    // El último renglón con texto, sin claves ni rutas largas, de 160 caracteres como máximo
    public static function corto(string $salida): string
    {
        $renglones = array_values(array_filter(array_map('trim', explode("\n", strip_tags($salida)))));
        $ultimo = $renglones === [] ? 'Sin detalle.' : end($renglones);

        return mb_strimwidth(self::sinSecretos($ultimo), 0, 160, '…');
    }

    // Cambia por *** cualquier clave del .env que aparezca en el texto
    public static function sinSecretos(string $texto): string
    {
        $secretos = array_filter([
            config('services.telegram.token'), config('services.api_football.key'), config('services.football_data_org.key'),
            config('database.connections.'.config('database.default').'.password'), config('app.key'),
        ], fn ($s) => is_string($s) && strlen($s) >= 4);

        return ClienteTelegram::sinToken(str_replace($secretos, '***', $texto));
    }

    private static function hoy(): string
    {
        return now()->local()->toDateString();
    }
}
