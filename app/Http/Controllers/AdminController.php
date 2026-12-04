<?php

namespace App\Http\Controllers;

use App\Models\ApiUsage;
use App\Services\ApiFootball\ContadorDeConsultas;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(ContadorDeConsultas $contador): View
    {
        $usadas = $contador->usadas('football');
        $limite = $contador->limite();

        return view('admin.index', [
            'usadas' => $usadas,
            'limite' => $limite,
            'quedan' => max(0, $limite - $usadas),
            'porcentaje' => $limite > 0 ? min(100, (int) round($usadas * 100 / $limite)) : 100,
            // La cuota se reinicia a las 00:00 UTC
            'reinicio' => now('UTC')->addDay()->startOfDay()->local(),
            'historial' => ApiUsage::where('api', 'football')->orderByDesc('date')->limit(7)->get(),
            // football-data.org (plan gratis): calendario, resultados y goleadores
            'fdo' => ['usadas' => $contador->usadas('football-data-org'), 'limite' => $contador->limite('football-data-org')],
        ]);
    }
}
