<?php

namespace App\Apuestas;

use App\Console\Commands\ExamenGanancia;
use App\Evaluacion\ResumenDePracticaAutomatica;
use App\Futbol\Confianza\Nivel;
use App\Futbol\Examen\MedidasDelExamen;
use App\Models\Bet;
use App\Models\BetSelection;
use App\Models\User;
use App\Services\Presentacion\TiposDeMercado;
use Illuminate\Support\Collection;

// Fase 5, paso 7: estadísticas de las apuestas liquidadas de un usuario. Sencilla = 1 pata de 1 condición; fold =
// varias patas; Crear apuesta (alguna pata con varias condiciones) y líneas libres van en su propio grupo. Solo lee. La cuota anotada solo mide la
// ganancia: aquí no se lee la cuota, solo la ganancia ya liquidada. Margen = 2 errores estándar agrupando por
// apuesta (un fold es una sola apuesta).
final class EstadisticasDeApuestas
{
    public function __construct(private ResumenDePracticaAutomatica $fantasma, private AjustesDeApuestas $ajustes) {}

    // Práctica, en unidades: total, sencillas y folds, folds por tamaño, sencillas por tipo de mercado y por nivel, y
    // tus elecciones contra el fantasma en las mismas semanas
    public function practica(User $usuario): array
    {
        $apuestas = $this->liquidadas($usuario, Bet::PRACTICA);
        $sencillas = $apuestas->filter(fn (Bet $b) => self::normal($b) && $b->esSencilla());
        $porTipo = $sencillas->groupBy(fn (Bet $b) => TiposDeMercado::de($b->selections->first()->market ?? '') ?? 'otro');
        $porNivel = $sencillas->groupBy(fn (Bet $b) => $b->selections->first()->confidence);

        // Banca en unidades para la caída en %: 100 / porcentaje por apuesta (con 1 %, 100 unidades)
        $ajustes = $this->ajustes->vigentes($usuario);
        $banca = 100 / ($ajustes->stake_percent ?? 1);

        return $this->comunes($apuestas, false, $banca) + [
            'por_tipo' => collect(TiposDeMercado::TIPOS)->filter(fn ($n, $t) => $porTipo->has($t))
                ->mapWithKeys(fn ($nombre, $t) => [$nombre => $this->medir($porTipo[$t], false)])->all(),
            'por_nivel' => collect(array_reverse(Nivel::cases()))->filter(fn (Nivel $n) => $porNivel->has($n->value))
                ->mapWithKeys(fn (Nivel $n) => [$n->nombre() => $this->medir($porNivel[$n->value], false)])->all(),
            // Solo sencillas: los folds tienen mucha más varianza y van aparte
            'contra_fantasma' => $this->contraElFantasma($sencillas),
            'pendientes' => Bet::de($usuario)->where('mode', Bet::PRACTICA)->whereNull('settled_at')->count(),
        ] + $this->condiciones($usuario, Bet::PRACTICA);
    }

    // Registro real, en dinero: total, dentro y fuera del sistema, sencillas y folds, folds por tamaño
    public function real(User $usuario): array
    {
        $apuestas = $this->liquidadas($usuario, Bet::REAL);
        // Banca real en dinero para la caída en %; sin banca real, sin %
        $banca = $this->ajustes->vigentes($usuario)?->real_bankroll;

        return $this->comunes($apuestas, true, $banca === null ? null : (float) $banca) + [
            'dentro' => $this->medir($apuestas->filter(fn (Bet $b) => $b->dentroDelSistema()), true),
            'fuera' => $this->medir($apuestas->reject(fn (Bet $b) => $b->dentroDelSistema()), true),
            'pendientes' => Bet::de($usuario)->where('mode', Bet::REAL)->whereNull('settled_at')->count(),
        ] + $this->condiciones($usuario, Bet::REAL);
    }

