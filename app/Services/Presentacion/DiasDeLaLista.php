<?php

namespace App\Services\Presentacion;

use App\Models\Fixture;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// Días de la lista de partidos: cada día es un bloque que se abre y se cierra. Arma el encabezado ("Hoy · sábado 5 dic"),
// el chip de la barra ("Hoy", "Lun 7"), los conteos y qué días vienen abiertos. Solo presentación.
final class DiasDeLaLista
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    private const MESES = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    // Partidos agrupados por día en hora de El Salvador: ['2026-12-05' => partidos, ...], en orden de fecha
    public static function agrupar(Collection $partidos): Collection
    {
        return $partidos->groupBy(fn (Fixture $f) => $f->kickoff_at->local()->toDateString())->sortKeys();
    }

    // Un renglón por día: fecha, etiqueta, chip, conteos y si viene abierto.
    // $conAlta: ids de los partidos con alguna opción Alta de Bet365 en su tarjeta (con los filtros de ahora).
    public static function de(Collection $porDia, array $conAlta, ?Carbon $ahora = null): array
    {
        $ahora ??= now();
        $hoy = $ahora->copy()->local()->toDateString();
        $manana = $ahora->copy()->local()->addDay()->toDateString();
        $alta = array_flip($conAlta);
        $dias = [];

        foreach ($porDia as $fecha => $partidos) {
            $dia = Carbon::parse($fecha, config('app.display_timezone'));
            $nombre = self::DIAS[$dia->dayOfWeek];
            $corta = "{$dia->day} ".self::MESES[$dia->month];
            $conteos = [
                'partidos' => $partidos->count(),
                'alta' => $partidos->filter(fn (Fixture $f) => isset($alta[$f->id]))->count(),
                'terminados' => $partidos->filter(fn (Fixture $f) => $f->textoFinal() !== null)->count(),
            ];

            $dias[] = [
                'fecha' => $fecha,
                'etiqueta' => match ($fecha) {
                    $hoy => "Hoy · {$nombre} {$corta}",
                    $manana => "Mañana · {$nombre} {$corta}",
                    default => ucfirst($nombre)." {$corta}",
                },
                'chip' => match ($fecha) {
                    $hoy => 'Hoy',
                    $manana => 'Mañana',
                    default => ucfirst(mb_substr($nombre, 0, 3))." {$dia->day}",
                },
                ...$conteos,
                'conteo' => self::conteo($conteos),
                'porJugar' => $partidos->contains(fn (Fixture $f) => $f->textoFinal() === null && $f->kickoff_at->gt($ahora)),
                'todosTerminados' => $conteos['terminados'] === $conteos['partidos'],
            ];
        }

        return self::abiertos($dias, $hoy);
    }

    // "14 partidos · 9 Alta · 8 terminados" (sin terminados, esa parte no sale)
    public static function conteo(array $c): string
    {
        $texto = $c['partidos'].($c['partidos'] === 1 ? ' partido' : ' partidos')." · {$c['alta']} Alta";

        return $c['terminados'] > 0 ? $texto." · {$c['terminados']} ".($c['terminados'] === 1 ? 'terminado' : 'terminados') : $texto;
    }

    // Hoy abierto y los demás cerrados. Si todos los de hoy ya terminaron (o hoy no hay), también el siguiente día con
    // partidos por jugar. Los días pasados, cerrados.
    private static function abiertos(array $dias, string $hoy): array
    {
        $deHoy = collect($dias)->firstWhere('fecha', $hoy);
        $siguiente = ! $deHoy || $deHoy['todosTerminados']
            ? collect($dias)->first(fn ($d) => $d['fecha'] > $hoy && $d['porJugar'])
            : null;

        return array_map(function (array $d) use ($hoy, $siguiente) {
            unset($d['porJugar'], $d['todosTerminados']);
            $d['abierto'] = $d['fecha'] === $hoy || $d['fecha'] === ($siguiente['fecha'] ?? null);

            return $d;
        }, $dias);
    }
}
