<?php

namespace App\Futbol\Patrones;

use Closure;

// Lo que se cuenta en los patrones ("ganó", "hubo más de 2.5 goles"...), visto desde un equipo.
// Cada evento recibe lo del equipo ($p) y lo del rival ($r): ['goles' => , 'corners' => , ...].
final class Eventos
{
    // Datos de conteo: nombre y verbo para el texto
    public const CONTEOS = [
        'corners' => ['córners', 'sacó'],
        'tarjetas' => ['tarjetas', 'vio'],
        'remates' => ['remates', 'hizo'],
        'remates_a_puerta' => ['remates a puerta', 'hizo'],
    ];

    // Líneas de goles que tienen mercado
    private const LINEAS_DE_GOLES = [1.5, 2.5, 3.5];

    // código => ['texto' => , 'quien' => , 'familia' => , 'orden' => , 'pasa' => Closure]
    // 'quien': de quién habla el texto ('propio' = el equipo, 'rival' = su rival, 'partido' = los dos).
    // En una familia, un evento de orden mayor es más exigente ("marcó 2 o más" contra "marcó").
    // 'pasa' devuelve null si falta el dato. $lineas: config('modelo.lineas')
    public static function catalogo(array $lineas): array
    {
        $e = [];
        $agregar = function (string $codigo, string $texto, string $quien, string $familia, float $orden, Closure $pasa) use (&$e) {
            $e[$codigo] = compact('texto', 'quien', 'familia', 'orden', 'pasa');
        };

        $agregar('gana', 'ganó', 'propio', 'gana', 2, fn ($p, $r) => $p['goles'] > $r['goles']);
        $agregar('no_pierde', 'no perdió', 'propio', 'gana', 1, fn ($p, $r) => $p['goles'] >= $r['goles']);
        $agregar('pierde', 'perdió', 'propio', 'pierde', 2, fn ($p, $r) => $p['goles'] < $r['goles']);
        $agregar('no_gana', 'no ganó', 'propio', 'pierde', 1, fn ($p, $r) => $p['goles'] <= $r['goles']);
        $agregar('empata', 'empató', 'propio', 'empata', 1, fn ($p, $r) => $p['goles'] === $r['goles']);
        $agregar('no_empata', 'no empató', 'propio', 'no_empata', 1, fn ($p, $r) => $p['goles'] !== $r['goles']);

        $agregar('marca', 'marcó', 'propio', 'marca', 1, fn ($p) => $p['goles'] > 0);
        $agregar('marca_mas_1.5', 'marcó 2 o más goles', 'propio', 'marca', 2, fn ($p) => $p['goles'] > 1);
        $agregar('marca_mas_2.5', 'marcó 3 o más goles', 'propio', 'marca', 3, fn ($p) => $p['goles'] > 2);
        $agregar('marca_menos_1.5', 'marcó menos de 2 goles', 'propio', 'marca_menos', -1.5, fn ($p) => $p['goles'] < 2);
        $agregar('marca_menos_2.5', 'marcó menos de 3 goles', 'propio', 'marca_menos', -2.5, fn ($p) => $p['goles'] < 3);
        $agregar('recibe_menos_1.5', 'recibió menos de 2 goles', 'propio', 'recibe_menos', -1.5, fn ($p, $r) => $r['goles'] < 2);
        $agregar('recibe_menos_2.5', 'recibió menos de 3 goles', 'propio', 'recibe_menos', -2.5, fn ($p, $r) => $r['goles'] < 3);
        $agregar('no_marca', 'no marcó', 'propio', 'no_marca', 1, fn ($p) => $p['goles'] === 0);
        $agregar('recibe', 'recibió gol', 'propio', 'recibe', 1, fn ($p, $r) => $r['goles'] > 0);
        $agregar('recibe_mas_1.5', 'recibió 2 o más goles', 'propio', 'recibe', 2, fn ($p, $r) => $r['goles'] > 1);
        $agregar('recibe_mas_2.5', 'recibió 3 o más goles', 'propio', 'recibe', 3, fn ($p, $r) => $r['goles'] > 2);
        $agregar('cero', 'dejó su portería a cero', 'propio', 'cero', 1, fn ($p, $r) => $r['goles'] === 0);

        $agregar('ambos', 'marcaron los dos equipos', 'partido', 'ambos', 1, fn ($p, $r) => $p['goles'] > 0 && $r['goles'] > 0);
        $agregar('no_ambos', 'no marcaron los dos equipos', 'partido', 'no_ambos', 1, fn ($p, $r) => $p['goles'] === 0 || $r['goles'] === 0);

        // En "más de", la línea más alta es la más exigente; en "menos de", la más baja
        foreach (self::LINEAS_DE_GOLES as $l) {
            $agregar("total_mas_{$l}", "hubo más de {$l} goles", 'partido', 'total_mas', $l, fn ($p, $r) => $p['goles'] + $r['goles'] > $l);
            $agregar("total_menos_{$l}", "hubo menos de {$l} goles", 'partido', 'total_menos', -$l, fn ($p, $r) => $p['goles'] + $r['goles'] < $l);
        }

        foreach (self::CONTEOS as $d => [$nombre, $verbo]) {
            if (! isset($lineas[$d])) {
                continue;
            }

            // Solo cuenta si están los dos datos
            $con = fn (Closure $f) => fn ($p, $r) => $p[$d] === null || $r[$d] === null ? null : $f($p[$d], $r[$d]);

            foreach ($lineas[$d]['total'] as $l) {
                $agregar("{$d}_total_mas_{$l}", "hubo más de {$l} {$nombre}", 'partido', "{$d}_total_mas", $l, $con(fn ($a, $b) => $a + $b > $l));
                $agregar("{$d}_total_menos_{$l}", "hubo menos de {$l} {$nombre}", 'partido', "{$d}_total_menos", -$l, $con(fn ($a, $b) => $a + $b < $l));
            }

            foreach ($lineas[$d]['equipo'] as $l) {
                $agregar("{$d}_propios_mas_{$l}", "{$verbo} más de {$l} {$nombre}", 'propio', "{$d}_propios_mas", $l, $con(fn ($a) => $a > $l));
                $agregar("{$d}_propios_menos_{$l}", "{$verbo} menos de {$l} {$nombre}", 'propio', "{$d}_propios_menos", -$l, $con(fn ($a) => $a < $l));
                $agregar("{$d}_rival_mas_{$l}", "{$verbo} más de {$l} {$nombre}", 'rival', "{$d}_rival_mas", $l, $con(fn ($a, $b) => $b > $l));
                $agregar("{$d}_rival_menos_{$l}", "{$verbo} menos de {$l} {$nombre}", 'rival', "{$d}_rival_menos", -$l, $con(fn ($a, $b) => $b < $l));
            }

            $agregar("{$d}_mas_que_rival", "{$verbo} más {$nombre} que su rival", 'propio', "{$d}_mas_que_rival", 1, $con(fn ($a, $b) => $a > $b));
            $agregar("{$d}_iguales", "{$verbo} los mismos {$nombre} que su rival", 'propio', "{$d}_iguales", 1, $con(fn ($a, $b) => $a === $b));
            $agregar("{$d}_menos_que_rival", "{$verbo} menos {$nombre} que su rival", 'propio', "{$d}_menos_que_rival", 1, $con(fn ($a, $b) => $a < $b));
        }

        if (isset($lineas['tarjetas'])) {
            $agregar('tarjetas_ambos', 'los dos equipos vieron tarjeta', 'partido', 'tarjetas_ambos', 1,
                fn ($p, $r) => $p['tarjetas'] === null || $r['tarjetas'] === null ? null : $p['tarjetas'] > 0 && $r['tarjetas'] > 0);
            $agregar('tarjetas_no_ambos', 'algún equipo se quedó sin tarjeta', 'partido', 'tarjetas_no_ambos', 1,
                fn ($p, $r) => $p['tarjetas'] === null || $r['tarjetas'] === null ? null : $p['tarjetas'] === 0 || $r['tarjetas'] === 0);
        }

        return $e;
    }

