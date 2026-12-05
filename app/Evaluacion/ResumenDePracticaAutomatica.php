<?php

namespace App\Evaluacion;

use App\Console\Commands\ExamenGanancia;
use App\Futbol\Examen\MedidasDelExamen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Resumen de la práctica automática: apuestas, aciertos (dijo contra pasó), ganancia en unidades y ROI, en total, por
// mercado y por nivel. Margen = 2 errores estándar agrupando por partido, como en la Fase 4. Solo lee su tabla.
final class ResumenDePracticaAutomatica
{
    public const MERCADOS = ['1x2' => 'Ganador (1X2)', 'goles' => 'Goles: más/menos 2.5'];

    public const NIVELES = ['alta' => 'Alta', 'media_alta' => 'Media-alta', 'media' => 'Media'];

    // ['total' => fila, 'mercados' => [clave => fila], 'niveles' => [clave => fila], 'sin_cuota' => n, 'cierre' => n,
    //  'versiones' => [...], 'cambios' => n, 'minimo' => n]. Cada fila: ver medir().
    public function resumen(): array
    {
        $filas = $this->filas();
        $conCuota = $filas->whereNotNull('odd_moment');

        return [
            'total' => $this->medir($conCuota),
            'mercados' => array_map(fn ($m) => $this->medir($conCuota->where('market', $m)), array_combine(array_keys(self::MERCADOS), array_keys(self::MERCADOS))),
            'niveles' => array_map(fn ($n) => $this->medir($conCuota->where('confidence', $n)), array_combine(array_keys(self::NIVELES), array_keys(self::NIVELES))),
            'sin_cuota' => $filas->whereNull('odd_moment')->count(),
            'cierre' => $conCuota->where('odd_moment', 'cierre')->count(),
            'versiones' => $filas->pluck('model_version')->unique()->sort()->values()->all(),
            // Cambios de resultado o de cuota después de apostar (practica_automatica_cambios)
            'cambios' => DB::table('practica_automatica_cambios')->count(),
            'minimo' => (int) config('apuestas.practica_automatica.minimo'),
            'meses' => $this->porMes($conCuota),
            // En orden de fecha; caída en % de una banca de 100 unidades, como en los exámenes
            'rachas' => ExamenGanancia::rachas($conCuota->where('outcome', '!=', 'anulada')->map(fn ($f) => (float) $f->profit)->values()->all()),
        ];
    }

    // [mes ('AAAA-MM') => medidas], del más nuevo al más viejo
    private function porMes(Collection $filas): array
    {
        return $filas->groupBy(fn ($f) => self::mes($f->kickoff_at))->sortKeysDesc()->map(fn ($g) => $this->medir($g))->all();
    }

    // Un mercado ('1x2' o 'goles') con esos niveles (para la regla dinero_real: Alta y Media-alta)
    public function mercado(string $mercado, array $niveles): array
    {
        return $this->medir($this->filas()->whereNotNull('odd_moment')->where('market', $mercado)->whereIn('confidence', $niveles));
    }

    // Solo los partidos de esas semanas (lunes en hora de El Salvador, 'AAAA-MM-DD')
    public function enSemanas(array $semanas): array
    {
        return $this->medir($this->filas()->whereNotNull('odd_moment')->filter(fn ($f) => in_array(self::semana($f->kickoff_at), $semanas, true)));
    }

    // Mes de un momento en hora de El Salvador ('AAAA-MM') y su nombre ('diciembre de 2026')
    public static function mes(Carbon|string $momento): string
    {
        return Carbon::parse($momento, 'UTC')->setTimezone(config('app.display_timezone'))->format('Y-m');
    }

    public static function nombreDelMes(string $mes): string
    {
        $nombres = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        [$anio, $numero] = explode('-', $mes);

        return $nombres[(int) $numero - 1]." de {$anio}";
    }

    // Lunes de la semana de un momento, en hora de El Salvador ('AAAA-MM-DD')
    public static function semana(Carbon|string $momento): string
    {
        return Carbon::parse($momento, 'UTC')->setTimezone(config('app.display_timezone'))->startOfWeek(Carbon::MONDAY)->toDateString();
    }

    // Con pocas apuestas no se concluye nada; con suficientes, si el margen cruza cero tampoco
    public static function lectura(array $f, int $minimo): string
    {
        if (! $f['apuestas']) {
            return 'Sin apuestas todavía';
        }

        if ($f['pocos'] || $f['margen'] === null) {
            return "Todavía pocos datos para concluir ({$f['apuestas']} de {$minimo} apuestas)";
        }

        if ($f['roi'] - $f['margen'] > 0) {
            return 'Gana, con margen';
        }

        return $f['roi'] + $f['margen'] < 0 ? 'Pierde, con margen' : 'No se distingue de cero';
    }

    private function filas(): Collection
    {
        return DB::table('practica_automatica as x')
            ->join('fixtures as f', 'f.id', '=', 'x.fixture_id')
            ->orderBy('f.kickoff_at')->orderBy('x.fixture_id')->orderBy('x.market')->orderBy('x.selection')
            ->get(['x.fixture_id', 'x.model_version', 'x.market', 'x.confidence', 'x.outcome', 'x.odd_moment', 'x.profit',
                'x.probability', 'f.kickoff_at']);
    }

    // apuestas, aciertos, dijo (probabilidad media del sistema), paso (aciertos / apuestas), anuladas, ganancia (u),
    // roi, margen y pocos. Las anuladas devuelven la unidad: no cuentan como apuesta ni en el ROI.
    private function medir(Collection $filas): array
    {
        $jugadas = $filas->where('outcome', '!=', 'anulada');
        $n = $jugadas->count();
        $porPartido = [];

        foreach ($jugadas as $f) {
            $porPartido[$f->fixture_id][0] = ($porPartido[$f->fixture_id][0] ?? 0.0) + (float) $f->profit;
            $porPartido[$f->fixture_id][1] = ($porPartido[$f->fixture_id][1] ?? 0) + 1;
        }

        [$roi, $error] = MedidasDelExamen::mediaAgrupada($porPartido);
        $aciertos = $jugadas->where('outcome', 'acierto')->count();

        return [
            'apuestas' => $n,
            'aciertos' => $aciertos,
            'dijo' => $n ? $jugadas->avg(fn ($f) => (float) $f->probability) : null,
            'paso' => $n ? $aciertos / $n : null,
            'anuladas' => $filas->count() - $n,
            'ganancia' => round($jugadas->sum(fn ($f) => (float) $f->profit), 2),
            'roi' => $n ? $roi : null,
            // Con un solo partido no hay margen que medir
            'margen' => $n && is_finite($error) ? config('examenes.errores_estandar') * $error : null,
            'pocos' => $n < (int) config('apuestas.practica_automatica.minimo'),
        ];
    }
}
