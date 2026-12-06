<?php

namespace App\Services\Presentacion;

use App\Futbol\Confianza\Nivel;
use App\Models\Prediction;

// Lo de arriba de cada tarjeta de la lista y del reporte: quién es el favorito, la barra 1 / X / 2 y lo que se espera
// (goles, córners, tarjetas, remates y remates al arco).
// Solo lee el pronóstico guardado: no cambia ninguna probabilidad.
class CabeceraDelPartido
{
    // Ayuda del cuadro "Ambos marcan" (tarjeta y reporte)
    public const AYUDA_AMBOS = 'Dato del modelo, no recomendación. Llega como máximo a Media (precaución).';

    // ['favorito' => ['equipo' => nombre, 'probabilidad' => p] o null (partido parejo),
    //  'unox2' => ['local' => p, 'empate' => p, 'visita' => p] o null,
    //  'goles' => ['local' => λ, 'visita' => λ, 'total' => λ, 'frase' => texto],
    //  'corners', 'tarjetas', 'remates' y 'remates_a_puerta' => ['local' => , 'visita' => , 'total' => ] o null (sin
    //  datos, como en las copas),
    //  'ambos' => ['probabilidad' => p, 'nivel' => Nivel o null] o null (sin ese mercado)]
    public static function de(Prediction $p, string $local, string $visita): array
    {
        $unox2 = $p->markets->where('market', '1x2')->pluck('probability', 'selection')->map(fn ($x) => (float) $x)->all();
        $unox2 = isset($unox2['local'], $unox2['empate'], $unox2['visita'])
            ? ['local' => $unox2['local'], 'empate' => $unox2['empate'], 'visita' => $unox2['visita']]
            : null;

        return [
            'favorito' => $unox2 ? self::favorito($unox2, $local, $visita) : null,
            'unox2' => $unox2,
            'goles' => self::goles((float) $p->expected_home, (float) $p->expected_away),
            'corners' => self::esperados($p, 'corners'),
            'tarjetas' => self::esperados($p, 'tarjetas'),
            'remates' => self::esperados($p, 'remates'),
            'remates_a_puerta' => self::esperados($p, 'remates_a_puerta'),
            'ambos' => self::ambos($p),
        ];
    }

    // "Ambos marcan: Sí" tal como quedó guardado (probabilidad y nivel). Solo un dato para ver: no es un pick.
    public static function ambos(Prediction $p): ?array
    {
        $si = $p->markets->first(fn ($m) => $m->market === 'ambos_marcan' && $m->selection === 'si');

        return $si ? ['probabilidad' => (float) $si->probability, 'nivel' => Nivel::tryFrom((string) $si->confidence)] : null;
    }

    // Córners, tarjetas, remates o remates al arco esperados, tal como quedaron guardados en el pronóstico (details.conteos); null si no están
    public static function esperados(Prediction $p, string $dato): ?array
    {
        $c = $p->details['conteos'][$dato] ?? null;

        if (! is_array($c) || ! is_numeric($c['local'] ?? null) || ! is_numeric($c['visita'] ?? null)) {
            return null;
        }

        return ['local' => (float) $c['local'], 'visita' => (float) $c['visita'], 'total' => (float) $c['local'] + (float) $c['visita']];
    }

    // "Bayern 7.1 – Paderborn 3.2 (total 10.3)"
    public static function textoEsperados(array $e, string $local, string $visita): string
    {
        return sprintf('%s %.1f – %s %.1f (total %.1f)', $local, $e['local'], $visita, $e['visita'], $e['total']);
    }

    // El equipo más probable, si pasa del mínimo (el empate no cuenta como favorito)
    public static function favorito(array $unox2, string $local, string $visita): ?array
    {
        $lado = $unox2['local'] >= $unox2['visita'] ? 'local' : 'visita';

        return $unox2[$lado] > config('presentacion.favorito_minimo')
            ? ['equipo' => $lado === 'local' ? $local : $visita, 'probabilidad' => $unox2[$lado]]
            : null;
    }

    public static function goles(float $local, float $visita): array
    {
        $total = $local + $visita;
        $limites = config('presentacion.goles');

        return [
            'local' => $local,
            'visita' => $visita,
            'total' => $total,
            'frase' => match (true) {
                $total >= $limites['muchos'] => 'partido de muchos goles',
                $total <= $limites['pocos'] => 'partido de pocos goles',
                default => 'goles en lo normal',
            },
        ];
    }
}