    // Evento que corresponde a una opción de mercado (como se guarda en prediction_markets), visto desde el
    // local ($esLocal) o desde el visitante del partido. Por ejemplo, "gana el local" es "ganó" en la historia
    // del local y "perdió" en la del visitante. null si el mercado no tiene patrón (marcador, goleador...).
    public static function deMercado(string $mercado, string $opcion, bool $esLocal): ?string
    {
        $codigo = self::desdeElLocal($mercado, $opcion);

        return $codigo === null || $esLocal ? $codigo : self::invertir($codigo);
    }

    private static function desdeElLocal(string $mercado, string $opcion): ?string
    {
        $fijos = [
            '1x2' => ['local' => 'gana', 'empate' => 'empata', 'visita' => 'pierde'],
            'doble_oportunidad' => ['1x' => 'no_pierde', 'x2' => 'no_gana', '12' => 'no_empata'],
            'ambos_marcan' => ['si' => 'ambos', 'no' => 'no_ambos'],
            'tarjetas_ambos' => ['si' => 'tarjetas_ambos', 'no' => 'tarjetas_no_ambos'],
        ];

        if (isset($fijos[$mercado])) {
            return $fijos[$mercado][$opcion] ?? null;
        }

        return match (true) {
            // 'mas_2.5' → 'total_mas_2.5'
            $mercado === 'goles' => "total_{$opcion}",
            $mercado === 'goles_local' => ['marca' => 'marca', 'no_marca' => 'no_marca'][$opcion] ?? "marca_{$opcion}",
            // Desde el local, que el visitante no marque es dejar la portería a cero
            $mercado === 'goles_visita' => ['marca' => 'recibe', 'no_marca' => 'cero'][$opcion] ?? "recibe_{$opcion}",
            (bool) preg_match('/^(.+)_(total|local|visita|quien_mas)$/', $mercado, $m) && isset(self::CONTEOS[$m[1]]) => match ($m[2]) {
                'total' => "{$m[1]}_total_{$opcion}",
                'local' => "{$m[1]}_propios_{$opcion}",
                'visita' => "{$m[1]}_rival_{$opcion}",
                'quien_mas' => ['local' => "{$m[1]}_mas_que_rival", 'iguales' => "{$m[1]}_iguales", 'visita' => "{$m[1]}_menos_que_rival"][$opcion] ?? null,
            },
            default => null,
        };
    }

    // El mismo evento visto desde el otro equipo
    private static function invertir(string $c): string
    {
        $fijos = ['gana' => 'pierde', 'pierde' => 'gana', 'no_pierde' => 'no_gana', 'no_gana' => 'no_pierde',
            'no_marca' => 'cero', 'cero' => 'no_marca'];

        return match (true) {
            isset($fijos[$c]) => $fijos[$c],
            str_ends_with($c, '_mas_que_rival') => str_replace('_mas_que_rival', '_menos_que_rival', $c),
            str_ends_with($c, '_menos_que_rival') => str_replace('_menos_que_rival', '_mas_que_rival', $c),
            str_starts_with($c, 'marca') => 'recibe'.substr($c, strlen('marca')),
            str_starts_with($c, 'recibe') => 'marca'.substr($c, strlen('recibe')),
            str_contains($c, '_propios_') => str_replace('_propios_', '_rival_', $c),
            str_contains($c, '_rival_') => str_replace('_rival_', '_propios_', $c),
            // Los eventos del partido (goles totales, ambos marcan...) son iguales para los dos
            default => $c,
        };
    }
}
