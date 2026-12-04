<?php

namespace App\Http\Controllers;

use App\Apuestas\AjustesDeApuestas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

// Ajustes de apuestas de cada usuario: banca, porcentaje, límites y máximo del fold
class AjustesDeApuestasController extends Controller
{
    private const NOMBRES = [
        'bankroll' => 'banca de práctica',
        'real_bankroll' => 'banca real',
        'stake_percent' => 'porcentaje por apuesta',
        'daily_limit' => 'límite del día',
        'weekly_limit' => 'límite de la semana',
        'fold_max' => 'máximo del fold',
    ];

    public function edit(Request $request, AjustesDeApuestas $ajustes): View
    {
        $usuario = $request->user();
        $actual = $ajustes->vigentes($usuario);
        $pendiente = $ajustes->pendientes($usuario);

        return view('apuestas.ajustes', [
            'actual' => $actual,
            'pendiente' => $pendiente,
            // El formulario muestra lo último que pidió el usuario (si hay un cambio esperando, ese)
            'valores' => ($pendiente ?? $actual)?->only(AjustesDeApuestas::CAMPOS) ?? config('apuestas.por_defecto') + ['bankroll' => null, 'real_bankroll' => null],
            'mesEnPerdida' => $actual && $ajustes->mesEnPerdida($usuario),
            'rangos' => config('apuestas.rangos'),
            'sinAviso' => config('apuestas.fold_sin_aviso'),
        ]);
    }

    public function update(Request $request, AjustesDeApuestas $ajustes): RedirectResponse
    {
        $r = config('apuestas.rangos');
        $entre = fn (string $c) => "between:{$r[$c][0]},{$r[$c][1]}";
        $datos = $request->validate([
            'bankroll' => ['required', 'numeric', $entre('bankroll')],
            'real_bankroll' => ['nullable', 'numeric', $entre('bankroll')],
            'stake_percent' => ['required', 'numeric', $entre('stake_percent')],
            'daily_limit' => ['required', 'numeric', $entre('daily_limit')],
            'weekly_limit' => ['required', 'numeric', $entre('weekly_limit'), 'gte:daily_limit'],
            'fold_max' => ['required', 'integer', $entre('fold_max')],
        ], [], self::NOMBRES);

        $cambios = $ajustes->guardar($request->user(), $datos);
        $lista = fn (array $campos) => implode(', ', array_map(fn ($c) => self::NOMBRES[$c], $campos));
        $aviso = 'Guardado.';

        if ($cambios['hoy']) {
            $aviso .= ' Desde hoy: '.$lista($cambios['hoy']).'.';
        }

        if ($cambios['lunes']) {
            $aviso .= ' Desde el lunes '.Carbon::parse($cambios['desde'])->format('d/m').': '.$lista($cambios['lunes']).' (sube el riesgo).';
        }

        if (! $cambios['hoy'] && ! $cambios['lunes']) {
            $aviso = 'Sin cambios.';
        }

        return redirect()->route('apuestas.ajustes')->with('aviso', $aviso);
    }
}
