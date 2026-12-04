<?php

namespace App\Services\Presentacion;

use App\Models\Prediction;

// Lo de arriba de cada tarjeta de la lista: quién es el favorito, la barra 1 / X / 2 y los goles esperados.
// Solo lee el pronóstico guardado: no cambia ninguna probabilidad.
class CabeceraDelPartido
{
    // ['favorito' => ['equipo' => nombre, 'probabilidad' => p] o null (partido parejo),
    //  'unox2' => ['local' => p, 'empate' => p, 'visita' => p] o null,
    //  'goles' => ['local' => λ, 'visita' => λ, 'total' => λ, 'frase' => texto]]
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
        ];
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
