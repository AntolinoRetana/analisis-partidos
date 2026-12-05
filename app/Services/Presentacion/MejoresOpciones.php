<?php

namespace App\Services\Presentacion;

use App\Futbol\Confianza\Nivel;
use App\Models\Prediction;
use App\Models\PredictionMarket;

// Elige, por partido, la mejor opción de cada tipo de mercado: la de mayor nivel y, a igualdad, la que más pasa
// "sobre lo normal" en la liga. Así las opciones casi seguras (que pasan en casi todos los partidos) no tapan el resto.
class MejoresOpciones
{
    // $tipo: uno de TiposDeMercado o null para todos. $ocultarCasiSeguras: fuera las que en la liga pasan casi siempre.
    // $enBet365: true solo las que se apuestan tal cual en Bet365, false solo "Otros datos", null todas.
    // $sinMercados: códigos de mercado que no entran. Devuelve [tipo => PredictionMarket], en el orden de TiposDeMercado.
    public static function de(Prediction $p, Nivel $minimo, ?string $tipo = null, bool $ocultarCasiSeguras = true,
        ?bool $enBet365 = null, array $sinMercados = []): array
    {
        $mejores = [];

        foreach (self::visibles($p, $minimo, $tipo, $ocultarCasiSeguras, $enBet365, $sinMercados) as $m) {
            $t = TiposDeMercado::de($m->market);

            if (! isset($mejores[$t]) || self::puntaje($m) > self::puntaje($mejores[$t])) {
                $mejores[$t] = $m;
            }
        }

        return array_filter(array_merge(array_fill_keys(array_keys(TiposDeMercado::TIPOS), null), $mejores));
    }

    // Opciones con nivel que pasan los filtros
    public static function visibles(Prediction $p, Nivel $minimo, ?string $tipo = null, bool $ocultarCasiSeguras = true,
        ?bool $enBet365 = null, array $sinMercados = []): array
    {
        return $p->markets->filter(function (PredictionMarket $m) use ($minimo, $tipo, $ocultarCasiSeguras, $enBet365, $sinMercados) {
            $t = TiposDeMercado::de($m->market);

            return $t !== null && $m->confidence !== null
                && ($tipo === null || $t === $tipo)
                && ($enBet365 === null || TiposDeMercado::enBet365($m->market) === $enBet365)
                && ! in_array($m->market, $sinMercados, true)
                && Nivel::from($m->confidence)->orden() >= $minimo->orden()
                && ! ($ocultarCasiSeguras && self::casiSegura($m));
        })->values()->all();
    }

    // Puntos sobre lo normal en la liga, o null si no se sabe
    public static function sobreLoNormal(PredictionMarket $m): ?float
    {
        return $m->usual === null ? null : $m->probability - $m->usual;
    }

    public static function casiSegura(PredictionMarket $m): bool
    {
        return $m->usual !== null && $m->usual >= config('presentacion.casi_segura') - 1e-9;
    }

    // Para ordenar: nivel, después sobre lo normal (sin dato, al final) y después probabilidad
    public static function puntaje(PredictionMarket $m): array
    {
        return [Nivel::from($m->confidence)->orden(), self::sobreLoNormal($m) ?? -INF, $m->probability];
    }
}
