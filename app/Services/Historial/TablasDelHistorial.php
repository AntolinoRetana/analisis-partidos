<?php

namespace App\Services\Historial;

use App\Futbol\Calibracion\MedidasDeConfianza;
use App\Futbol\Confianza\Nivel;
use App\Services\Presentacion\TiposDeMercado;

// Cuentas del historial con las opciones ya corregidas. No lee la base ni las cuotas.
// Cada fila: ['partido' => , 'version' => , 'liga' => , 'mercado' => , 'p' => , 'paso' => 0|1, 'usual' => ?float,
// 'nivel' => ?string]. Las opciones de un mismo partido van juntas al medir el margen de error.
final class TablasDelHistorial
{
    // $bandas: cortes de "sobre lo normal"; $pocos: partidos mínimos para no avisar
    public function __construct(private array $bandas, private int $pocos) {}

    public static function desdeConfig(): self
    {
        return new self(config('historial.bandas_sobre'), config('historial.pocos_partidos'));
    }

    // "Dijo contra pasó" de un grupo de opciones:
    // ['opciones', 'partidos', 'dijo', 'paso', 'diferencia' (pasó − dijo), 'margen' (2 errores), 'pocos'] o null
    public function grupo(array $filas): ?array
    {
        $r = MedidasDeConfianza::resumen($filas);

        if ($r === null) {
            return null;
        }

        [$media, $error] = MedidasDeConfianza::mediaPorPartido($filas, fn ($f) => $f['paso'] - $f['p']);
        $partidos = count(array_unique(array_column($filas, 'partido')));

        return ['opciones' => $r['n'], 'partidos' => $partidos, 'dijo' => $r['dijo'], 'paso' => $r['paso'],
            'diferencia' => $media, 'margen' => 2 * $error, 'pocos' => $partidos < $this->pocos];
    }

    // [nivel => grupo], de Alta a Baja
    public function porNivel(array $filas): array
    {
        $salida = [];

        foreach (array_reverse(Nivel::cases()) as $nivel) {
            if ($g = $this->grupo(array_filter($filas, fn ($f) => $f['nivel'] === $nivel->value))) {
                $salida[$nivel->value] = $g;
            }
        }

        return $salida;
    }

    // [nombre => grupo] con las opciones con nivel Media o más, por tipo de mercado, liga o versión
    public function por(array $filas, string $campo): array
    {
        $grupos = [];

        foreach (self::conNivel($filas) as $f) {
            $clave = $campo === 'tipo' ? TiposDeMercado::de($f['mercado']) : $f[$campo];
            $grupos[$clave][] = $f;
        }

        if ($campo === 'tipo') {
            $grupos = array_filter(array_replace(array_fill_keys(array_keys(TiposDeMercado::TIPOS), null), $grupos));
            $grupos = array_combine(array_map(fn ($t) => TiposDeMercado::TIPOS[$t] ?? $t, array_keys($grupos)), $grupos);
        } else {
            ksort($grupos);
        }

        return array_map(fn (array $g) => $this->grupo($g), $grupos);
    }

    // Opciones con nivel Media o más, por bandas de "sobre lo normal" (probabilidad − lo normal)
    public function sobreLoNormal(array $filas): array
    {
        $nombres = $this->nombresDeBanda();
        $grupos = array_fill_keys($nombres, []);

        foreach (self::conNivel($filas) as $f) {
            if ($f['usual'] !== null) {
                $sobre = $f['p'] - $f['usual'];
                $grupos[$nombres[count(array_filter($this->bandas, fn ($corte) => $sobre >= $corte - 1e-9))]][] = $f;
            }
        }

        return array_map(fn (array $g) => $this->grupo($g), $grupos);
    }

    // Brier del modelo contra el de decir siempre "lo normal" de la liga, con todas las opciones que tienen lo
    // normal (con nivel o sin él). Por tipo de mercado y en total:
    // [nombre => ['opciones', 'partidos', 'modelo', 'normal', 'diferencia', 'margen', 'veredicto', 'pocos']]
    // veredicto: 'gana' (mejor fuera del margen), 'no_se_sabe' (mejor dentro del margen) o 'no_gana' (igual o peor)
    public function brierContraLoNormal(array $filas): array
    {
        $con = array_values(array_filter($filas, fn ($f) => $f['usual'] !== null));
        $grupos = [];

        foreach ($con as $f) {
            $grupos[TiposDeMercado::TIPOS[TiposDeMercado::de($f['mercado'])] ?? $f['mercado']][] = $f;
        }

        $orden = array_values(TiposDeMercado::TIPOS);
        uksort($grupos, fn ($a, $b) => array_search($a, $orden, true) <=> array_search($b, $orden, true));
        $salida = array_map(fn (array $g) => $this->brier($g, 'usual'), $grupos);

        if ($con !== []) {
            $salida['Total'] = $this->brier($con, 'usual');
        }

        return $salida;
    }

    // Ajuste por bajas: Brier con el ajuste contra sin él, en las opciones que el ajuste toca (partidos con baja
    // marcada). Mismo formato que brierContraLoNormal (en 'normal', el Brier sin ajuste); null sin datos.
    public function ajustePorBajas(array $filas): ?array
    {
        $con = array_values(array_filter($filas, fn ($f) => ($f['sin_bajas'] ?? null) !== null));

        return $con === [] ? null : $this->brier($con, 'sin_bajas');
    }

    // Opciones con nivel Media o más según la revisión de bajas del partido
    public function porRevision(array $filas): array
    {
        $grupos = array_fill_keys(['sin_revisar', 'revisadas', 'con_bajas'], []);

        foreach (self::conNivel($filas) as $f) {
            $grupos[$f['bajas'] ?? 'sin_revisar'][] = $f;
        }

        return array_map(fn (array $g) => $this->grupo($g), $grupos);
    }

    // Brier del modelo contra el de otra probabilidad de la fila ($referencia: 'usual' o 'sin_bajas')
    private function brier(array $filas, string $referencia): array
    {
        $modelo = $normal = 0.0;

        foreach ($filas as $f) {
            $modelo += ($f['p'] - $f['paso']) ** 2;
            $normal += ($f[$referencia] - $f['paso']) ** 2;
        }

        $n = count($filas);
        [$media, $error] = MedidasDeConfianza::mediaPorPartido($filas, fn ($f) => ($f['p'] - $f['paso']) ** 2 - ($f[$referencia] - $f['paso']) ** 2);
        $partidos = count(array_unique(array_column($filas, 'partido')));

        return ['opciones' => $n, 'partidos' => $partidos, 'modelo' => $modelo / $n, 'normal' => $normal / $n,
            'diferencia' => $media, 'margen' => 2 * $error, 'pocos' => $partidos < $this->pocos,
            'veredicto' => match (true) {
                $media >= 0 => 'no_gana',
                $media + 2 * $error < 0 => 'gana',
                default => 'no_se_sabe',
            }];
    }

    // 'Menos de 0', '+0 a +10', '+10 a +20', '+20 o más'
    private function nombresDeBanda(): array
    {
        $puntos = array_map(fn ($c) => (int) round($c * 100), $this->bandas);
        $nombres = ["Menos de {$puntos[0]}"];

        foreach ($puntos as $i => $desde) {
            $nombres[] = isset($puntos[$i + 1]) ? "+{$desde} a +{$puntos[$i + 1]}" : "+{$desde} o más";
        }

        return $nombres;
    }

    private static function conNivel(array $filas): array
    {
        return array_filter($filas, fn ($f) => $f['nivel'] !== null && Nivel::from($f['nivel'])->orden() >= Nivel::Media->orden());
    }
}
