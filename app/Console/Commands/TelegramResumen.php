<?php

namespace App\Console\Commands;

use App\Telegram\Avisos;
use App\Telegram\ClienteTelegram;
use App\Telegram\ResumenDelDia;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

// Resumen del día por Telegram (ponerse-al-dia lo corre desde las 6:00, después de los pronósticos). Solo el de hoy:
// si la laptop se encendió tarde se manda igual, una sola vez, pero nunca el de días pasados.
class TelegramResumen extends Command
{
    protected $signature = 'telegram:resumen
        {--ver : Solo mostrar el texto tal como se envía (con etiquetas), sin enviarlo}
        {--prueba : Enviarlo ya, sin anotarlo como enviado (para revisar cómo se ve)}
        {--fecha= : Otro día (AAAA-MM-DD), solo con --ver o --prueba}';

    protected $description = 'Manda por Telegram los picks Alta y Media-alta de hoy (una vez al día)';

    public function handle(Avisos $avisos, ClienteTelegram $cliente): int
    {
        $hoy = now()->local()->toDateString();

        if ($this->option('ver')) {
            $this->output->writeln(ResumenDelDia::texto($this->option('fecha') ?: $hoy), OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        }

        // Prueba: va directo al chat y no toca avisos_telegram, así el resumen de verdad sigue pendiente
        if ($this->option('prueba')) {
            $texto = ResumenDelDia::texto($this->option('fecha') ?: $hoy);

            if (! $cliente->configurado() || ! $cliente->enviar($texto)) {
                $this->error('No se pudo enviar la prueba (falta configurar Telegram o el detalle está en el log).');

                return self::FAILURE;
            }

            $this->output->writeln($texto, OutputInterface::OUTPUT_RAW);
            $this->info('Prueba enviada (no quedó anotada como enviada).');

            return self::SUCCESS;
        }

        if ($this->option('fecha')) {
            $this->error('Solo se envía el resumen de hoy. Para ver otro día: --ver o --prueba con --fecha=AAAA-MM-DD');

            return self::FAILURE;
        }

        if (! $avisos->encendido('dia') || ! $cliente->configurado()) {
            $this->line('Telegram apagado o sin configurar: no se envía nada.');

            return self::SUCCESS;
        }

        if ($avisos->yaEnviado('dia', $hoy)) {
            $this->line('El resumen de hoy ya se envió.');

            return self::SUCCESS;
        }

        // Si Telegram falla, la tarea queda pendiente y se intenta la hora siguiente
        if (! $avisos->unaVez('dia', $hoy, ResumenDelDia::texto($hoy))) {
            $this->error('No se pudo enviar el resumen (el detalle está en el log).');

            return self::FAILURE;
        }

        $this->info('Resumen del día enviado.');

        return self::SUCCESS;
    }
}
