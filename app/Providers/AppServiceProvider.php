<?php

namespace App\Providers;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // $fecha->local() devuelve una copia en la hora que ve el usuario
        $local = function () {
            return $this->copy()->setTimezone(config('app.display_timezone'));
        };

        Carbon::macro('local', $local);
        CarbonImmutable::macro('local', $local);

        // Límites por IP para las pantallas de acceso
        $this->limitarPorIp('login', Limit::perMinute(20));
        $this->limitarPorIp('registro', Limit::perHour(10));
        $this->limitarPorIp('recuperar', Limit::perMinute(5));
    }

    private function limitarPorIp(string $nombre, Limit $limite): void
    {
        RateLimiter::for($nombre, fn (Request $request) => $limite
            ->by($request->ip())
            // Volver al formulario con el aviso en español
            ->response(fn (Request $request, array $headers) => back()
                ->withInput($request->only('name', 'email'))
                ->withErrors(['email' => trans('auth.throttle', [
                    'seconds' => $headers['Retry-After'],
                ])])));
    }
}
