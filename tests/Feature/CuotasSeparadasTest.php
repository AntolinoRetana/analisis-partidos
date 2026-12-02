<?php

use Illuminate\Support\Facades\File;

// Regla de oro: el modelo nunca usa cuotas
it('no menciona las cuotas dentro del motor de cálculo', function () {
    expect(app_path('Futbol'))->toBeDirectory();

    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        if ($archivo->getExtension() === 'php') {
            expect($archivo->getContents())->not->toMatch('/OddsReference|odds_reference|\bodds\b/i');
        }
    }
});

it('no deja llegar a las cuotas desde los modelos que usa el motor', function () {
    foreach (File::allFiles(app_path('Models')) as $archivo) {
        if ($archivo->getFilename() !== 'OddsReference.php') {
            expect($archivo->getContents())->not->toMatch('/OddsReference|odds_reference/i');
        }
    }
});

it('solo deja tocar las cuotas al importador y a su modelo', function () {
    $conCuotas = collect(File::allFiles(app_path()))
        ->filter(fn ($archivo) => $archivo->getExtension() === 'php'
            && preg_match('/OddsReference|odds_reference/', $archivo->getContents()))
        ->map(fn ($archivo) => $archivo->getFilename())
        ->sort()->values()->all();

    // Para agregar la pantalla que muestra la cuota, sumarla aquí a propósito
    expect($conCuotas)->toBe(['ImportadorDeTemporada.php', 'OddsReference.php']);
});
