<?php

namespace App\Futbol\Tabla;

use App\Futbol\Fuerza\PartidoJugado;

// Arma la tabla de una temporada a partir de los resultados
final class TablaDePosiciones
{
    private const ZONAS_ARRIBA = ['titulo' => 'título', 'champions' => 'Champions', 'europa' => 'Europa League', 'conference' => 'Conference'];

    // $partidos: solo los de la temporada y anteriores a la fecha de la tabla.
    // $equipos: ids de todos los inscritos. $sanciones: [id => puntos (negativos)].
    // Devuelve filas ordenadas, cada una con: equipo, puesto, pj, g, e, p, gf, gc, dg, pts, forma, zona,
    // distancias (puntos de margen sobre cada zona; negativo = le faltan) y decidido (lo que ya no puede cambiar).
    public function calcular(array $partidos, array $equipos, array $reglas, array $sanciones = []): array
    {
        $filas = [];

        foreach ($equipos as $id) {
            $filas[$id] = ['equipo' => $id, 'pj' => 0, 'g' => 0, 'e' => 0, 'p' => 0, 'gf' => 0, 'gc' => 0, 'pts' => $sanciones[$id] ?? 0, 'forma' => ''];
        }

        foreach ($partidos as $x) {
            $this->sumar($filas[$x->local], $x->golesLocal, $x->golesVisita);
            $this->sumar($filas[$x->visita], $x->golesVisita, $x->golesLocal);
        }

        foreach ($filas as &$fila) {
            $fila['dg'] = $fila['gf'] - $fila['gc'];
            // Últimos 5, el más reciente a la derecha
            $fila['forma'] = substr($fila['forma'], -5);
        }
        unset($fila);

        $ordenadas = $this->ordenar($filas, $partidos, $reglas['desempate'] ?? 'diferencia');
        $porJugar = 2 * (count($equipos) - 1);

        foreach ($ordenadas as $i => &$fila) {
            $fila['puesto'] = $i + 1;
            $fila['maximo'] = $fila['pts'] + 3 * max(0, $porJugar - $fila['pj']);
        }
        unset($fila);

        // Copia completa: cada equipo se compara con todos, que aún tienen su máximo posible
        $completa = $ordenadas;

        foreach ($ordenadas as &$fila) {
            [$fila['zona'], $fila['distancias'], $fila['decidido']] = $this->loQueSeJuega($fila, $completa, $reglas);
            unset($fila['maximo']);
        }
        unset($fila);

        return $ordenadas;
    }

    private function sumar(array &$fila, int $favor, int $contra): void
    {
        $fila['pj']++;
        $fila['gf'] += $favor;
        $fila['gc'] += $contra;
        $resultado = $favor <=> $contra;
        $fila[[1 => 'g', 0 => 'e', -1 => 'p'][$resultado]]++;
        $fila['pts'] += [1 => 3, 0 => 1, -1 => 0][$resultado];
        $fila['forma'] .= [1 => 'G', 0 => 'E', -1 => 'P'][$resultado];
    }

    private function ordenar(array $filas, array $partidos, string $desempate): array
    {
        // Primero por puntos; los empatados se desempatan entre ellos
        $grupos = [];

        foreach ($filas as $fila) {
            $grupos[$fila['pts']][] = $fila;
        }

        krsort($grupos);
        $ordenadas = [];

        foreach ($grupos as $grupo) {
            array_push($ordenadas, ...$this->desempatar($grupo, $partidos, $desempate));
        }

        return $ordenadas;
    }

