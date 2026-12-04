<?php

namespace App\Console\Commands;

use App\Futbol\Calibracion\MedidasDeConfianza;
use App\Futbol\Conteos\MercadosDeConteo;
use App\Services\Historial\LectorDelHistorial;
use App\Services\Historial\TablasDelHistorial;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Fase 4, paso 11: lo que el modelo usa o muestra pero no se pudo examinar con 2024/25 y 2025/26.
// Mide con el historial de 2026/27 (pronósticos guardados antes del inicio y ya corregidos) cuánto falta para poder
// confiar en cada cosa. Solo lee: no cambia el modelo ni los niveles. No lee cuotas.
class VigilarSinExamen extends Command
{
    protected $signature = 'historial:vigilar';

    protected $description = 'Lo que no se pudo examinar: cómo va con el historial de 2026/27 y cuánto falta (no cambia nada)';

    // Metas antes de confiar. "Dijo contra pasó" a ±3 puntos con 2 errores estándar pide ~1,000 opciones
    // (4 × p × (1 − p) / 0.03², con p entre 0.3 y 0.7, más algo por las opciones de un mismo partido).
    // Las comparaciones de Brier piden tantos partidos como un examen de una liga grande (~360-760).
    public const METAS = [
        'goleador' => ['opciones' => 1000, 'desde_35' => 300],
        'doblete' => ['opciones' => 1000],
        'bajas' => ['partidos' => 100],
        'arbitro' => ['partidos' => 360],
        'copas' => ['partidos' => 300, 'opciones' => 1000],
        'xg' => ['partidos' => 760],
    ];

    private array $filas;

    public function handle(LectorDelHistorial $lector): int
    {
        $this->filas = $lector->filas();
        $tablas = TablasDelHistorial::desdeConfig();
        $partidos = count(array_unique(array_column($this->filas, 'partido')));

        $this->info(sprintf('Historial corregido: %s opciones de %s partidos (última versión de cada partido).',
            number_format(count($this->filas)), number_format($partidos)));
        $this->line('Meta = cuánto hace falta antes de confiar. "Dijo contra pasó": pasó − dijo ± 2 errores estándar agrupando por partido.');

        $this->goleador($tablas);
        $this->bajas($tablas);
        $this->arbitro($tablas);
        $this->copas($tablas);
        $this->xg();
        $this->sinDatos();

        return self::SUCCESS;
    }

    // Goleador ("sí marca") y doblete: todas las opciones, por franjas de probabilidad
    private function goleador(TablasDelHistorial $tablas): void
    {
        $tabla = [];

        foreach (['goleador' => 'Goleador (sí marca)', 'doblete' => 'Doblete'] as $mercado => $nombre) {
            $suyas = array_values(array_filter($this->filas, fn ($f) => str_starts_with($f['mercado'], "{$mercado}_")));
            $franjas = $mercado === 'goleador'
                ? ['menos de 20 %' => [0, 0.2], '20-35 %' => [0.2, 0.35], '35-50 %' => [0.35, 0.5], '50 % o más' => [0.5, 1.01]]
                : ['menos de 5 %' => [0, 0.05], '5-10 %' => [0.05, 0.1], '10 % o más' => [0.1, 1.01]];

            $tabla[] = [$nombre, 'TODAS', $this->calibracion($tablas, $suyas), $this->meta(count($suyas), self::METAS[$mercado]['opciones'], 'opciones')];

            foreach ($franjas as $franja => [$desde, $hasta]) {
                $enFranja = array_values(array_filter($suyas, fn ($f) => $f['p'] >= $desde && $f['p'] < $hasta));
                $meta = $mercado === 'goleador' && $desde >= 0.35 ? self::METAS['goleador']['desde_35'] : null;
                $tabla[] = ['', $franja, $this->calibracion($tablas, $enFranja), $meta ? $this->meta(count($enFranja), $meta, 'opciones', '35 % o más juntas') : ''];
            }
        }

        $this->newLine();
        $this->info('=== 1. Goleador y doblete (sin tablas de goleadores de temporadas pasadas) ===');
        $this->table(['Mercado', 'Franja', 'Dijo / pasó (pasó − dijo ± margen) · opciones · partidos', 'Meta'], $tabla);
    }

