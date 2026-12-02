<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Tests\TestCase;

class ZonaHorariaTest extends TestCase
{
    public function test_guarda_en_utc_y_muestra_en_hora_de_el_salvador(): void
    {
        $fecha = Carbon::parse('2026-12-03 00:00:00', 'UTC');

        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('2026-12-02 18:00', $fecha->local()->format('Y-m-d H:i'));
        // La fecha original no cambia
        $this->assertSame('UTC', $fecha->timezoneName);
    }
}