    // Por condición (no por apuesta): cada condición ya decidida (ganada o perdida) de todas las apuestas del modo,
    // también de las pendientes. 'por_mercado' => [mercado => fila], 'por_margen' => [mercado => [tramo => fila]]
    // (solo las que tienen línea y esperado: Crear apuesta) y 'correcciones' => ['total' => , 'por_mercado' => [nombre => n]].
    // Fila: ['condiciones', 'acertadas', 'paso', 'dijo' (promedio de la probabilidad, si la tienen), 'sin_nivel', 'pocos'].
    public function condiciones(User $usuario, string $modo): array
    {
        $todas = BetSelection::whereHas('bet', fn ($q) => $q->where('user_id', $usuario->id)->where('mode', $modo))->get();
        $decididas = $todas->whereIn('outcome', ['ganada', 'perdida']);
        $porMercado = $decididas->groupBy(fn (BetSelection $s) => self::mercado($s));
        $orden = array_values(array_unique([...array_values(TiposDeMercado::TIPOS), 'Remates al arco', 'Otros']));
        $conMargen = $decididas->filter(fn (BetSelection $s) => $s->dato !== null && $s->line !== null && $s->expected !== null);
        $corregidas = $todas->where('corrected', true);

        return [
            'por_condicion' => collect($orden)->filter(fn ($n) => $porMercado->has($n))
                ->mapWithKeys(fn ($n) => [$n => self::filaDeCondiciones($porMercado[$n])])->all(),
            'por_margen' => $conMargen->groupBy(fn (BetSelection $s) => self::mercado($s))
                ->sortBy(fn ($g, $n) => array_search($n, $orden, true))
                ->map(fn (Collection $g) => collect(self::tramos())
                    ->map(fn ($tramo, $clave) => self::filaDeCondiciones($g->filter(fn (BetSelection $s) => self::tramo($s) === $clave)))
                    ->filter(fn ($f) => $f['condiciones'] > 0)->all())->all(),
            'correcciones' => [
                'total' => $corregidas->count(),
                'por_mercado' => $corregidas->groupBy(fn (BetSelection $s) => self::mercado($s))->map->count()->sortDesc()->all(),
            ],
        ];
    }

    // Tramos de margen: [clave => nombre]. A favor = esperado − línea en "Más de"; línea − esperado en "Menos de".
    public static function tramos(): array
    {
        [$alto, $medio, $bajo] = config('apuestas.margenes');
        $n = fn (float $x) => LineaLibre::linea($x);

        return [
            'alto' => "{$n($alto)} o más a favor",
            'medio' => "{$n($medio)} a {$n($alto)} a favor",
            'bajo' => "{$n($bajo)} a {$n($medio)} a favor",
            'contra' => 'En contra (la línea pasa lo esperado)',
        ];
    }

    private static function tramo(BetSelection $s): string
    {
        [$alto, $medio, $bajo] = config('apuestas.margenes');
        $aFavor = $s->side === 'mas' ? $s->expected - $s->line : $s->line - $s->expected;

        return match (true) {
            $aFavor >= $alto => 'alto',
            $aFavor >= $medio => 'medio',
            $aFavor >= $bajo => 'bajo',
            default => 'contra',
        };
    }

    private static function filaDeCondiciones(Collection $g): array
    {
        $conP = $g->whereNotNull('probability');
        $n = $g->count();

        return [
            'condiciones' => $n,
            'acertadas' => $g->where('outcome', 'ganada')->count(),
            'paso' => $n ? $g->where('outcome', 'ganada')->count() / $n : null,
            'dijo' => $conP->isEmpty() ? null : $conP->avg('probability'),
            'sin_nivel' => $g->whereNull('confidence')->count(),
            'pocos' => $n < (int) config('apuestas.condiciones_minimo'),
        ];
    }

    // Nombre del mercado de una condición, para agrupar
    private static function mercado(BetSelection $s): string
    {
        if ($s->dato === 'remates_a_puerta' || str_starts_with((string) $s->market, 'remates_a_puerta')) {
            return 'Remates al arco';
        }

        return TiposDeMercado::TIPOS[TiposDeMercado::de((string) $s->market)] ?? 'Otros';
    }

    // Sencillas y folds de opciones del sistema: sin Crear apuesta ni líneas libres, que van en su propio grupo
    private static function normal(Bet $b): bool
    {
        return ! $b->esCrearApuesta() && ! $b->conLineasLibres();
    }

    // Tus sencillas de práctica contra las apuestas del fantasma en los partidos de las mismas semanas (lunes a
    // domingo, por el partido de cada apuesta). ['tuyas', 'fantasma', 'semanas', 'diferencia' (ROI tuyo − ROI del fantasma),
    // 'margen', 'lectura']
    public function contraElFantasma(Collection $apuestas): array
    {
        $semanas = $apuestas->map(fn (Bet $b) => ResumenDePracticaAutomatica::semana(self::inicio($b)))->unique()->values()->all();
        $tuyas = $this->medir($apuestas, false);
        $fantasma = $this->fantasma->enSemanas($semanas);
        $hay = $tuyas['roi'] !== null && $fantasma['roi'] !== null;
        $diferencia = $hay ? $tuyas['roi'] - $fantasma['roi'] : null;
        $margen = $hay && $tuyas['margen'] !== null && $fantasma['margen'] !== null ? sqrt($tuyas['margen'] ** 2 + $fantasma['margen'] ** 2) : null;

        return [
            'tuyas' => $tuyas,
            'fantasma' => $fantasma,
            'semanas' => count($semanas),
            'diferencia' => $diferencia,
            'margen' => $margen,
            'lectura' => match (true) {
                ! $hay => 'Todavía no hay semanas para comparar',
                $tuyas['pocos'] || $fantasma['pocos'] || $margen === null => 'Todavía pocos datos para comparar',
                $diferencia - $margen > 0 => 'Elegir a mano suma, con margen',
                $diferencia + $margen < 0 => 'Elegir a mano resta, con margen',
                default => 'Por ahora no se distingue: elegir a mano ni suma ni resta',
            },
        ];
    }

