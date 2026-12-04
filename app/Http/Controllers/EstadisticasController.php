<?php

namespace App\Http\Controllers;

use App\Apuestas\EstadisticasDeApuestas;
use App\Evaluacion\AvanceHaciaDineroReal;
use App\Evaluacion\ResumenDePracticaAutomatica;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Fase 5, paso 7: estadísticas (solo lectura). El fantasma y el avance son del sistema; práctica y real, del usuario.
class EstadisticasController extends Controller
{
    public function __invoke(Request $request, ResumenDePracticaAutomatica $fantasma, EstadisticasDeApuestas $estadisticas,
        AvanceHaciaDineroReal $avance): View
    {
        return view('apuestas.estadisticas', [
            'fantasma' => $fantasma->resumen(),
            'practica' => $estadisticas->practica($request->user()),
            'real' => $estadisticas->real($request->user()),
            'avance' => $avance->avance(now()),
            'minimo' => (int) config('apuestas.practica_automatica.minimo'),
        ]);
    }
}
