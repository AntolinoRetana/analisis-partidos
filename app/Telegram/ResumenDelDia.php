<?php

namespace App\Telegram;

use App\Futbol\Confianza\Nivel;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Services\Historial\PronosticoVigente;
use App\Services\Presentacion\CabeceraDelPartido;
use App\Services\Presentacion\DiasDeLaLista;
use App\Services\Presentacion\LoDestacado;
use App\Services\Presentacion\MejoresOpciones;
use App\Services\Presentacion\NombreDeOpcion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

// Resumen del día para Telegram: los partidos del día con opciones Alta y Media-alta, del pronóstico que elige
// PronosticoVigente (sin casi seguras). De cada partido: lo que se espera, la mejor opción de cada tipo de mercado
// (hasta 4) y la primera frase de "Lo destacado". Agrupado por liga; los que ya empezaron van al final, plegados.
// Las copas (máximo Media) se cuentan en una línea aparte. Solo lee lo guardado: no calcula nada del modelo.
final class ResumenDelDia
{
    public const SIN_PICKS = 'Hoy no hay picks Alta ni Media-alta. 😴';

    public const TODOS_EMPEZARON = 'Todos los partidos de hoy ya empezaron';

    public const SOLO_INFORMACION = 'Solo información del modelo, no es consejo de apuesta.';

    private const COLOR = ['alta' => '🟢', 'media_alta' => '🟡'];

    // Lo que se espera, con su ícono (los goles siempre están; lo demás, si está guardado)
    private const ESPERADOS = ['corners' => '🚩', 'tarjetas' => '🟨', 'remates' => '👟', 'remates_a_puerta' => '🎯'];

    // $fecha: 'AAAA-MM-DD' en hora de El Salvador; $ahora decide qué partidos ya empezaron
    public static function texto(string $fecha, ?Carbon $ahora = null): string
    {
        $ahora ??= now();
        $titulo = '☀️ <b>Resumen · '.e(DiasDeLaLista::nombreDelDia($fecha)).'</b>';
        $partidos = self::partidos($fecha);
        $copas = self::copas($fecha);
        $alFinal = $copas === [] ? [] : ['', ...$copas];

        if ($partidos === []) {
            return implode("\n", [$titulo, '', self::SIN_PICKS, ...$alFinal]);
        }

        $faltan = array_values(array_filter($partidos, fn ($p) => $p['inicio']->gt($ahora)));
        $empezados = array_values(array_filter($partidos, fn ($p) => ! $p['inicio']->gt($ahora)));
        $plegar = count($partidos) >= config('presentacion.telegram.ligas_plegadas_desde');
        $renglones = [$titulo, self::conteo($partidos)];

        if ($faltan === []) {
            array_push($renglones, '', self::TODOS_EMPEZARON);
        } else {
            array_push($renglones, ...self::porLiga($faltan, $plegar));
        }

        // Los que ya empezaron, plegados al final (Telegram no deja un bloque dentro de otro: aquí las ligas van sueltas)
        if ($empezados !== []) {
            $bloque = ['<blockquote expandable>⏱ Ya empezaron ('.count($empezados).')', ...self::porLiga($empezados, false)];
            $bloque[count($bloque) - 1] .= '</blockquote>';
            array_push($renglones, '', ...$bloque);
        }

        array_push($renglones, ...[...$alFinal, '',
            '<i>⚽ goles · 🚩 córners · 🟨 tarjetas · 👟 remates · 🎯 al arco</i>',
            '<i>🟢 Alta · 🟡 Media-alta · Horas de El Salvador</i>']);

        return implode("\n", $renglones);
    }

    // El mismo texto para el canal de solo lectura, con el aviso al final
    public static function paraCanal(string $texto): string
    {
        return $texto."\n\n<i>".self::SOLO_INFORMACION.'</i>';
    }

    // Partidos con picks, por liga (orden de la lista) y por hora:
    // [['liga', 'inicio', 'hora', 'partido', 'esperados', 'destacado', 'picks' => [['nivel', 'mercado', 'linea'], ...]], ...]
    public static function partidos(string $fecha): array
    {
        $partidos = [];

        foreach (DiasDeLaLista::ordenar(self::delDia($fecha)) as $f) {
            $p = PronosticoVigente::de($f);

            if (! $p) {
                continue;
            }

            $opciones = self::opciones($p);

            if ($opciones === []) {
                continue;
            }

            $partidos[] = [
                'liga' => $f->season->competition->name,
                'inicio' => $f->kickoff_at,
                'hora' => $f->kickoff_at->local()->format('H:i'),
                'partido' => "{$f->homeTeam->name} – {$f->awayTeam->name}",
                'esperados' => self::esperados($p),
                'destacado' => LoDestacado::de($f)[0]['texto'] ?? null,
                'picks' => array_map(fn ($m) => self::pick($f, $m), array_slice($opciones, 0, config('presentacion.telegram.maximo_picks'))),
            ];
        }

        // Por liga, sin perder el orden por hora dentro de cada una (usort es estable)
        usort($partidos, fn ($a, $b) => DiasDeLaLista::ordenDeLiga($a['liga']) <=> DiasDeLaLista::ordenDeLiga($b['liga']));

        return $partidos;
    }

