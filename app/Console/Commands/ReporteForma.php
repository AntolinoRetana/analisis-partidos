<?php

namespace App\Console\Commands;

use App\Services\Presentacion\FormaReciente;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

// PDF "Forma reciente" de los partidos de copa de un día (hora de El Salvador). Solo presentación: lee partidos
// jugados guardados, sin consultas a ninguna API, sin cuotas, probabilidades ni niveles.
class ReporteForma extends Command
{
    protected $signature = 'reporte:forma {fecha : Día en hora de El Salvador, AAAA-MM-DD}';

    protected $description = 'Genera el PDF "Forma reciente" de los partidos de copa de un día';

    public function handle(FormaReciente $forma): int
    {
        $fecha = $this->argument('fecha');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! Carbon::canBeCreatedFromFormat($fecha, 'Y-m-d')) {
            $this->error('La fecha va como AAAA-MM-DD, por ejemplo 2026-12-08.');

            return self::FAILURE;
        }

        $partidos = $forma->partidosDelDia($fecha);

        if ($partidos->isEmpty()) {
            $this->info("No hay partidos de copa el {$fecha}: no se generó el PDF.");

            return self::SUCCESS;
        }

        $tz = config('app.display_timezone');
        $pdf = Pdf::loadView('reportes.forma', [
            'dia' => Carbon::parse($fecha, $tz)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY'),
            'generado' => now($tz)->format('d/m/Y H:i'),
            'partidos' => $partidos->map(fn ($f) => ['partido' => $f, 'forma' => $forma->de($f)])->all(),
        ])->setPaper('a4')->setOption('defaultFont', 'DejaVu Sans');

        $carpeta = config('presentacion.reportes.carpeta');
        File::ensureDirectoryExists($carpeta);
        $ruta = "{$carpeta}/forma-{$fecha}.pdf";
        File::put($ruta, $pdf->output());

        $this->info("PDF listo ({$partidos->count()} partidos): {$ruta}");

        return self::SUCCESS;
    }
}
