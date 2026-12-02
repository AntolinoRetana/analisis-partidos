<?php

namespace App\Providers;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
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
    }
}
