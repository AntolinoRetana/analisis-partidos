<?php

namespace App\Http\Controllers;

use App\Services\Historial\LectorDelHistorial;
use App\Services\Historial\TablasDelHistorial;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Historial de aciertos: lo ven todos los usuarios (los pronósticos son los mismos para todos)
class HistorialController extends Controller
{
    public function index(Request $request, LectorDelHistorial $lector): View
    {
        $versiones = $lector->versiones();
        $version = in_array($request->query('version'), $versiones, true) ? $request->query('version') : null;
        $competicion = $request->integer('competicion') ?: null;
        $tipo = is_string($request->query('tipo')) && array_key_exists($request->query('tipo'), TiposDeMercado::TIPOS) ? $request->query('tipo') : null;

        $filas = $lector->filas($version, $competicion, $tipo);
        $tablas = TablasDelHistorial::desdeConfig();
        // Por versión: cada una con todos sus partidos, sin el filtro de versión
        $todasLasVersiones = [];

        foreach ($versiones as $v) {
            $todasLasVersiones = array_merge($todasLasVersiones, $lector->filas($v, $competicion, $tipo));
        }

        $conNivel = array_filter($filas, fn ($f) => $f['nivel'] !== null);
        usort($conNivel, fn ($a, $b) => [$b['inicio'], $b['p']] <=> [$a['inicio'], $a['p']]);

        return view('historial.index', [
            'filtros' => ['version' => $version, 'competicion' => $competicion, 'tipo' => $tipo],
            'versiones' => $versiones,
            'ligas' => $lector->ligas(),
            'estados' => $lector->estados($competicion),
            // Candado propio: lo guardado desde el inicio no cuenta y se muestra aparte, con los cambios de hora
            'fuera' => $lector->fueraDeTiempo($competicion),
            'cambiosDeHora' => $lector->cambiosDeHora($competicion),
            'porNivel' => $tablas->porNivel($filas),
            'porTipo' => $tablas->por($filas, 'tipo'),
            'porLiga' => $tablas->por($filas, 'liga'),
            'porVersion' => $tablas->por($todasLasVersiones, 'version'),
            'sobre' => $tablas->sobreLoNormal($filas),
            'brier' => $tablas->brierContraLoNormal($filas),
            'ajusteBajas' => $tablas->ajustePorBajas($filas),
            'porRevision' => $tablas->porRevision($filas),
            'ultimas' => array_slice($conNivel, 0, 30),
        ]);
    }
}
