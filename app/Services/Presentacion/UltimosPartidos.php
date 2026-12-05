<?php

namespace App\Services\Presentacion;

use App\Futbol\Confianza\Nivel;
use App\Models\Fixture;
use App\Services\Historial\PronosticoVigente;
use Illuminate\Support\Carbon;

// "Últimos partidos" de /historial (solo lo que se muestra; los números de arriba no lo usan): los partidos ya empezados con su pronóstico (PronosticoVigente: el último guardado
// antes del inicio, de la versión más alta), del más nuevo al más viejo, con sus opciones y si acertaron. Solo lee.
final class UltimosPartidos
{
    private const ESPERA_CONTEOS = 'esperando córners y tarjetas (llegan 1 o 2 días después)';

    // [día 'AAAA-MM-DD' (hora de El Salvador) => [['partido' => Fixture, 'opciones' => [...], 'espera' => [...]], ...]]
    // Opción: ['nivel' => Nivel, 'texto' => , 'p' => , 'estado' => 'acierto' | 'fallo' | 'pendiente' | 'anulada' | 'sin_datos']
    public static function de(Carbon $desde, ?int $competicion, ?string $tipo, Nivel $minimo, ?Carbon $ahora = null, bool $ocultarCasiSeguras = true): array
    {
        $cuantos = (int) config('presentacion.historial.ultimos_partidos');
        $partidos = Fixture::with(['homeTeam', 'awayTeam', 'season.competition', 'predictions.markets', 'stats'])
            ->whereHas('predictions')
            ->whereBetween('kickoff_at', [$desde, $ahora ?? now()])
            ->when($competicion, fn ($q) => $q->whereHas('season', fn ($s) => $s->where('competition_id', $competicion)))
            ->orderByDesc('kickoff_at')->orderByDesc('id')
            // Algunos no tienen pronóstico que cuente (fuera de tiempo): se piden de más
            ->limit(2 * $cuantos)
            ->get();

        $salida = [];
        $n = 0;

        foreach ($partidos as $f) {
            if ($n >= $cuantos || ! ($p = PronosticoVigente::de($f, null, $ahora))) {
                continue;
            }

            $n++;

            // Mismos filtros y mismo orden que la lista: nivel y después "sobre lo normal" (MejoresOpciones)
            $opciones = collect(MejoresOpciones::visibles($p, $minimo, $tipo, $ocultarCasiSeguras))
                ->sort(fn ($a, $b) => MejoresOpciones::puntaje($b) <=> MejoresOpciones::puntaje($a))
                ->map(fn ($m) => ['nivel' => Nivel::from($m->confidence), 'p' => (float) $m->probability, 'mercado' => $m->market,
                    'texto' => NombreDeOpcion::texto($m->market, $m->selection, $f->homeTeam->name, $f->awayTeam->name),
                    'estado' => $m->outcome ?? 'pendiente'])
                ->values()->all();

            // Lo real del partido al lado de lo esperado. Si aún no llega (ligas con CSV), se avisa una sola vez.
            $numeros = NumerosDelPartido::delPartido($f, $p);
            $faltanNumeros = $numeros === [] && $f->textoFinal() !== null && $f->season->competition->csv_code !== null;
            $espera = array_values(array_filter(self::espera($opciones), fn ($n) => ! ($faltanNumeros && $n === self::ESPERA_CONTEOS)));

            $salida[$f->kickoff_at->copy()->local()->toDateString()][] = ['partido' => $f, 'opciones' => $opciones,
                'espera' => $espera, 'numeros' => $numeros, 'faltan_numeros' => $faltanNumeros];
        }

        return $salida;
    }

    // Por qué hay opciones con ⏳: córners, tarjetas y remates llegan con el CSV; el goleador, con la tabla
    private static function espera(array $opciones): array
    {
        $notas = [];

        foreach ($opciones as $o) {
            if ($o['estado'] !== 'pendiente') {
                continue;
            }

            $notas[] = match (true) {
                (bool) preg_match('/^(corners|tarjetas|remates)/', $o['mercado']) => self::ESPERA_CONTEOS,
                str_starts_with($o['mercado'], 'goleador_') => 'esperando la tabla de goleadores (llega al día siguiente)',
                default => 'esperando el resultado final',
            };
        }

        return array_values(array_unique($notas));
    }
}