    private function desempatar(array $grupo, array $partidos, string $desempate): array
    {
        if (count($grupo) === 1) {
            return $grupo;
        }

        $ids = array_column($grupo, 'equipo');
        $entreEllos = array_filter($partidos, fn (PartidoJugado $x) => in_array($x->local, $ids, true) && in_array($x->visita, $ids, true));
        $mini = $this->miniTabla($ids, $entreEllos);

        // LaLiga: el enfrentamiento directo cuenta solo si ya se jugaron ida y vuelta entre todos
        $completo = count($entreEllos) === count($ids) * (count($ids) - 1);
        $porEnfrentamientos = $desempate === 'enfrentamientos' && $completo;

        usort($grupo, function ($a, $b) use ($mini, $porEnfrentamientos) {
            $criterios = $porEnfrentamientos
                ? [[$mini[$a['equipo']]['pts'], $mini[$b['equipo']]['pts']], [$mini[$a['equipo']]['dg'], $mini[$b['equipo']]['dg']], [$a['dg'], $b['dg']], [$a['gf'], $b['gf']]]
                : [[$a['dg'], $b['dg']], [$a['gf'], $b['gf']], [$mini[$a['equipo']]['pts'], $mini[$b['equipo']]['pts']]];

            foreach ($criterios as [$x, $y]) {
                if ($x !== $y) {
                    return $y <=> $x;
                }
            }

            return $a['equipo'] <=> $b['equipo'];
        });

        return $grupo;
    }

    private function miniTabla(array $ids, array $partidos): array
    {
        $mini = array_fill_keys($ids, ['pts' => 0, 'dg' => 0]);

        foreach ($partidos as $x) {
            $mini[$x->local]['dg'] += $x->golesLocal - $x->golesVisita;
            $mini[$x->visita]['dg'] += $x->golesVisita - $x->golesLocal;
            $mini[$x->local]['pts'] += [1 => 3, 0 => 1, -1 => 0][$x->golesLocal <=> $x->golesVisita];
            $mini[$x->visita]['pts'] += [1 => 3, 0 => 1, -1 => 0][$x->golesVisita <=> $x->golesLocal];
        }

        return $mini;
    }

    // Zona actual, margen en puntos con cada zona y lo ya decidido (cuentas aproximadas: no mira quién juega con quién)
    private function loQueSeJuega(array $fila, array $tabla, array $reglas): array
    {
        $otros = array_values(array_filter($tabla, fn ($t) => $t['equipo'] !== $fila['equipo']));
        // Cuántos pueden terminar por encima de él y a cuántos puede superar
        $puedenSuperarlo = count(array_filter($otros, fn ($t) => $t['maximo'] >= $fila['pts']));
        $puedeSuperarlos = count(array_filter($otros, fn ($t) => $t['pts'] <= $fila['maximo']));
        $puntos = array_column($tabla, 'pts');
        $n = count($tabla);
        $zona = null;
        $distancias = [];
        $asegurado = null;
        $sinOpcion = null;

        foreach (self::ZONAS_ARRIBA as $clave => $nombre) {
            if (! isset($reglas[$clave]) || $reglas[$clave] >= $n) {
                continue;
            }

            $k = $reglas[$clave];
            $dentro = $fila['puesto'] <= $k;
            $zona ??= $dentro ? $nombre : null;
            // Dentro: ventaja sobre el primero de fuera. Fuera: puntos que le faltan para el último de dentro.
            $distancias[$clave] = $fila['pts'] - $puntos[$dentro ? $k : $k - 1];

            // Lo más alto que tiene asegurado y lo más bajo a lo que ya no llega
            if ($puedenSuperarlo < $k) {
                $asegurado ??= $nombre.($clave === 'titulo' ? ' asegurado' : ' asegurada');
            }

            if ($puedeSuperarlos < $n - $k) {
                $sinOpcion = "sin opción de {$nombre}";
            }
        }

        $decidido = array_values(array_filter([$asegurado, $sinOpcion]));

        if (isset($reglas['descenso']) && $reglas['descenso'] < $n) {
            $r = $reglas['descenso'];
            $salvado = $fila['puesto'] <= $n - $r;
            $zona ??= $salvado ? null : 'descenso';
            // Salvado: ventaja sobre el primero en descenso. En descenso: puntos que le faltan para salir.
            $distancias['descenso'] = $fila['pts'] - $puntos[$salvado ? $n - $r : $n - $r - 1];

            if ($puedenSuperarlo < $n - $r) {
                $decidido[] = 'salvado';
            } elseif ($puedeSuperarlos < $r) {
                $decidido[] = 'descendido';
            }
        }

        return [$zona, $distancias, $decidido];
    }
}
