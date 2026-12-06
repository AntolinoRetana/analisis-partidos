<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Con la configuración en caché, las pruebas leerían las claves reales del .env
        if ($this->app->configurationIsCached()) {
            throw new RuntimeException('La configuración está en caché: corre "php artisan config:clear" antes de las pruebas.');
        }

        // Ninguna prueba sale a internet: las que necesitan HTTP usan Http::fake
        Http::preventStrayRequests();
    }
}
