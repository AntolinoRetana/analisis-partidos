<?php

namespace App\Futbol\Fuerza;

// Calcula ataque y defensa de todos los equipos de una liga a la vez.
// Así cada gol se mide contra la fuerza del rival y la localía es un solo factor para toda la liga.
final class AjusteDeFuerzas
{
    private const SEGUNDOS_POR_DIA = 86400;

    // Partidos con menos peso que esto ya no influyen y se ignoran
    private const PESO_MINIMO = 0.001;

    private const ITERACIONES = 300;

    private const TOLERANCIA = 1e-6;

    // Cuántas vueltas necesitó el último ajuste (para revisar)
    public int $vueltas = 0;

    // $partidos: PartidoJugado ordenados por fecha. Solo se usan los anteriores a $corte.
    // $ascendidos: ids de equipos recién ascendidos en la temporada que se pronostica.
    // $dato: qué se cuenta ('goles', 'xg' para la segunda lectura, 'corners', 'tarjetas'...).
    // Solo entran los partidos que tienen ese dato.
    // $centros: solo para medir variantes (el modelo oficial no lo usa): [equipo => [ataque, defensa]] hacia los que se
    // acerca ese equipo en vez del de ascendido. El equipo queda con fuerza aunque aún no haya jugado.
    public function ajustar(array $partidos, int $corte, Parametros $p, array $ascendidos = [], ?Fuerzas $inicio = null, string $dato = 'goles', array $centros = []): Fuerzas
    {
        $previos = array_values(array_filter($partidos,
            fn (PartidoJugado $x) => $x->fecha < $corte && $x->valor($dato) !== null));
        $pesos = $this->pesos($previos, $corte, $p);

        // Cada partido son dos observaciones: goles del local y goles de la visita
        $peso = $goles = $ataca = $defiende = $esLocal = [];
        $jugados = [];

        foreach ($previos as $i => $x) {
            if ($pesos[$i] < self::PESO_MINIMO) {
                continue;
            }

            [$golesL, $golesV] = $x->valor($dato);

            foreach ([[$x->local, $x->visita, $golesL, 1], [$x->visita, $x->local, $golesV, 0]] as [$a, $d, $g, $l]) {
                $peso[] = $pesos[$i];
                $goles[] = $g;
                $ataca[] = $a;
                $defiende[] = $d;
                $esLocal[] = $l;
            }

            $jugados[$x->local] = ($jugados[$x->local] ?? 0) + 1;
            $jugados[$x->visita] = ($jugados[$x->visita] ?? 0) + 1;
        }

        // Valor hacia el que se acerca cada equipo cuando tiene pocos datos
        $previas = [];

        foreach ($ascendidos as $equipo) {
            $previas[$equipo] = -$p->ascendido;
        }

        $base = $inicio?->base ?? 0.3;
        $localia = $inicio?->localia ?? 0.2;
        $ataque = $defensa = [];
        $centroAtaque = $centroDefensa = $previas;

        foreach ($centros as $equipo => [$a, $d]) {
            [$centroAtaque[$equipo], $centroDefensa[$equipo]] = [$a, $d];
        }

        $equipos = array_keys($centros === [] ? $jugados : $jugados + $centros);

        foreach ($equipos as $equipo) {
            $ataque[$equipo] = $inicio?->ataque[$equipo] ?? $centroAtaque[$equipo] ?? 0.0;
            $defensa[$equipo] = $inicio?->defensa[$equipo] ?? $centroDefensa[$equipo] ?? 0.0;
        }

        $n = count($peso);
        $this->vueltas = 0;

        for ($vuelta = 0; $vuelta < self::ITERACIONES && $n > 0; $vuelta++) {
            $this->vueltas++;

            // Se ajusta cada grupo de valores por turnos (método de Newton)
            // 1) Promedio base y localía
            $g = $h = $gl = $hl = 0.0;

            for ($k = 0; $k < $n; $k++) {
                $lambda = exp($base + $localia * $esLocal[$k] + $ataque[$ataca[$k]] - $defensa[$defiende[$k]]);
                $g += $peso[$k] * ($goles[$k] - $lambda);
                $h += $peso[$k] * $lambda;

                if ($esLocal[$k]) {
                    $gl += $peso[$k] * ($goles[$k] - $lambda);
                    $hl += $peso[$k] * $lambda;
                }
            }

            $cambio = max(abs($g / $h), abs($gl / $hl));
            $base += $g / $h;
            $localia += $gl / $hl;

            // 2) Ataque y 3) defensa: acercar a la media es como sumar partidos imaginarios de nivel promedio
            foreach ([true, false] as $esAtaque) {
                $g = $h = array_fill_keys($equipos, 0.0);

                for ($k = 0; $k < $n; $k++) {
                    $lambda = exp($base + $localia * $esLocal[$k] + $ataque[$ataca[$k]] - $defensa[$defiende[$k]]);
                    $equipo = $esAtaque ? $ataca[$k] : $defiende[$k];
                    $g[$equipo] += $peso[$k] * ($goles[$k] - $lambda);
                    $h[$equipo] += $peso[$k] * $lambda;
                }

                foreach ($equipos as $equipo) {
                    $centro = $esAtaque ? $centroAtaque[$equipo] ?? 0.0 : $centroDefensa[$equipo] ?? 0.0;

                    if ($esAtaque) {
                        $paso = ($g[$equipo] - $p->acercar * ($ataque[$equipo] - $centro)) / ($h[$equipo] + $p->acercar);
                        $ataque[$equipo] += $paso;
                    } else {
                        // Más goles recibidos de lo esperado = defensa más baja
                        $paso = (-$g[$equipo] - $p->acercar * ($defensa[$equipo] - $centro)) / ($h[$equipo] + $p->acercar);
                        $defensa[$equipo] += $paso;
                    }

                    $cambio = max($cambio, abs($paso));
                }
            }

            if ($cambio < self::TOLERANCIA) {
                break;
            }
        }

        return new Fuerzas($base, $localia, $ataque, $defensa, $previas, $jugados);
    }

    // Peso de cada partido: baja con el tiempo y sube si es de los últimos de alguno de los dos equipos
    private function pesos(array $partidos, int $corte, Parametros $p): array
    {
        $recientes = [];
        $cuenta = [];

        for ($i = count($partidos) - 1; $i >= 0; $i--) {
            foreach ([$partidos[$i]->local, $partidos[$i]->visita] as $equipo) {
                $cuenta[$equipo] = ($cuenta[$equipo] ?? 0) + 1;

                if ($cuenta[$equipo] <= $p->recientes) {
                    $recientes[$i] = true;
                }
            }
        }

        $pesos = [];

        foreach ($partidos as $i => $x) {
            $dias = ($corte - $x->fecha) / self::SEGUNDOS_POR_DIA;
            $pesos[$i] = 0.5 ** ($dias / $p->vidaMedia) * (isset($recientes[$i]) ? $p->refuerzo : 1.0);
        }

        return $pesos;
    }
}
