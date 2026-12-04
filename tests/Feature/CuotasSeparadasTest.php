<?php

use Illuminate\Support\Facades\File;

// Regla de oro: el modelo nunca usa cuotas
it('no menciona las cuotas dentro del motor de cálculo', function () {
    expect(app_path('Futbol'))->toBeDirectory();

    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        if ($archivo->getExtension() === 'php') {
            expect($archivo->getContents())->not->toMatch('/OddsReference|odds_reference|CuotasDeReferencia|\bodds\b/i');
        }
    }
});

it('no deja llegar a las cuotas desde los modelos que usa el motor', function () {
    foreach (File::allFiles(app_path('Models')) as $archivo) {
        if ($archivo->getFilename() !== 'OddsReference.php') {
            expect($archivo->getContents())->not->toMatch('/OddsReference|odds_reference|CuotasDeReferencia/i');
        }
    }
});

it('solo deja tocar las cuotas al importador y a su modelo', function () {
    $conCuotas = collect(File::allFiles(app_path()))
        ->filter(fn ($archivo) => $archivo->getExtension() === 'php'
            && preg_match('/OddsReference|odds_reference/', $archivo->getContents()))
        ->map(fn ($archivo) => $archivo->getFilename())
        ->sort()->values()->all();

    // CuotasDeReferencia: para mostrarlas al final del reporte. ComparacionConBet365 y SimulacionDeGanancia: vara de
    // medir de la Fase 4 (pasos 5 y 10), fuera de app/Futbol (agregadas a propósito)
    expect($conCuotas)->toBe(['ComparacionConBet365.php', 'CuotasDeReferencia.php', 'ImportadorDeTemporada.php', 'OddsReference.php',
        'SimulacionDeGanancia.php']);
});

it('la comparación con Bet365 solo lee y el motor no la usa', function () {
    $comparacion = File::get(app_path('Evaluacion/ComparacionConBet365.php'));
    expect($comparacion)->not->toMatch('/\b(INSERT|UPDATE|DELETE)\b|->(insert|update|delete|save|create)\(/i');

    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        expect($archivo->getContents())->not->toMatch('/Evaluacion|ComparacionConBet365/');
    }

    // Solo la usa su comando de la Fase 4
    $usan = collect(File::allFiles(app_path()))
        ->filter(fn ($archivo) => $archivo->getFilename() !== 'ComparacionConBet365.php' && str_contains($archivo->getContents(), 'ComparacionConBet365'))
        ->map(fn ($archivo) => $archivo->getFilename())->values()->all();
    expect($usan)->toBe(['ExamenContraBet365.php']);
});

it('la simulación de ganancia solo lee y solo la usa su comando', function () {
    $simulacion = File::get(app_path('Evaluacion/SimulacionDeGanancia.php'));
    expect($simulacion)->not->toMatch('/\b(INSERT|UPDATE|DELETE)\b|->(insert|update|delete|save|create)\(/i');

    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        expect($archivo->getContents())->not->toMatch('/SimulacionDeGanancia/');
    }

    $usan = collect(File::allFiles(app_path()))
        ->filter(fn ($archivo) => $archivo->getFilename() !== 'SimulacionDeGanancia.php' && str_contains($archivo->getContents(), 'SimulacionDeGanancia'))
        ->map(fn ($archivo) => $archivo->getFilename())->values()->all();
    expect($usan)->toBe(['ExamenGanancia.php']);
});

it('solo el reporte usa la lectura de cuotas', function () {
    $usan = collect(File::allFiles(app_path()))
        ->filter(fn ($archivo) => $archivo->getFilename() !== 'CuotasDeReferencia.php'
            && str_contains($archivo->getContents(), 'CuotasDeReferencia'))
        ->map(fn ($archivo) => $archivo->getFilename())
        ->values()->all();

    expect($usan)->toBe(['PartidoController.php']);
});
