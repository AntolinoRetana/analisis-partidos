<?php

namespace App\Apuestas;

use App\Models\Fixture;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

// El fold que el usuario va armando. Vive en la sesión (no en la base) hasta que lo anota.
// Cada pata: ['clave' => , 'partido' => id, 'condiciones' => [['opcion' => 'mercado|opción'] o
// ['dato' => , 'lado' => , 'linea' => ], ...]] o, sin pronóstico (solo real), ['clave' => , 'descripcion' => ].
// La clave cambia cada vez que la pata cambia: así su cuota se vuelve a pedir.
final class FoldEnArmado
{
    private const LLAVE = 'fold';

    public function __construct(private Session $sesion) {}

    public function patas(): array
    {
        // Las de antes (una 'opcion' suelta) pasan a ser una pata de una condición
        return array_map(fn (array $s) => isset($s['opcion'])
            ? ['clave' => $s['clave'], 'partido' => $s['partido'], 'condiciones' => [['opcion' => $s['opcion']]]]
            : $s, $this->sesion->get(self::LLAVE, []));
    }

    public function cuantas(): int
    {
        return count($this->patas());
    }

    // Agrega una opción de un partido. Si el partido ya está, se suma como otra condición de esa pata (Crear apuesta).
    // Devuelve 'nueva', 'sumada' o 'repetida'.
    public function agregar(Fixture $partido, string $opcion): string
    {
        return $this->agregarCondiciones($partido, [['opcion' => $opcion]]);
    }

    // Agrega las condiciones de Crear apuesta: pata nueva o, si el partido ya está, se suman a esa pata (sin repetir)
    public function agregarCondiciones(Fixture $partido, array $condiciones): string
    {
        $patas = $this->patas();

        foreach ($patas as $i => $p) {
            if (($p['partido'] ?? null) !== $partido->id) {
                continue;
            }

            $nuevas = array_values(array_filter($condiciones, fn ($c) => ! in_array(self::llave($c), array_map(self::llave(...), $p['condiciones']), true)));

            if ($nuevas === []) {
                return 'repetida';
            }

            $patas[$i] = ['clave' => Str::random(8), 'partido' => $partido->id, 'condiciones' => [...$p['condiciones'], ...$nuevas]];
            $this->guardar($patas);

            return 'sumada';
        }

        $this->guardar([...$patas, ['clave' => Str::random(8), 'partido' => $partido->id, 'condiciones' => array_values($condiciones)]]);

        return 'nueva';
    }

    public function agregarSinPronostico(string $descripcion): void
    {
        $this->guardar([...$this->patas(), ['clave' => Str::random(8), 'descripcion' => mb_substr(trim($descripcion), 0, 200)]]);
    }

    public function quitar(string $clave): void
    {
        $this->guardar(array_filter($this->patas(), fn ($s) => $s['clave'] !== $clave));
    }

    // Quita una condición de una pata (si era la única, quita la pata)
    public function quitarCondicion(string $clave, int $indice): void
    {
        $patas = [];

        foreach ($this->patas() as $p) {
            if ($p['clave'] === $clave && isset($p['condiciones'][$indice])) {
                $quedan = array_values(array_diff_key($p['condiciones'], [$indice => true]));

                if ($quedan === []) {
                    continue;
                }

                $p = ['clave' => Str::random(8), 'partido' => $p['partido'], 'condiciones' => $quedan];
            }

            $patas[] = $p;
        }

        $this->guardar($patas);
    }

    public function vaciar(): void
    {
        $this->sesion->forget(self::LLAVE);
    }

    // Quita las de partidos que ya empezaron (o que ya no tienen pronóstico). Devuelve los nombres de los quitados.
    public function quitarEmpezados(): array
    {
        $quedan = $quitados = [];
        $partidos = Fixture::with(['homeTeam', 'awayTeam'])->findMany(array_filter(array_column($this->patas(), 'partido')))->keyBy('id');

        foreach ($this->patas() as $s) {
            $f = isset($s['partido']) ? $partidos->get($s['partido']) : null;

            if (isset($s['partido']) && (! $f || ! OpcionesParaAnotar::pronostico($f))) {
                $quitados[] = $f ? "{$f->homeTeam->name} vs {$f->awayTeam->name}" : 'un partido que ya no está';
            } else {
                $quedan[] = $s;
            }
        }

        if ($quitados) {
            $this->guardar($quedan);
        }

        return $quitados;
    }

    // Lo que identifica una condición: la opción o el dato, el lado y la línea
    public static function llave(array $c): string
    {
        return $c['opcion'] ?? "{$c['dato']}|{$c['lado']}|".LineaLibre::linea((float) $c['linea']);
    }

    private function guardar(array $patas): void
    {
        $this->sesion->put(self::LLAVE, array_values($patas));
    }
}