    // Ajuste por bajas y revisión de bajas
    private function bajas(TablasDelHistorial $tablas): void
    {
        $ajuste = $tablas->ajustePorBajas($this->filas);
        $conBaja = $ajuste['partidos'] ?? 0;
        $revision = $tablas->porRevision($this->filas);

        $this->newLine();
        $this->info('=== 2. Ajuste por bajas y revisión de bajas (no hay lesionados de temporadas pasadas) ===');
        $this->line('Partidos con baja marcada: '.$this->meta($conBaja, self::METAS['bajas']['partidos'], 'partidos'));
        $this->line('Brier con ajuste contra sin ajuste: '.($ajuste
            ? sprintf('%.4f contra %.4f (diferencia %+.4f ± %.4f; negativo = el ajuste ayuda) en %s opciones%s', $ajuste['modelo'], $ajuste['normal'],
                $ajuste['diferencia'], $ajuste['margen'], number_format($ajuste['opciones']), $ajuste['pocos'] ? ' · pocos datos' : '')
            : 'sin datos'));

        $filas = [];

        foreach (['sin_revisar' => 'Sin revisar', 'revisadas' => 'Revisadas, sin novedades', 'con_bajas' => 'Con bajas'] as $clave => $nombre) {
            $filas[] = [$nombre, $this->texto($revision[$clave] ?? null)];
        }

        $this->table(['Revisión (opciones Media o más)', 'Dijo / pasó (pasó − dijo ± margen) · opciones · partidos'], $filas);
    }

    // Árbitro en el día a día: tarjetas con el árbitro contra las mismas sin él (recalculadas con su factor guardado)
    private function arbitro(TablasDelHistorial $tablas): void
    {
        $tarjetas = array_values(array_filter($this->filas, fn ($f) => str_starts_with($f['mercado'], 'tarjetas_')));
        $detalles = DB::table('predictions')->whereIn('id', array_unique(array_column($tarjetas, 'prediccion')))
            ->pluck('details', 'id')->map(fn ($d) => json_decode($d, true)['conteos']['tarjetas'] ?? null);
        $conArbitro = $sinArbitro = $pares = [];
        $mercados = [];

        foreach ($tarjetas as $f) {
            $t = $detalles[$f['prediccion']] ?? null;

            if (! $t || ($t['partidos_arbitro'] ?? 0) === 0 || ($t['factor_arbitro'] ?? 1.0) == 1.0) {
                $sinArbitro[] = $f;

                continue;
            }

            $conArbitro[] = $f;
            // Hasta la 2.6 el árbitro entraba en las medias guardadas: se le quita su factor. Desde la 2.6.1 no entra
            // (solo información): se le pone, para saber qué habría pasado con él.
            $aplicado = $t['arbitro_aplicado'] ?? true;
            $cambio = $aplicado ? 1 / $t['factor_arbitro'] : $t['factor_arbitro'];
            $m = $mercados[$f['prediccion']] ??= (new MercadosDeConteo($t['local'] * $cambio, $t['visita'] * $cambio,
                config('modelo.conteos.tarjetas.dispersion')))->todos(config('modelo.lineas.tarjetas'));
            $q = self::probabilidadDeTarjetas($m, $f['mercado'], $f['opcion']);

            if ($q !== null) {
                $pares[] = $f + ($aplicado ? ['con' => $f['p'], 'sin' => $q] : ['con' => $q, 'sin' => $f['p']]);
            }
        }

        $partidos = count(array_unique(array_column($conArbitro, 'partido')));
        $this->newLine();
        $this->info('=== 3. Árbitro en el día a día (en el examen solo la Premier tenía árbitro, y no mejoró) ===');
        $this->line('Desde la versión 2.6.1 el árbitro no cambia las tarjetas (solo información): aquí se mide qué habría pasado con él.');
        $this->line('Partidos con árbitro conocido (y con historial): '.$this->meta($partidos, self::METAS['arbitro']['partidos'], 'partidos'));

        if ($pares) {
            [$media, $error] = MedidasDeConfianza::mediaPorPartido($pares, fn ($f) => ($f['sin'] - $f['paso']) ** 2 - ($f['con'] - $f['paso']) ** 2);
            $this->line(sprintf('Brier de tarjetas sin árbitro − con árbitro: %+.4f ± %.4f (positivo = el árbitro ayuda) en %s opciones%s.',
                $media, 2 * $error, number_format(count($pares)), self::pocos($pares) ? ' · pocos datos' : ''));
        }

        $this->table(['Tarjetas, opciones de 65 % o más', 'Dijo / pasó (pasó − dijo ± margen) · opciones · partidos'], [
            ['Con árbitro conocido', $this->texto($tablas->grupo(array_values(array_filter($conArbitro, fn ($f) => $f['p'] >= 0.65))))],
            ['Sin árbitro conocido', $this->texto($tablas->grupo(array_values(array_filter($sinArbitro, fn ($f) => $f['p'] >= 0.65))))],
        ]);
    }

