<?php

namespace App\Futbol\Patrones;

// Cuenta "N de los últimos M" con los partidos de una muestra. No lee la base: todo en memoria.
final class DetectorDePatrones
{
    private array $eventos;

    // $config: config('modelo.patrones'); $lineas: config('modelo.lineas')
    public function __construct(private MuestraDePatrones $muestra, private array $config, array $lineas)
    {
        $this->eventos = Eventos::catalogo($lineas);
    }

    public static function desdeConfig(MuestraDePatrones $muestra): self
    {
        return new self($muestra, config('modelo.patrones'), config('modelo.lineas'));
    }

    // ['pasaron' => , 'partidos' => ] en los últimos $ventana partidos que tienen el dato (null = todos).
    // null si el evento no existe.
    public function frecuencia(string $evento, string $sujeto, string $condicion, ?int $ventana = null): ?array
    {
        $pasa = $this->eventos[$evento]['pasa'] ?? null;

        if ($pasa === null) {
            return null;
        }

        $pasaron = $partidos = 0;

        foreach ($this->muestra->partidos($sujeto, $condicion) as $x) {
            if ($ventana !== null && $partidos === $ventana) {
                break;
            }

            $paso = $pasa($x->propio(), $x->rival());

            // Partido sin el dato (por ejemplo, sin córners): no cuenta
            if ($paso === null) {
                continue;
            }

            $partidos++;
            $pasaron += $paso ? 1 : 0;
        }

        return ['pasaron' => $pasaron, 'partidos' => $partidos];
    }

    // Las señales de una opción de mercado, para la escala de confianza. null si el mercado no tiene patrón.
    public function senales(string $mercado, string $opcion): ?array
    {
        $local = Eventos::deMercado($mercado, $opcion, true);
        $visita = Eventos::deMercado($mercado, $opcion, false);

        if (! isset($this->eventos[$local], $this->eventos[$visita])) {
            return null;
        }

        $ultimos = $this->config['ultimos'];

        return [
            'temporada_local' => $this->frecuencia($local, 'local', 'temporada'),
            'temporada_visita' => $this->frecuencia($visita, 'visita', 'temporada'),
            'ultimos_local' => $this->frecuencia($local, 'local', 'todos', $ultimos),
            'ultimos_visita' => $this->frecuencia($visita, 'visita', 'todos', $ultimos),
            'h2h' => $this->frecuencia($local, 'h2h', 'todos', $this->config['h2h']),
        ];
    }

    // Tabla del reporte: últimos 5, 10 y 20 de cada equipo (en su condición y en todos) y el H2H
    public function tabla(string $mercado, string $opcion): ?array
    {
        $local = Eventos::deMercado($mercado, $opcion, true);
        $visita = Eventos::deMercado($mercado, $opcion, false);

        if (! isset($this->eventos[$local], $this->eventos[$visita])) {
            return null;
        }

        $ventanas = fn (string $evento, string $sujeto, string $condicion) => array_combine($this->config['ventanas'],
            array_map(fn (int $v) => $this->frecuencia($evento, $sujeto, $condicion, $v), $this->config['ventanas']));

        return [
            'local' => ['casa' => $ventanas($local, 'local', 'casa'), 'todos' => $ventanas($local, 'local', 'todos')],
            'visita' => ['fuera' => $ventanas($visita, 'visita', 'fuera'), 'todos' => $ventanas($visita, 'visita', 'todos')],
            'h2h' => $this->frecuencia($local, 'h2h', 'todos', $this->config['h2h']),
        ];
    }

    // Todas las rachas fuertes, sin juntar familias.
    // Cada una: ['sujeto' => , 'condicion' => , 'evento' => , 'pasaron' => , 'partidos' => , 'familia' => , 'orden' => ]
    public function candidatas(): array
    {
        $minimo = $this->config['racha']['minimo'];
        $minimoPartidos = $this->config['racha']['partidos'];
        $candidatas = [];

        foreach (['local' => ['casa', 'todos'], 'visita' => ['fuera', 'todos'], 'h2h' => ['todos']] as $sujeto => $condiciones) {
            $ventanas = $sujeto === 'h2h' ? [$this->config['h2h']] : $this->config['ventanas'];

            foreach ($condiciones as $condicion) {
                foreach ($this->eventos as $codigo => $evento) {
                    foreach ($ventanas as $ventana) {
                        $f = $this->frecuencia($codigo, $sujeto, $condicion, $ventana);

                        if ($f['partidos'] >= $minimoPartidos && $f['pasaron'] >= $minimo * $f['partidos'] - 1e-9) {
                            $candidatas[] = ['sujeto' => $sujeto, 'condicion' => $condicion, 'evento' => $codigo] + $f
                                + ['familia' => $evento['familia'], 'orden' => $evento['orden']];
                        }
                    }
                }
            }
        }

        return $candidatas;
    }

    // Rachas fuertes del partido, de la más fuerte a la menos fuerte.
    // Cada una: ['sujeto' => , 'condicion' => , 'evento' => , 'pasaron' => , 'partidos' => ]
    public function rachas(): array
    {
        // De una misma familia queda una sola: la más exigente y, a igualdad, la de más partidos
        $rachas = self::unaPorFamilia($this->candidatas(), fn (array $r) => [$r['orden'], $r['partidos'], $r['pasaron']]);
        usort($rachas, fn ($a, $b) => [$b['pasaron'] / $b['partidos'], $b['partidos']] <=> [$a['pasaron'] / $a['partidos'], $a['partidos']]);

        return array_slice(array_map(fn (array $r) => array_diff_key($r, ['familia' => 0, 'orden' => 0]), $rachas), 0, $this->config['mostrar']);
    }

    // Rachas que pasan más de lo esperado: $referencia(racha) da lo esperado (la probabilidad del modelo o lo normal
    // en la liga) o null si no hay con qué comparar, y entonces no se muestra. Quedan las que lo superan en $minimo
    // o más, una por familia, ordenadas por cuánto lo superan. Cada una trae además 'referencia' y 'sobre'.
    public function rachasSobre(callable $referencia, float $minimo, int $mostrar): array
    {
        $rachas = [];

        foreach ($this->candidatas() as $r) {
            $esperado = $referencia($r);

            if ($esperado === null) {
                continue;
            }

            $sobre = $r['pasaron'] / $r['partidos'] - $esperado;

            if ($sobre >= $minimo - 1e-9) {
                $rachas[] = $r + ['referencia' => $esperado, 'sobre' => $sobre];
            }
        }

        $rachas = self::unaPorFamilia($rachas, fn (array $r) => [$r['sobre'], $r['partidos']]);
        usort($rachas, fn ($a, $b) => [$b['sobre'], $b['partidos']] <=> [$a['sobre'], $a['partidos']]);

        return array_slice(array_map(fn (array $r) => array_diff_key($r, ['familia' => 0, 'orden' => 0]), $rachas), 0, $mostrar);
    }

    // La mejor de cada sujeto y familia según $puntaje (arreglo que se compara en orden)
    private static function unaPorFamilia(array $rachas, callable $puntaje): array
    {
        $mejores = [];

        foreach ($rachas as $r) {
            $clave = "{$r['sujeto']}|{$r['familia']}";

            if (! isset($mejores[$clave]) || $puntaje($r) > $puntaje($mejores[$clave])) {
                $mejores[$clave] = $r;
            }
        }

        return array_values($mejores);
    }
}
