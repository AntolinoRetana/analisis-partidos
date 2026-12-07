<?php

namespace App\Apuestas;

use App\Futbol\Confianza\Nivel;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Services\Historial\PronosticoVigente;
use App\Services\Presentacion\NombreDeOpcion;
use App\Services\Presentacion\TiposDeMercado;

// Lo que se puede anotar de un partido: su pronóstico de la versión vigente (el que muestra el reporte), solo antes del
// inicio, y sus opciones con nivel agrupadas por tipo de mercado
final class OpcionesParaAnotar
{
    public static function porJugar(Fixture $partido): bool
    {
        return $partido->status === 'NS' && $partido->kickoff_at->isFuture();
    }

    public static function pronostico(Fixture $partido): ?Prediction
    {
        if (! self::porJugar($partido)) {
            return null;
        }

        // El que muestra el reporte: solo el de la versión vigente del modelo
        return PronosticoVigente::de($partido, $partido->predictions()->get());
    }

    // Una opción del pronóstico ('mercado|opción'), o null si ya no está
    public static function mercado(Prediction $p, string $valor): ?PredictionMarket
    {
        [$mercado, $opcion] = self::separar($valor);

        return $p->markets()->where('market', $mercado)->where('selection', $opcion)->first();
    }

    // 'mercado|opción' => [mercado, opción]
    public static function separar(string $valor): array
    {
        return array_pad(explode('|', $valor, 2), 2, '');
    }

    public static function texto(Fixture $partido, string $mercado, string $opcion): string
    {
        return NombreDeOpcion::texto($mercado, $opcion, $partido->homeTeam->name, $partido->awayTeam->name);
    }

    // Una condición lista para mostrar (Mi fold, Crear apuesta): ['texto' => , 'nivel' => ?Nivel, 'p' => ?float,
    // 'libre' => bool, 'esperado' => ?float]. Una línea .5 que el modelo guarda lleva su nivel; las demás, sin nivel.
    public static function condicion(Fixture $partido, ?Prediction $p, array $c): array
    {
        if (isset($c['opcion'])) {
            [$mercado, $opcion] = self::separar($c['opcion']);
            $m = $p ? self::mercado($p, $c['opcion']) : null;

            return ['texto' => self::texto($partido, $mercado, $opcion), 'nivel' => $m?->confidence ? Nivel::from($m->confidence) : null,
                'p' => $m?->probability, 'libre' => false, 'esperado' => null];
        }

        $linea = (float) $c['linea'];
        $calculo = $p ? LineaLibre::calcular($p, $c['dato'], $c['lado'], $linea) : null;
        $m = $p ? $p->markets()->where('market', LineaLibre::mercado($c['dato']))
            ->where('selection', LineaLibre::opcion($c['lado'], $linea))->whereNotNull('confidence')->first() : null;

        return [
            'texto' => LineaLibre::texto($c['dato'], $c['lado'], $linea),
            'nivel' => $m ? Nivel::from($m->confidence) : null,
            'p' => $m?->probability ?? $calculo['p'] ?? null,
            'libre' => $m === null,
            'esperado' => $calculo['esperado'] ?? null,
        ];
    }

    // [tipo => ['nombre' => , 'opciones' => [['valor' => 'mercado|opción', 'texto' => , 'p' => , 'nivel' => Nivel]]]]
    public static function de(Fixture $partido, Prediction $p): array
    {
        $grupos = [];

        foreach ($p->markets()->whereNotNull('confidence')->orderByDesc('probability')->get() as $m) {
            $tipo = TiposDeMercado::de($m->market);

            if ($tipo !== null) {
                $grupos[$tipo][] = [
                    'valor' => "{$m->market}|{$m->selection}",
                    'texto' => self::texto($partido, $m->market, $m->selection),
                    'p' => $m->probability,
                    'nivel' => Nivel::from($m->confidence),
                ];
            }
        }

        return collect(TiposDeMercado::TIPOS)->filter(fn ($n, $tipo) => isset($grupos[$tipo]))
            ->map(fn ($nombre, $tipo) => ['nombre' => $nombre, 'opciones' => $grupos[$tipo]])->all();
    }
}
