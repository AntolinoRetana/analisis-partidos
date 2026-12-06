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
// seguras ni remates). Agrupado por liga; los partidos que ya empezaron van al final, plegados.
// Solo lee lo guardado: no calcula nada.
final class ResumenDelDia
{
    public const SIN_PICKS = 'Hoy no hay picks Alta ni Media-alta. 😴';

    public const TODOS_EMPEZARON = 'Todos los partidos de hoy ya empezaron';

    private const COLOR = ['alta' => '🟢', 'media_alta' => '🟡'];

    // $fecha: 'AAAA-MM-DD' en hora de El Salvador; $ahora decide qué partidos ya empezaron
    public static function texto(string $fecha, ?Carbon $ahora = null): string
    {
        $ahora ??= now();
        $titulo = '☀️ <b>Resumen · '.e(DiasDeLaLista::nombreDelDia($fecha)).'</b>';
        $partidos = self::partidos($fecha);

        if ($partidos === []) {
            return $titulo."\n\n".self::SIN_PICKS;
        }

        $faltan = array_values(array_filter($partidos, fn ($p) => $p['inicio']->gt($ahora)));
        $empezados = array_values(array_filter($partidos, fn ($p) => ! $p['inicio']->gt($ahora)));
        $renglones = [$titulo, self::conteo($partidos)];

        if ($faltan === []) {
            array_push($renglones, '', self::TODOS_EMPEZARON);
        } else {
            array_push($renglones, ...self::porLiga($faltan));
        }

        // Los que ya empezaron, plegados al final (Telegram los muestra al tocar)
        if ($empezados !== []) {
            $bloque = ['<blockquote expandable>⏱ Ya empezaron ('.count($empezados).')', ...self::porLiga($empezados)];
            $bloque[count($bloque) - 1] .= '</blockquote>';
            array_push($renglones, '', ...$bloque);
        }

        array_push($renglones, '', '<i>🟢 Alta · 🟡 Media-alta · Horas de El Salvador</i>');

        return implode("\n", $renglones);
    }

    // Partidos con picks, por liga (orden de la lista) y por hora:
    // [['liga', 'inicio', 'hora', 'partido', 'picks' => [['nivel', 'mercado', 'linea'], ...]], ...]
    public static function partidos(string $fecha): array
    {
        $desde = Carbon::parse($fecha, config('app.display_timezone'))->startOfDay()->utc();
        $fixtures = Fixture::with(['homeTeam', 'awayTeam', 'season.competition', 'predictions.markets'])
            ->deCompeticionesSeguidas()
            ->where('kickoff_at', '>=', $desde)->where('kickoff_at', '<', $desde->copy()->addDay())
            ->whereNotIn('status', ['PST', 'CANC'])
            ->get();
        $fuera = config('presentacion.fuera_de_la_tarjeta');
        $ocultos = array_flip(config('presentacion.ocultos_por_defecto'));
        $partidos = [];

        foreach (DiasDeLaLista::ordenar($fixtures) as $f) {
            $p = PronosticoVigente::de($f);

            if (! $p) {
                continue;
            }

            $opciones = array_values(array_diff_key(MejoresOpciones::de($p, Nivel::MediaAlta, null, true, true, $fuera), $ocultos));
            usort($opciones, fn ($a, $b) => MejoresOpciones::puntaje($b) <=> MejoresOpciones::puntaje($a));

            if ($opciones === []) {
                continue;
            }

            $partidos[] = [
                'liga' => $f->season->competition->name,
                'inicio' => $f->kickoff_at,
                'hora' => $f->kickoff_at->local()->format('H:i'),
                'partido' => "{$f->homeTeam->name} – {$f->awayTeam->name}",
                'picks' => array_map(fn ($m) => self::pick($f, $m), array_slice($opciones, 0, 2)),
            ];
        }

        // Por liga, sin perder el orden por hora dentro de cada una (usort es estable)
        usort($partidos, fn ($a, $b) => DiasDeLaLista::ordenDeLiga($a['liga']) <=> DiasDeLaLista::ordenDeLiga($b['liga']));

        return $partidos;
    }

    // "3 partidos · 6 picks (5 🟢 · 1 🟡)"
    private static function conteo(array $partidos): string
    {
        $niveles = array_count_values(array_merge(...array_map(fn ($p) => array_column($p['picks'], 'nivel'), $partidos)));
        $colores = [];

        foreach (self::COLOR as $nivel => $color) {
            if (isset($niveles[$nivel])) {
                $colores[] = "{$niveles[$nivel]} {$color}";
            }
        }

        $total = array_sum($niveles);

        return count($partidos).(count($partidos) === 1 ? ' partido' : ' partidos')
            ." · {$total}".($total === 1 ? ' pick' : ' picks').' ('.implode(' · ', $colores).')';
    }

    // Encabezado de cada liga (con su bandera) y sus partidos, cada uno una vez con sus picks debajo
    private static function porLiga(array $partidos): array
    {
        $renglones = [];
        $liga = null;

        foreach ($partidos as $p) {
            if ($p['liga'] !== $liga) {
                $liga = $p['liga'];
                array_push($renglones, '', self::bandera($liga).' <b>'.e($liga).'</b>');
            }

            $renglones[] = '<code>'.e($p['hora']).'</code> · <b>'.e($p['partido']).'</b>';

            foreach ($p['picks'] as $pick) {
                $renglones[] = '   '.self::COLOR[$pick['nivel']].' '.e("{$pick['mercado']}: {$pick['linea']}");
            }
        }

        return $renglones;
    }

    private static function bandera(string $liga): string
    {
        return config('presentacion.banderas')[$liga] ?? '⚽';
    }

    private static function pick(Fixture $f, PredictionMarket $m): array
    {
        $nombre = NombreDeOpcion::partes($m->market, $m->selection, $f->homeTeam->name, $f->awayTeam->name);

        return [
            'nivel' => $m->confidence,
            // "Goles: Más de 1.5" se lee mejor que "Goles · Más/Menos de: Más de 1.5"
            'mercado' => str_replace(' · Más/Menos de', '', $nombre['mercado']),
            'linea' => $nombre['opcion'],
        ];
    }
}
