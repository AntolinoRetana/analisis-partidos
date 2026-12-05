<?php

namespace App\Services\Presentacion;

use App\Futbol\Confianza\Nivel;
use Illuminate\Support\Carbon;

// Cuentas sencillas para la parte de arriba de /historial: cuántas opciones, cuántas acertó, % real contra % esperado.
// Solo presentación: recibe las filas ya corregidas de LectorDelHistorial (PronosticoVigente y el candado de fuera de
// tiempo) y no cambia cómo se cuentan. El margen de error y el Brier siguen en "Más detalles".
final class ResumenDelHistorial
{
    // Inicio del periodo en UTC: '7' o '30' días hacia atrás, o 'temporada' (desde el 1 de julio, hora de El Salvador)
    public static function desde(string $periodo, Carbon $ahora): Carbon
    {
        $dias = config("presentacion.historial.periodos.{$periodo}");
        $local = $ahora->copy()->setTimezone(config('app.display_timezone'));

        if ($dias) {
            return $local->subDays($dias)->startOfDay()->utc();
        }

        return Carbon::create($local->month >= 7 ? $local->year : $local->year - 1, 7, 1, 0, 0, 0, config('app.display_timezone'))->utc();
    }

    // Las filas del periodo y con nivel desde $minimo (Baja = todos; las que no tienen nivel no entran)
    public static function filtrar(array $filas, Carbon $desde, Nivel $minimo): array
    {
        return array_values(array_filter($filas, fn ($f) => $f['nivel'] !== null
            && Nivel::from($f['nivel'])->orden() >= $minimo->orden()
            && Carbon::parse($f['inicio'], 'UTC')->gte($desde)));
    }

    // ['opciones', 'acerto', 'real', 'esperado', 'diferencia' (puntos, real − esperado, 1 decimal), 'estado'] o null.
    // estado: 'bien' (igual o arriba), 'abajo' (hasta 5 puntos abajo), 'muy_abajo' o 'pocos' (menos de 30 opciones)
    public static function aciertos(array $filas): ?array
    {
        $n = count($filas);

        if ($n === 0) {
            return null;
        }

        $acerto = array_sum(array_column($filas, 'paso'));
        $real = $acerto / $n;
        $esperado = array_sum(array_column($filas, 'p')) / $n;
        $diferencia = round(100 * $real, 1) - round(100 * $esperado, 1);

        return ['opciones' => $n, 'acerto' => $acerto, 'real' => $real, 'esperado' => $esperado, 'diferencia' => $diferencia,
            'estado' => match (true) {
                $n < config('presentacion.historial.pocas_opciones') => 'pocos',
                $diferencia >= -1e-9 => 'bien',
                $diferencia >= -100 * config('presentacion.historial.abajo') - 1e-9 => 'abajo',
                default => 'muy_abajo',
            }];
    }

    // [valor del nivel => aciertos], de Alta a Baja, solo los niveles que tienen opciones
    public static function porNivel(array $filas): array
    {
        $salida = [];

        foreach (array_reverse(Nivel::cases()) as $nivel) {
            if ($a = self::aciertos(array_filter($filas, fn ($f) => $f['nivel'] === $nivel->value))) {
                $salida[$nivel->value] = $a;
            }
        }

        return $salida;
    }

    // [nombre como en Bet365 => aciertos], de más a menos opciones
    public static function porMercado(array $filas): array
    {
        $grupos = [];

        foreach ($filas as $f) {
            if ($tipo = TiposDeMercado::de($f['mercado'])) {
                $grupos[TiposDeMercado::EN_PANTALLA[$tipo]][] = $f;
            }
        }

        $salida = array_map(self::aciertos(...), $grupos);
        uasort($salida, fn ($a, $b) => $b['opciones'] <=> $a['opciones']);

        return $salida;
    }
}
