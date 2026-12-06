<?php

namespace App\Console\Commands;

use App\Telegram\Avisos;
use App\Telegram\ClienteTelegram;
use App\Telegram\ResumenDelDia;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

// Resumen del día por Telegram (ponerse-al-dia lo corre desde las 6:00, después de los pronósticos). Solo el de hoy:
// si la laptop se encendió tarde se manda igual, una sola vez, pero nunca el de días pasados. Va al chat personal y,
// si hay TELEGRAM_CANAL_ID, también al canal; cada destino se anota aparte.
class TelegramResumen extends Command
{
    protected $signature = 'telegram:resumen
        {--ver : Solo mostrar el texto tal como se envía (con etiquetas), sin enviarlo}
        {--prueba : Enviarlo ya, sin anotarlo como enviado (para revisar cómo se ve)}
        {--canal : Con --ver o --prueba: la versión del canal (con --prueba, se manda al canal)}
        {--fecha= : Otro día (AAAA-MM-DD), solo con --ver o --prueba}';

    protected $description = 'Manda por Telegram los picks Alta y Media-alta de hoy (una vez al día)';

    // Tipo de aviso de cada destino
    private const TIPOS = ['dia' => ClienteTelegram::CHAT, 'dia_canal' => ClienteTelegram::CANAL];

    public function handle(Avisos $avisos, ClienteTelegram $cliente): int
    {
        $hoy = now()->local()->toDateString();
        $destino = $this->option('canal') ? ClienteTelegram::CANAL : ClienteTelegram::CHAT;

        if ($this->option('ver')) {
            $this->mostrar(self::texto($this->option('fecha') ?: $hoy, $destino));

            return self::SUCCESS;
        }

        // Prueba: va directo al destino y no toca avisos_telegram, así el resumen de verdad sigue pendiente
        if ($this->option('prueba')) {
            $texto = self::texto($this->option('fecha') ?: $hoy, $destino);

            if (! $cliente->configurado($destino) || ! $cliente->enviar($texto, $destino)) {
                $this->error('No se pudo enviar la prueba (falta configurar Telegram o el detalle está en el log).');

                return self::FAILURE;
            }

            $this->mostrar($texto);
            $this->info('Prueba enviada '.($destino === ClienteTelegram::CANAL ? 'al canal' : 'al chat').' (no quedó anotada como enviada).');

            return self::SUCCESS;
        }

        if ($this->option('fecha') || $this->option('canal')) {
            $this->error('Solo se envía el resumen de hoy. Para ver otro día o el canal: --ver o --prueba (con --fecha o --canal).');

            return self::FAILURE;
        }

        $destinos = array_filter(self::TIPOS, fn ($d) => $cliente->configurado($d));

        if (! $avisos->encendido('dia') || $destinos === []) {
            $this->line('Telegram apagado o sin configurar: no se envía nada.');

            return self::SUCCESS;
        }

        $pendientes = array_filter($destinos, fn ($d, $tipo) => ! $avisos->yaEnviado($tipo, $hoy), ARRAY_FILTER_USE_BOTH);

        if ($pendientes === []) {
            $this->line('El resumen de hoy ya se envió.');

            return self::SUCCESS;
        }

        $texto = ResumenDelDia::texto($hoy);
        $fallaron = [];

        foreach ($pendientes as $tipo => $d) {
            if (! $avisos->unaVez($tipo, $hoy, $d === ClienteTelegram::CANAL ? ResumenDelDia::paraCanal($texto) : $texto)) {
                $fallaron[] = $d;
            }
        }

        // Si un destino falla, la tarea queda pendiente y se intenta la hora siguiente (solo ese destino)
        if ($fallaron !== []) {
            $this->error('No se pudo enviar el resumen al '.implode(' ni al ', $fallaron).' (el detalle está en el log).');

            return self::FAILURE;
        }

        $this->info('Resumen del día enviado ('.implode(' y ', $pendientes).').');

        return self::SUCCESS;
    }

    private static function texto(string $fecha, string $destino): string
    {
        $texto = ResumenDelDia::texto($fecha);

        return $destino === ClienteTelegram::CANAL ? ResumenDelDia::paraCanal($texto) : $texto;
    }

    private function mostrar(string $texto): void
    {
        $this->output->writeln($texto, OutputInterface::OUTPUT_RAW);
    }
}