    // apuestas, ganadas, dijo y paso (solo las que tienen probabilidad del sistema en todas sus selecciones; en un
    // fold, el producto), con_dijo, ganancia, apostado, roi, margen, pocos. Las anuladas no cuentan.
    // $dinero: en dinero (real) o en unidades (práctica).
    public function medir(Collection $apuestas, bool $dinero): array
    {
        $jugadas = $apuestas->where('status', '!=', 'anulada')->values();
        $n = $jugadas->count();
        $ganancia = fn (Bet $b) => $dinero ? $b->profit : $b->profit / $b->unit_value;
        $apostado = fn (Bet $b) => $dinero ? $b->stake : $b->units;
        [$roi, $error] = MedidasDelExamen::mediaAgrupada($jugadas->map(fn (Bet $b) => [$ganancia($b), $apostado($b)])->all());

        // Lo que decía el sistema: producto de las probabilidades de sus selecciones
        $conDijo = $jugadas->filter(fn (Bet $b) => $b->selections->every(fn (BetSelection $s) => $s->probability !== null));
        $dijo = $conDijo->map(fn (Bet $b) => $b->selections->reduce(fn ($p, BetSelection $s) => $p * $s->probability, 1.0));

        return [
            'apuestas' => $n,
            'ganadas' => $jugadas->where('status', 'ganada')->count(),
            'con_dijo' => $conDijo->count(),
            'dijo' => $conDijo->isEmpty() ? null : $dijo->avg(),
            'paso' => $conDijo->isEmpty() ? null : $conDijo->where('status', 'ganada')->count() / $conDijo->count(),
            'ganancia' => round($jugadas->sum($ganancia), 2),
            'apostado' => round($jugadas->sum($apostado), 2),
            'roi' => $n ? $roi : null,
            'margen' => $n && is_finite($error) ? config('examenes.errores_estandar') * $error : null,
            'pocos' => $n < (int) config('apuestas.practica_automatica.minimo'),
        ];
    }

    // Primer partido de la apuesta (sin partido, cuando se anotó)
    private static function inicio(Bet $b): mixed
    {
        return $b->selections->map(fn (BetSelection $s) => $s->fixture?->kickoff_at)->filter()->min() ?? $b->placed_at;
    }

    // En orden de su primer partido, para las rachas y los meses
    private function liquidadas(User $usuario, string $modo): Collection
    {
        return Bet::de($usuario)->where('mode', $modo)->whereNotNull('settled_at')->with('selections.fixture', 'legs.conditions')->get()
            ->sortBy(fn (Bet $b) => [self::inicio($b)->getTimestamp(), $b->id])->values();
    }

    // Total, sencillas contra folds, folds por tamaño (patas), Crear apuesta y con líneas libres (en su propio grupo),
    // por mes (del más nuevo al más viejo) y rachas con caída
    private function comunes(Collection $apuestas, bool $dinero, ?float $banca): array
    {
        $normales = $apuestas->filter(fn (Bet $b) => self::normal($b));
        $folds = $normales->filter(fn (Bet $b) => $b->legs->count() > 1);
        $jugadas = $apuestas->where('status', '!=', 'anulada');
        $rachas = ExamenGanancia::rachas($jugadas->map(fn (Bet $b) => $dinero ? $b->profit : $b->profit / $b->unit_value)->values()->all(), $banca ?? 100.0);

        return [
            'meses' => $apuestas->groupBy(fn (Bet $b) => ResumenDePracticaAutomatica::mes(self::inicio($b)))->sortKeysDesc()
                ->map(fn (Collection $g) => $this->medir($g, $dinero))->all(),
            // Sin banca (real sin banca real), la caída no se da en %
            'rachas' => $banca === null ? ['caida_pct' => null] + $rachas : $rachas,
            'total' => $this->medir($apuestas, $dinero),
            'sencillas' => $this->medir($normales->filter(fn (Bet $b) => $b->esSencilla()), $dinero),
            'folds' => $this->medir($folds, $dinero),
            'por_tamano' => $folds->groupBy(fn (Bet $b) => $b->legs->count())->sortKeys()
                ->map(fn (Collection $g) => $this->medir($g, $dinero))->all(),
            'crear_apuesta' => $this->medir($apuestas->filter(fn (Bet $b) => $b->esCrearApuesta()), $dinero),
            'lineas_libres' => $this->medir($apuestas->filter(fn (Bet $b) => $b->conLineasLibres()), $dinero),
        ];
    }
}
