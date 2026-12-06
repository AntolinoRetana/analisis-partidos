<?php

namespace App\Http\Controllers;

use App\Evaluacion\AvanceHaciaDineroReal;
use App\Futbol\Confianza\Nivel;
use App\Models\Fixture;
use App\Services\Historial\LectorDelHistorial;
use App\Services\Historial\TablasDelHistorial;
use App\Services\Presentacion\Calendario;
use App\Services\Presentacion\DueloDirecto;
use App\Services\Presentacion\ResumenDelHistorial;
use App\Services\Presentacion\TiposDeMercado;
use App\Services\Presentacion\UltimosPartidos;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

// Historial de aciertos: lo ven todos los usuarios (los pronósticos son los mismos para todos). Responde, en orden:
// ¿le atina el modelo?, ¿en qué más y en qué menos?, ¿qué pasó en los últimos partidos? Lo demás va en "Más detalles".
// Solo presentación: las cuentas son las de siempre (LectorDelHistorial y TablasDelHistorial).
class HistorialController extends Controller
{
    // Marca cada fila con 'Con rotaciones' u 'Otros' (Calendario, una sola consulta para todos los partidos)
    private static function conRotaciones(array $filas): array
    {
        $partidos = Fixture::with('season')->whereIn('id', array_unique(array_column($filas, 'partido')))->get();
        $rotaciones = Calendario::de($partidos);

        return array_map(fn ($f) => $f + ['rotaciones' => ($rotaciones[$f['partido']]['rotaciones'] ?? false) ? 'Con rotaciones' : 'Otros'], $filas);
    }

    public function index(Request $request, LectorDelHistorial $lector, AvanceHaciaDineroReal $avance): View
    {
        $versiones = $lector->versiones();
        $version = in_array($request->query('version'), $versiones, true) ? $request->query('version') : null;
        $competicion = $request->integer('competicion') ?: null;
        $tipo = is_string($request->query('tipo')) && array_key_exists($request->query('tipo'), TiposDeMercado::TIPOS) ? $request->query('tipo') : null;
        $periodo = array_key_exists((string) $request->query('periodo'), config('presentacion.historial.periodos')) ? (string) $request->query('periodo') : 'temporada';
        // Nivel mínimo: por defecto Media o más; "todos" incluye Baja
        $nivel = $request->query('nivel') === 'todos' ? Nivel::Baja : (Nivel::tryFrom((string) $request->query('nivel')) ?? Nivel::Media);
        $desde = ResumenDelHistorial::desde($periodo, now());
        // Como en la lista: las casi seguras se esconden por defecto (solo en "Últimos partidos")
        $ocultar = $request->query('casi') !== '0';

        // Del periodo, con todos los niveles (Más detalles) y desde el nivel elegido (lo de arriba)
        $enElPeriodo = fn (array $filas) => array_values(array_filter($filas, fn ($f) => Carbon::parse($f['inicio'], 'UTC')->gte($desde)));
        $filas = $enElPeriodo($lector->filas($version, $competicion, $tipo));
        $elegidas = ResumenDelHistorial::filtrar($filas, $desde, $nivel);
        $tablas = TablasDelHistorial::desdeConfig();
        // Por versión: cada una con todos sus partidos, sin el filtro de versión
        $todasLasVersiones = [];

        foreach ($versiones as $v) {
            $todasLasVersiones = array_merge($todasLasVersiones, $enElPeriodo($lector->filas($v, $competicion, $tipo)));
        }

        $conNivel = array_filter($filas, fn ($f) => $f['nivel'] !== null);
        usort($conNivel, fn ($a, $b) => [$b['inicio'], $b['p']] <=> [$a['inicio'], $a['p']]);

        return view('historial.index', [
            'filtros' => ['periodo' => $periodo === 'temporada' ? null : $periodo, 'competicion' => $competicion, 'tipo' => $tipo,
                'nivel' => $nivel === Nivel::Media ? null : ($nivel === Nivel::Baja ? 'todos' : $nivel->value), 'version' => $version,
                'casi' => $ocultar ? null : '0'],
            'periodo' => $periodo,
            'nivel' => $nivel,
            'tipo' => $tipo,
            'competicion' => $competicion,
            'version' => $version,
            'versiones' => $versiones,
            'ligas' => $lector->ligas(),
            // Arriba: ¿le atina? (Alta y Media-alta con su propio nivel, aunque el filtro diga otro) y el avance
            'marcadas' => count($elegidas),
            'alta' => ResumenDelHistorial::aciertos(array_filter($filas, fn ($f) => $f['nivel'] === Nivel::Alta->value)),
            'mediaAlta' => ResumenDelHistorial::aciertos(array_filter($filas, fn ($f) => $f['nivel'] === Nivel::MediaAlta->value)),
            'avance' => $avance->avance(now()),
            // ¿En qué le atina más y en qué menos?
            'nivelesArriba' => ResumenDelHistorial::porNivel($elegidas),
            'mercadosArriba' => ResumenDelHistorial::porMercado($elegidas),
            // ¿Qué pasó en los últimos partidos?
            'ocultar' => $ocultar,
            'ultimosPartidos' => UltimosPartidos::de($desde, $competicion, $tipo, $nivel, null, $ocultar),
            // Más detalles (lo de siempre, con el periodo, la liga, el mercado y la versión)
            'estados' => $lector->estados($competicion),
            'porNivel' => $tablas->porNivel($filas),
            'porTipo' => $tablas->por($filas, 'tipo'),
            'porLiga' => $tablas->por($filas, 'liga'),
            // Derbis (lista de config/presentacion.php) contra los demás: solo para medir
            'porDerbi' => $tablas->por(array_map(fn ($f) => $f + ['derbi' => DueloDirecto::esDerbi($f['local'], $f['visita']) ? 'Derbis' : 'Otros'], $filas), 'derbi'),
            // Partidos con "posibles rotaciones" por calendario contra los demás: solo para medir
            'porRotaciones' => $tablas->por(self::conRotaciones($filas), 'rotaciones'),
            'porVersion' => $tablas->por($todasLasVersiones, 'version'),
            'sobre' => $tablas->sobreLoNormal($filas),
            'brier' => $tablas->brierContraLoNormal($filas),
            'ajusteBajas' => $tablas->ajustePorBajas($filas),
            'porRevision' => $tablas->porRevision($filas),
            'ultimas' => array_slice($conNivel, 0, 30),
            // Candado propio: lo guardado desde el inicio no cuenta y se muestra aparte, con los cambios de hora
            'fuera' => $lector->fueraDeTiempo($competicion),
            'cambiosDeHora' => $lector->cambiosDeHora($competicion),
        ]);
    }
}
