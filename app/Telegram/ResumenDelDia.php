<?php

namespace App\Telegram;

use App\Futbol\Confianza\Nivel;
use App\Models\Fixture;
use App\Models\PredictionMarket;
use App\Services\Historial\PronosticoVigente;
use App\Services\Presentacion\DiasDeLaLista;
use App\Services\Presentacion\MejoresOpciones;
use App\Services\Presentacion\NombreDeOpcion;
use Illuminate\Support\Carbon;

// Resumen del día para Telegram: los partidos del día con opciones Alta y Media-alta, del pronóstico que elige
// PronosticoVigente. De cada partido, las 2 mejores opciones de Bet365, como en la tarjeta de la lista (sin casi
// seguras ni remates). Agrupado por liga. Solo lee lo guardado: no calcula nada.
final class ResumenDelDia
{
    public const SIN_PICKS = 'Hoy no hay picks Alta ni Media-alta.';

    // $fecha: 'AAAA-MM-DD' en hora de El Salvador
    public static function texto(string $fecha): string
    {
        $titulo = '<b>Resumen del día · '.e(DiasDeLaLista::nombreDelDia($fecha)).'</b>';
        $ligas = self::picks($fecha);

        if ($ligas === []) {
            return $titulo."\n\n".self::SIN_PICKS;
        }

        $renglones = [$titulo];

        foreach ($ligas as $liga => $picks) {
            $renglones[] = '';
            $renglones[] = '<b>'.e($liga).'</b>';

            foreach ($picks as $p) {
                $renglones[] = e("{$p['hora']} · {$p['partido']} · {$p['mercado']}: {$p['linea']} · {$p['nivel']}");
            }
        }

        $renglones[] = '';
        $renglones[] = '<i>Las 2 mejores opciones de Bet365 de cada partido, como en la lista. Horas de El Salvador.</i>';

        return implode("\n", $renglones);
    }

    // [liga => [['hora', 'partido', 'mercado', 'linea', 'nivel'], ...]], ligas en el orden de la lista y por hora
    public static function picks(string $fecha): array
    {
        $desde = Carbon::parse($fecha, config('app.display_timezone'))->startOfDay()->utc();
        $partidos = Fixture::with(['homeTeam', 'awayTeam', 'season.competition', 'predictions.markets'])
            ->deCompeticionesSeguidas()
            ->where('kickoff_at', '>=', $desde)->where('kickoff_at', '<', $desde->copy()->addDay())
            ->whereNotIn('status', ['PST', 'CANC'])
            ->get();
        $fuera = config('presentacion.fuera_de_la_tarjeta');
        $ocultos = array_flip(config('presentacion.ocultos_por_defecto'));
        $ligas = [];

        foreach (DiasDeLaLista::ordenar($partidos) as $f) {
            $p = PronosticoVigente::de($f);

            if (! $p) {
                continue;
            }

            $opciones = array_values(array_diff_key(MejoresOpciones::de($p, Nivel::MediaAlta, null, true, true, $fuera), $ocultos));
            usort($opciones, fn ($a, $b) => MejoresOpciones::puntaje($b) <=> MejoresOpciones::puntaje($a));

            foreach (array_slice($opciones, 0, 2) as $m) {
                $ligas[$f->season->competition->name][] = self::pick($f, $m);
            }
        }

        uksort($ligas, fn ($a, $b) => DiasDeLaLista::ordenDeLiga($a) <=> DiasDeLaLista::ordenDeLiga($b));

        return $ligas;
    }

    private static function pick(Fixture $f, PredictionMarket $m): array
    {
        $nombre = NombreDeOpcion::partes($m->market, $m->selection, $f->homeTeam->name, $f->awayTeam->name);

        return [
            'hora' => $f->kickoff_at->local()->format('H:i'),
            'partido' => "{$f->homeTeam->name} – {$f->awayTeam->name}",
            // "Goles: Más de 1.5" se lee mejor que "Goles · Más/Menos de: Más de 1.5"
            'mercado' => str_replace(' · Más/Menos de', '', $nombre['mercado']),
            'linea' => $nombre['opcion'],
            'nivel' => Nivel::from($m->confidence)->nombre(),
        ];
    }
}
