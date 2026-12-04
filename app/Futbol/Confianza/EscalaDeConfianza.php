<?php

namespace App\Futbol\Confianza;

// Confianza de una opción: nivel por probabilidad y después los topes. Las señales se leen siempre (información);
// solo bajan el nivel si 'senales_bajan' está activo (desactivado desde la versión 2.3). No cambia ninguna probabilidad.
final class EscalaDeConfianza
{
    // Margen para comparar decimales
    private const E = 1e-9;

    // $config: config('confianza')
    public function __construct(private array $config) {}

    public static function desdeConfig(): self
    {
        return new self(config('confianza'));
    }

    // El marcador exacto y el doblete no llevan nivel; en el goleador solo "sí marca"
    public static function llevaNivel(string $mercado): bool
    {
        return $mercado !== 'marcador' && ! str_starts_with($mercado, 'doblete_');
    }

    // $senales: ['temporada_local' => ['pasaron' => , 'partidos' => ], ...] o null si la opción no tiene patrones.
    // $topes: lo que devuelve topes().
    // Devuelve ['nivel' => Nivel, 'senales' => [clave => [pasaron, partidos, lectura]] o null, 'motivos' => [códigos]]
    public function evaluar(float $probabilidad, ?array $senales, array $topes = []): array
    {
        // La misma precisión con la que se guarda la probabilidad
        $probabilidad = round($probabilidad, 5);
        $nivel = $this->porProbabilidad($probabilidad);

        // Por debajo del mínimo ya es Baja: nada puede bajarla más
        if ($nivel === Nivel::Baja) {
            return ['nivel' => $nivel, 'senales' => null, 'motivos' => []];
        }

        $leidas = $this->leer($probabilidad, $senales ?? []);
        $porSenales = self::porSenales(array_column($leidas, 2));
        $motivos = [];

        if ($this->config['senales_bajan'] && $porSenales->orden() < $nivel->orden()) {
            $contra = array_keys(array_filter($leidas, fn (array $s) => $s[2] === 'contra'));
            $motivos = $contra === [] ? ['sin_muestra'] : array_map(fn (string $s) => "en_contra:{$s}", $contra);
            $nivel = $porSenales;
        }

        $antes = $nivel;

        foreach ($topes as $codigo => $maximo) {
            if ($maximo->orden() < $antes->orden()) {
                $motivos[] = "tope:{$codigo}";
                $nivel = $nivel->menor($maximo);
            }
        }

        return ['nivel' => $nivel, 'senales' => $leidas ?: null, 'motivos' => $motivos];
    }

    // Topes que le tocan a una opción de un partido: [código => Nivel máximo]
    // $faltan: códigos de datos que faltaron. $menor: amistosos, femeninas y asiáticas.
    public function topes(string $mercado, string $opcion, bool $copa, array $faltan, bool $menor = false): array
    {
        $topes = [];

        // En copas hay rotaciones: hasta que salgan las alineaciones
        if ($copa && in_array('alineaciones', $faltan, true)) {
            $topes['copa'] = Nivel::Media;
        }

        if ($menor) {
            $topes['competicion'] = Nivel::Media;
        }

        // Calidad de datos: nunca Alta
        foreach (array_intersect($this->config['impiden_alta'], $faltan) as $codigo) {
            $topes[$codigo] = Nivel::MediaAlta;
        }

        // Máximo Media por mercado y opción, salvo los lados que demostraron que pueden subir
        $clave = "{$mercado}:{$opcion}";

        if (! self::coincide($clave, $this->config['pueden_subir'] ?? [])) {
            foreach ($this->config['maximo_media'] as $codigo => $comienzos) {
                if (self::coincide($clave, (array) $comienzos)) {
                    $topes[$codigo] = Nivel::Media;
                }
            }
        }

        return $topes;
    }

    // ¿'mercado:opción' empieza por alguno de los comienzos? Un comienzo sin ':' vale para todas las opciones.
    private static function coincide(string $clave, array $comienzos): bool
    {
        foreach ($comienzos as $comienzo) {
            if (str_starts_with($clave, $comienzo)) {
                return true;
            }
        }

        return false;
    }

    public function porProbabilidad(float $p): Nivel
    {
        $n = $this->config['niveles'];

        return match (true) {
            $p >= $n['alta'] - self::E => Nivel::Alta,
            $p >= $n['media_alta'] - self::E => Nivel::MediaAlta,
            $p >= $n['media'] - self::E => Nivel::Media,
            default => Nivel::Baja,
        };
    }

    // Cada señal comparada con la probabilidad del modelo; con muestra chica la lectura queda en null
    private function leer(float $p, array $senales): array
    {
        $leidas = [];

        foreach ($senales as $clave => $f) {
            $lectura = null;

            if ($f['partidos'] >= $this->config['muestra_minima'][$clave]) {
                $frecuencia = $f['pasaron'] / $f['partidos'];
                $lectura = match (true) {
                    $frecuencia >= $p - $this->config['a_favor'] - self::E => 'favor',
                    $frecuencia <= $p - $this->config['en_contra'] + self::E => 'contra',
                    default => 'neutral',
                };
            }

            $leidas[$clave] = [$f['pasaron'], $f['partidos'], $lectura];
        }

        return $leidas;
    }

    // El orden de las reglas importa. Pública para la medición de la Fase 4 (examen:senales)
    public static function porSenales(array $lecturas): Nivel
    {
        $cuentan = array_filter($lecturas);
        $veces = array_count_values($cuentan) + ['favor' => 0, 'contra' => 0];

        return match (true) {
            // Sin ninguna señal con muestra suficiente no se confirma una Alta
            $cuentan === [] => Nivel::MediaAlta,
            $veces['contra'] === 0 => Nivel::Alta,
            count($cuentan) < $veces['favor'] * 2 => Nivel::MediaAlta,
            $veces['contra'] > $veces['favor'] => Nivel::Baja,
            default => Nivel::Media,
        };
    }
}
