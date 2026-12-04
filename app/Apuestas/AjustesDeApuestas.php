<?php

namespace App\Apuestas;

use App\Models\Bet;
use App\Models\BetSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

// Ajustes de apuestas de cada usuario y cuándo empieza a valer cada cambio.
// Lo que baja el riesgo vale desde hoy; lo que lo sube (unidad más grande, límite más alto, fold más largo), desde el
// lunes siguiente. La unidad de práctica no puede subir si el mes va en pérdida. La banca real vale desde hoy: solo
// sirve para marcar las apuestas reales que pasan la unidad.
final class AjustesDeApuestas
{
    public const CAMPOS = ['bankroll', 'real_bankroll', 'stake_percent', 'daily_limit', 'weekly_limit', 'fold_max'];

    // Fecha de hoy en El Salvador ('AAAA-MM-DD')
    public static function hoy(): string
    {
        return now(config('app.display_timezone'))->toDateString();
    }

    // Primer lunes después de hoy (si hoy es lunes, el de la semana que viene)
    public static function proximoLunes(): string
    {
        return now(config('app.display_timezone'))->next(Carbon::MONDAY)->toDateString();
    }

    // Los que valen en un día (hoy si no se dice); null si el usuario aún no los guardó
    public function vigentes(User $usuario, ?string $dia = null): ?BetSetting
    {
        return $usuario->betSettings()->where('valid_from', '<=', $dia ?? self::hoy())->orderByDesc('valid_from')->first();
    }

    // Cambios guardados que empiezan a valer más adelante
    public function pendientes(User $usuario): ?BetSetting
    {
        return $usuario->betSettings()->where('valid_from', '>', self::hoy())->orderBy('valid_from')->first();
    }

    // Valor de 1 unidad de práctica (o real) con unos ajustes
    public static function unidad(BetSetting|array $ajustes, bool $real = false): ?float
    {
        $a = $ajustes instanceof BetSetting ? $ajustes->only(self::CAMPOS) : $ajustes;
        $banca = $real ? $a['real_bankroll'] : $a['bankroll'];

        return $banca === null ? null : round($banca * $a['stake_percent'] / 100, 2);
    }

    // ¿Las apuestas de práctica liquidadas este mes (hora de El Salvador) van en pérdida?
    public function mesEnPerdida(User $usuario): bool
    {
        $inicio = now(config('app.display_timezone'))->startOfMonth()->utc();

        return (float) Bet::de($usuario)->where('mode', Bet::PRACTICA)->whereNotNull('settled_at')
            ->where('settled_at', '>=', $inicio)->sum('profit') < 0;
    }

    // Guarda lo que pide el usuario. Devuelve ['hoy' => [campos que cambian desde hoy], 'lunes' => [campos que cambian
    // el lunes], 'desde' => fecha del lunes]. Si la unidad sube con el mes en pérdida, no guarda nada.
    public function guardar(User $usuario, array $pedidos): array
    {
        $pedidos = self::normalizar($pedidos);
        $hoy = self::hoy();
        $lunes = self::proximoLunes();
        $actual = $this->vigentes($usuario);

        // La primera vez todo vale desde hoy
        if (! $actual) {
            $usuario->betSettings()->where('valid_from', '>', $hoy)->delete();
            $usuario->betSettings()->create(['valid_from' => $hoy, ...$pedidos]);

            return ['hoy' => self::CAMPOS, 'lunes' => [], 'desde' => $lunes];
        }

        $base = self::normalizar($actual->only(self::CAMPOS));
        $ahora = $base;
        $ahora['real_bankroll'] = $pedidos['real_bankroll'];

        // Unidad de práctica: banca y porcentaje van juntos
        if (self::unidad($pedidos) <= self::unidad($base)) {
            [$ahora['bankroll'], $ahora['stake_percent']] = [$pedidos['bankroll'], $pedidos['stake_percent']];
        } elseif ($this->mesEnPerdida($usuario)) {
            throw ValidationException::withMessages([
                'stake_percent' => 'Este mes vas en pérdida: no se puede subir la unidad (banca o porcentaje) hasta el mes que viene.',
            ]);
        }

        foreach (['daily_limit', 'weekly_limit', 'fold_max'] as $campo) {
            if ($pedidos[$campo] <= $base[$campo]) {
                $ahora[$campo] = $pedidos[$campo];
            }
        }

        if ($ahora !== $base) {
            $usuario->betSettings()->updateOrCreate(['valid_from' => $hoy], $ahora);
        }

        // Lo que sube el riesgo espera al lunes; si ya no queda nada pendiente, se borra lo que esperaba
        $usuario->betSettings()->where('valid_from', '>', $hoy)->delete();

        if ($pedidos !== $ahora) {
            $usuario->betSettings()->create(['valid_from' => $lunes, ...$pedidos]);
        }

        return [
            'hoy' => array_keys(array_diff_assoc($ahora, $base)),
            'lunes' => array_keys(array_diff_assoc($pedidos, $ahora)),
            'desde' => $lunes,
        ];
    }

    // Mismos tipos y redondeo, para comparar sin errores de decimales
    private static function normalizar(array $a): array
    {
        return [
            'bankroll' => round((float) $a['bankroll'], 2),
            'real_bankroll' => ($a['real_bankroll'] ?? null) === null || $a['real_bankroll'] === '' ? null : round((float) $a['real_bankroll'], 2),
            'stake_percent' => round((float) $a['stake_percent'], 2),
            'daily_limit' => round((float) $a['daily_limit'], 2),
            'weekly_limit' => round((float) $a['weekly_limit'], 2),
            'fold_max' => (int) $a['fold_max'],
        ];
    }
}