    // La mejor de cada tipo de mercado (Bet365, sin casi seguras), Alta o Media-alta, de mayor a menor puntaje
    private static function opciones(Prediction $p): array
    {
        $opciones = array_values(MejoresOpciones::de($p, Nivel::MediaAlta, null, true, true, config('presentacion.telegram.sin_mercados')));
        usort($opciones, fn ($a, $b) => MejoresOpciones::puntaje($b) <=> MejoresOpciones::puntaje($a));

        return $opciones;
    }

    // Copas de ese día y del siguiente: su tope es Media, así que no traen picks. Se cuentan los partidos con opciones
    // Media (los que sí traen picks ya salen arriba).
    // "⭐ Champions (martes): 7 partidos con opciones Media → ver en la página"
    public static function copas(string $fecha): array
    {
        $renglones = [];

        foreach ([$fecha, Carbon::parse($fecha)->addDay()->toDateString()] as $dia) {
            $conMedia = self::delDia($dia, soloCopas: true)
                ->filter(fn (Fixture $f) => ($p = PronosticoVigente::de($f)) && MejoresOpciones::visibles($p, Nivel::Media) !== []
                    && self::opciones($p) === [])
                ->countBy(fn (Fixture $f) => $f->season->competition->name)
                ->sortKeysUsing(fn ($a, $b) => DiasDeLaLista::ordenDeLiga($a) <=> DiasDeLaLista::ordenDeLiga($b));
            $diaDeLaSemana = explode(' ', DiasDeLaLista::nombreDelDia($dia))[0];

            foreach ($conMedia as $copa => $n) {
                $renglones[] = self::bandera($copa).' '.e(self::nombre($copa))." ({$diaDeLaSemana}): {$n}"
                    .($n === 1 ? ' partido' : ' partidos').' con opciones Media → ver en la página';
            }
        }

        return $renglones;
    }

    private static function delDia(string $fecha, bool $soloCopas = false): Collection
    {
        $desde = Carbon::parse($fecha, config('app.display_timezone'))->startOfDay()->utc();

        return Fixture::with(['homeTeam', 'awayTeam', 'season.competition', 'predictions.markets'])
            ->deCompeticionesSeguidas()
            ->when($soloCopas, fn ($q) => $q->whereHas('season.competition', fn ($c) => $c->where('type', 'copa')))
            ->where('kickoff_at', '>=', $desde)->where('kickoff_at', '<', $desde->copy()->addDay())
            ->whereNotIn('status', ['PST', 'CANC'])
            ->get();
    }

    // "3 partidos · 9 picks (8 🟢 · 1 🟡)"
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

    // Cada liga con su bandera y sus partidos (cada uno una vez, con lo de debajo con sangría). Con $plegar, cada liga
    // va en un bloque que se despliega al tocarlo.
    private static function porLiga(array $partidos, bool $plegar): array
    {
        $renglones = [];

        foreach (collect($partidos)->groupBy('liga') as $liga => $deLaLiga) {
            $bloque = [self::bandera($liga).' <b>'.e(self::nombre($liga)).'</b>'];

            foreach ($deLaLiga as $p) {
                $bloque[] = '<code>'.e($p['hora']).'</code> · <b>'.e($p['partido']).'</b>';
                $bloque[] = '   '.e($p['esperados']);

                foreach ($p['picks'] as $pick) {
                    $bloque[] = '   '.self::COLOR[$pick['nivel']].' '.e("{$pick['mercado']}: {$pick['linea']}");
                }

                if ($p['destacado']) {
                    $bloque[] = '   💡 <i>'.e($p['destacado']).'</i>';
                }
            }

            if ($plegar) {
                $bloque[0] = '<blockquote expandable>'.$bloque[0];
                $bloque[count($bloque) - 1] .= '</blockquote>';
            }

            array_push($renglones, '', ...$bloque);
        }

        return $renglones;
    }

    // "⚽ 2.5 · 🚩 9.3 · 🟨 3.5 · 👟 24.1 · 🎯 8.2" (lo que no está guardado no sale; en copas, solo goles)
    private static function esperados(Prediction $p): string
    {
        $partes = ['⚽ '.number_format((float) $p->expected_home + (float) $p->expected_away, 1)];

        foreach (self::ESPERADOS as $dato => $icono) {
            if ($e = CabeceraDelPartido::esperados($p, $dato)) {
                $partes[] = $icono.' '.number_format($e['total'], 1);
            }
        }

        return implode(' · ', $partes);
    }

    private static function bandera(string $liga): string
    {
        return config('presentacion.banderas')[$liga] ?? '⚽';
    }

    // "Champions" en vez de "UEFA Champions League"
    private static function nombre(string $liga): string
    {
        return config('presentacion.calendario.nombres_cortos')[$liga] ?? $liga;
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
