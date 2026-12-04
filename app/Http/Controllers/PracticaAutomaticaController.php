<?php

namespace App\Http\Controllers;

use App\Evaluacion\ResumenDePracticaAutomatica;
use Illuminate\View\View;

// Página de la práctica automática (paso 6): la misma para todos los usuarios, solo lectura
class PracticaAutomaticaController extends Controller
{
    public function __invoke(ResumenDePracticaAutomatica $resumen): View
    {
        return view('apuestas.automatica', ['datos' => $resumen->resumen()]);
    }
}
