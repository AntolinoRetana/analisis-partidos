<?php

namespace App\Apuestas;

use App\Models\Fixture;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

// El fold que el usuario va armando. Vive en la sesión (no en la base) hasta que lo anota.
// Cada selección: ['clave' => , 'partido' => id, 'opcion' => 'mercado|opción'] o, sin pronóstico (solo real),
// ['clave' => , 'descripcion' => ].
final class FoldEnArmado
{
    private const LLAVE = 'fold';

    public function __construct(private Session $sesion) {}

    public function selecciones(): array
    {
        return $this->sesion->get(self::LLAVE, []);
    }

    public function cuantas(): int
    {
        return count($this->selecciones());
    }

    // Agrega una opción de un partido. Devuelve un error si ya hay otra del mismo partido.
    public function agregar(Fixture $partido, string $opcion): ?string
    {
        if (collect($this->selecciones())->contains('partido', $partido->id)) {
            return 'Ya tienes una opción de este partido en el fold: un fold es siempre de partidos distintos.';
        }

        $this->guardar([...$this->selecciones(), ['clave' => Str::random(8), 'partido' => $partido->id, 'opcion' => $opcion]]);

        return null;
    }

    public function agregarSinPronostico(string $descripcion): void
    {
        $this->guardar([...$this->selecciones(), ['clave' => Str::random(8), 'descripcion' => mb_substr(trim($descripcion), 0, 200)]]);
    }

    public function quitar(string $clave): void
    {
        $this->guardar(array_filter($this->selecciones(), fn ($s) => $s['clave'] !== $clave));
    }

    public function vaciar(): void
    {
        $this->sesion->forget(self::LLAVE);
    }

    // Quita las de partidos que ya empezaron (o que ya no tienen pronóstico). Devuelve los nombres de los quitados.
    public function quitarEmpezados(): array
    {
        $quedan = $quitados = [];
        $partidos = Fixture::with(['homeTeam', 'awayTeam'])->findMany(array_filter(array_column($this->selecciones(), 'partido')))->keyBy('id');

        foreach ($this->selecciones() as $s) {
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

    private function guardar(array $selecciones): void
    {
        $this->sesion->put(self::LLAVE, array_values($selecciones));
    }
}