    // Copas con el modelo cruzado (no hay copas de 2025/26 con el plan gratis)
    private function copas(TablasDelHistorial $tablas): void
    {
        $cruzados = DB::table('predictions')->where('model', 'cruzado')->pluck('id')->flip();
        $copas = array_values(array_filter($this->filas, fn ($f) => isset($cruzados[$f['prediccion']])));
        $media = array_values(array_filter($copas, fn ($f) => in_array($f['nivel'], ['alta', 'media_alta', 'media'], true)));
        $partidos = count(array_unique(array_column($copas, 'partido')));
        $normal = $tablas->brierContraLoNormal($copas);
        $total = end($normal) ?: null;

        $this->newLine();
        $this->info('=== 4. Copas con el modelo cruzado (examinado solo con 2024/25) ===');
        $this->line('Partidos de copa: '.$this->meta($partidos, self::METAS['copas']['partidos'], 'partidos')
            .' · opciones Media: '.$this->meta(count($media), self::METAS['copas']['opciones'], 'opciones'));
        $this->line('Opciones Media (55 % o más): '.$this->texto($tablas->grupo($media)));
        $this->line('Brier contra lo normal (todas): '.($total
            ? sprintf('%.4f contra %.4f (%+.4f ± %.4f; negativo = el modelo gana)%s', $total['modelo'], $total['normal'], $total['diferencia'], $total['margen'],
                $total['pocos'] ? ' · pocos datos' : '')
            : 'sin datos'));
    }

    // xG como segunda lectura: su 1X2, más de 2.5 y ambos marcan contra la lectura oficial, en los mismos partidos
    private function xg(): void
    {
        $oficiales = [];

        foreach ($this->filas as $f) {
            $clave = match (true) {
                $f['mercado'] === '1x2' => $f['opcion'],
                $f['mercado'] === 'goles' && $f['opcion'] === 'mas_2.5' => 'mas_2.5',
                $f['mercado'] === 'ambos_marcan' && $f['opcion'] === 'si' => 'ambos',
                default => null,
            };

            if ($clave) {
                $oficiales[$f['prediccion']][$clave] = $f;
            }
        }

        $xg = DB::table('predictions')->whereIn('id', array_keys($oficiales))->pluck('details', 'id')
            ->map(fn ($d) => json_decode($d, true)['xg'] ?? null)->filter();
        $pares = [];

        foreach ($xg as $prediccion => $lectura) {
            foreach ($oficiales[$prediccion] as $clave => $f) {
                if (isset($lectura[$clave])) {
                    $pares[] = $f + ['q' => (float) $lectura[$clave], 'grupo' => $clave === 'mas_2.5' || $clave === 'ambos' ? $clave : '1x2'];
                }
            }
        }

        $partidos = count(array_unique(array_column($pares, 'partido')));
        $this->newLine();
        $this->info('=== 5. xG como segunda lectura (los CSV solo traen xG desde 2026/27) ===');
        $this->line('Partidos con las dos lecturas: '.$this->meta($partidos, self::METAS['xg']['partidos'], 'partidos'));
        $tabla = [];

        foreach (['1x2' => 'Ganador 1X2 (cada opción)', 'mas_2.5' => 'Más de 2.5', 'ambos' => 'Ambos marcan'] as $grupo => $nombre) {
            $suyos = array_values(array_filter($pares, fn ($f) => $f['grupo'] === $grupo));

            if ($suyos) {
                [$media, $error] = MedidasDeConfianza::mediaPorPartido($suyos, fn ($f) => ($f['q'] - $f['paso']) ** 2 - ($f['p'] - $f['paso']) ** 2);
                $tabla[] = [$nombre, sprintf('%+.4f ± %.4f%s', $media, 2 * $error, self::pocos($suyos) ? ' · pocos datos' : ''), number_format(count($suyos))];
            }
        }

        $this->line('Brier del xG − Brier oficial (positivo = la lectura oficial es mejor):');
        $tabla ? $this->table(['Mercado', 'Diferencia', 'Opciones'], $tabla) : $this->line('  sin datos');
    }

