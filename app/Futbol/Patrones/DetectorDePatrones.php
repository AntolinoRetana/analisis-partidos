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

    // Rachas fuertes del partido, de la más fuerte a la menos fuerte.
    // Cada una: ['sujeto' => , 'condicion' => , 'evento' => , 'pasaron' => , 'partidos' => ]
    public function rachas(): array
    {
        $minimo = $this->config['racha']['minimo'];
        $minimoPartidos = $this->config['racha']['partidos'];
        $mejores = [];

        foreach (['local' => ['casa', 'todos'], 'visita' => ['fuera', 'todos'], 'h2h' => ['todos']] as $sujeto => $condiciones) {
            $ventanas = $sujeto === 'h2h' ? [$this->config['h2h']] : $this->config['ventanas'];

            foreach ($condiciones as $condicion) {
                foreach ($this->eventos as $codigo => $evento) {
                    foreach ($ventanas as $ventana) {
                        $f = $this->frecuencia($codigo, $sujeto, $condicion, $ventana);

                        if ($f['partidos'] < $minimoPartidos || $f['pasaron'] < $minimo * $f['partidos'] - 1e-9) {
                            continue;
                        }

                        $racha = ['sujeto' => $sujeto, 'condicion' => $condicion, 'evento' => $codigo] + $f;
                        $clave = "{$sujeto}|{$evento['familia']}";

                        // De una misma familia queda una sola: la más exigente y, a igualdad, la de más partidos
                        if (! isset($mejores[$clave]) || self::mejor($racha, $evento['orden'], $mejores[$clave])) {
                            $mejores[$clave] = $racha + ['orden' => $evento['orden']];
                        }
                    }
                }
            }
        }

        $rachas = array_map(fn (array $r) => array_diff_key($r, ['orden' => 0]), array_values($mejores));
        usort($rachas, fn ($a, $b) => [$b['pasaron'] / $b['partidos'], $b['partidos']] <=> [$a['pasaron'] / $a['partidos'], $a['partidos']]);

        return array_slice($rachas, 0, $this->config['mostrar']);
    }

    private static function mejor(array $racha, float $orden, array $actual): bool
    {
        return [$orden, $racha['partidos'], $racha['pasaron']] > [$actual['orden'], $actual['partidos'], $actual['pasaron']];
    }
}
