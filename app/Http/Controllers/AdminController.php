<?php

namespace App\Http\Controllers;

use App\Models\ApiUsage;
use App\Services\ApiFootball\ContadorDeConsultas;
use App\Services\Operacion\CopiaDeLaBase;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(ContadorDeConsultas $contador, CopiaDeLaBase $copias): View
    {
        $usadas = $contador->usadas('football');
        $limite = $contador->limite();
        // Última copia buena de la base: aviso si falta o tiene más de N días
        $copia = $copias->ultima();

        return view('admin.index', [
            'usadas' => $usadas,
            'limite' => $limite,
            'quedan' => max(0, $limite - $usadas),
            'porcentaje' => $limite > 0 ? min(100, (int) round($usadas * 100 / $limite)) : 100,
            // La cuota se reinicia a las 00:00 UTC
            'reinicio' => now('UTC')->addDay()->startOfDay()->local(),
            'historial' => ApiUsage::where('api', 'football')->orderByDesc('date')->limit(7)->get(),
            // football-data.org (plan gratis): calendario, resultados y goleadores
            'copia' => $copia,
            'copiaVieja' => $copia === null || $copia['fecha']->lt(now()->subDays(config('respaldos.dias_aviso'))),
            'copiasConfiguradas' => config('respaldos.configurada'),
            'fdo' => ['usadas' => $contador->usadas('football-data-org'), 'limite' => $contador->limite('football-data-org')],
        ]);
    }
}