    // Lo que no se puede medir todavía con el historial
    private function sinDatos(): void
    {
        $this->newLine();
        $this->info('=== 6. Sin forma de medirlo todavía ===');
        $this->line('- Córners, tarjetas y remates en Liga MX, MLS, Brasil y Argentina, y en copas: el modelo dice "sin datos" (no hay estadísticas sin plan Pro).');
        $this->line('- Alineaciones y lesionados: no hay datos con el plan gratis; solo las bajas que marca el administrador (punto 2).');
        $this->line('- Ganancia en mercados sin cuota Bet365 guardada (todos salvo 1X2 y más/menos 2.5): se medirá con las cuotas que se anoten en el modo práctica (Fase 5).');
    }

    // Probabilidad de una opción de tarjetas en los mercados de MercadosDeConteo::todos (null si no se reconoce)
    public static function probabilidadDeTarjetas(array $m, string $mercado, string $opcion): ?float
    {
        if ($mercado === 'tarjetas_ambos') {
            return $opcion === 'si' ? $m['ambos_al_menos_uno'] : 1 - $m['ambos_al_menos_uno'];
        }

        if ($mercado === 'tarjetas_quien_mas') {
            return $m['quien_mas'][$opcion] ?? null;
        }

        $lado = ['tarjetas_total' => 'total_mas', 'tarjetas_local' => 'local_mas', 'tarjetas_visita' => 'visita_mas'][$mercado] ?? null;

        if (! $lado || ! preg_match('/^(mas|menos)_(.+)$/', $opcion, $x) || ! isset($m[$lado][$x[2]])) {
            return null;
        }

        return $x[1] === 'mas' ? $m[$lado][$x[2]] : 1 - $m[$lado][$x[2]];
    }

    // Menos partidos que el aviso del historial: el margen todavía no dice nada
    private static function pocos(array $filas): bool
    {
        return count(array_unique(array_column($filas, 'partido'))) < config('historial.pocos_partidos');
    }

    private function calibracion(TablasDelHistorial $tablas, array $filas): string
    {
        return $this->texto($tablas->grupo($filas));
    }

    // "dijo 31.2 / pasó 28.0 (−3.2 ± 4.1) · 512 · 60"
    private function texto(?array $g): string
    {
        return $g ? sprintf('dijo %.1f / pasó %.1f (%+.1f ± %.1f) · %s · %s%s', 100 * $g['dijo'], 100 * $g['paso'], 100 * $g['diferencia'],
            100 * $g['margen'], number_format($g['opciones']), number_format($g['partidos']), $g['pocos'] ? ' · pocos datos' : '') : 'sin datos';
    }

    // "120 de 1,000 opciones (faltan 880)"
    private function meta(int $hay, int $meta, string $que, string $de = ''): string
    {
        return sprintf('%s de %s %s%s', number_format($hay), number_format($meta), $que, $de ? " ({$de})" : '')
            .($hay >= $meta ? ' · META CUMPLIDA' : sprintf(' (faltan %s)', number_format($meta - $hay)));
    }
}
