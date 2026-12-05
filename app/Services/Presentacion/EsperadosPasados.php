<?php

namespace App\Services\Presentacion;

use App\Futbol\Pronostico\Pronosticador;
use App\Models\EsperadoPasado;
use App\Models\Fixture;
use App\Services\Historial\PronosticoVigente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

// "Cómo llegan": lo que esperaba el modelo (total del partido) en los partidos pasados de cada equipo.
// Si el partido tiene pronóstico guardado antes del inicio (PronosticoVigente), se usa ese. Si no, se calcula con el
// modelo vigente y solo con datos de antes (corte al inicio del día del partido, como en los exámenes) y se guarda en
// esperados_pasados, aparte de predictions. No cambia el modelo; solo lo lee esta pantalla.
final class EsperadosPasados
{
    public const DATOS = ['corners', 'tarjetas', 'remates', 'remates_a_puerta'];

    private const SEGUNDOS_POR_DIA = 86400;

    // ['corners' => total o null, ...] o null si no hay nada (copas, partido sin calcular)
    public static function de(Fixture $partido): ?array
    {
        if ($p = PronosticoVigente::de($partido)) {
            return self::totales($p->details['conteos'] ?? []);
        }

        $fila = EsperadoPasado::where('fixture_id', $partido->id)->where('model_version', config('modelo.version'))->first();

        $totales = $fila ? array_combine(self::DATOS, array_map(fn ($d) => $fila->{$d}, self::DATOS)) : [];

        return array_filter($totales, fn ($v) => $v !== null) === [] ? null : $totales;
    }

    // Local + visita de lo guardado en details.conteos; null si ninguno tiene dato
    public static function totales(array $conteos): ?array
    {
        $totales = [];

        foreach (self::DATOS as $d) {
            $c = $conteos[$d] ?? null;
            $totales[$d] = isset($c['local'], $c['visita']) ? (float) $c['local'] + (float) $c['visita'] : null;
        }

        return array_filter($totales, fn ($v) => $v !== null) === [] ? null : $totales;
    }

    // Partidos jugados de esta temporada de las ligas activas con CSV, sin pronóstico guardado antes del inicio y aún
    // sin calcular con la versión vigente. Del más viejo al más nuevo.
    public static function pendientes(): Collection
    {
        return Fixture::with(['season.competition', 'predictions'])
            ->whereHas('season', fn ($s) => $s->where('current', true)
                ->whereHas('competition', fn ($c) => $c->where('active', true)->where('type', 'liga')->whereNotNull('csv_code')))
            ->whereIn('status', Fixture::TERMINADO)
            ->where('kickoff_at', '<', now())
            ->whereNotExists(fn ($q) => $q->from('esperados_pasados')->whereColumn('esperados_pasados.fixture_id', 'fixtures.id')
                ->where('model_version', config('modelo.version')))
            ->orderBy('kickoff_at')->orderBy('id')
            ->get()
            ->reject(fn (Fixture $f) => PronosticoVigente::de($f) !== null)
            ->values();
    }

    // Calcula y guarda los pendientes. Devuelve ['calculados' => , 'sin_datos' => ]. $avance se llama con cada partido.
    public static function llenar(?callable $avance = null): array
    {
        $cuenta = ['calculados' => 0, 'sin_datos' => 0];
        $pronosticador = null;
        $dia = null;

        foreach (self::pendientes() as $partido) {
            // Corte al inicio del día del partido (UTC): nunca entra nada del mismo día ni del futuro
            $corte = intdiv($partido->kickoff_at->getTimestamp(), self::SEGUNDOS_POR_DIA) * self::SEGUNDOS_POR_DIA;

            // Uno nuevo por día: reutiliza los ajustes del día sin juntar en memoria los de todos los días
            if ($corte !== $dia) {
                $pronosticador = app()->make(Pronosticador::class);
                $dia = $corte;
            }

            try {
                $totales = self::totales($pronosticador->pronosticar($partido, $corte)->detalles['conteos'] ?? []);
            } catch (Throwable) {
                $totales = null;
            }

            // Sin datos (por ejemplo, el modelo aún no tenía córners al inicio de la temporada) también se guarda,
            // vacío: con los mismos datos de antes daría lo mismo, así que no se repite cada día
            $cuenta[$totales === null ? 'sin_datos' : 'calculados']++;
            EsperadoPasado::updateOrCreate(['fixture_id' => $partido->id, 'model_version' => config('modelo.version')],
                [...($totales ?? array_fill_keys(self::DATOS, null)), 'datos_hasta' => Carbon::createFromTimestamp($corte, 'UTC'), 'calculado_en' => now()]);

            if ($avance) {
                $avance($partido);
            }
        }

        return $cuenta;
    }
}
