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
    // medir de la Fase 4 (pasos 5 y 10). PracticaAutomatica: el "apostador fantasma" de la Fase 5 (paso 6). Todas fuera
    // de app/Futbol (agregadas a propósito)
    expect($conCuotas)->toBe(['ComparacionConBet365.php', 'CuotasDeReferencia.php', 'ImportadorDeTemporada.php', 'OddsReference.php',
        'PracticaAutomatica.php', 'SimulacionDeGanancia.php']);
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

// Fase 5: las cuotas que el usuario anota en sus apuestas solo sirven para medir la ganancia
it('el motor no llega a las apuestas ni a sus cuotas', function () {
    $apuestas = '/\\bbets\\b|bet_selections|bet_settings|bet_legs|\\bBet\\b|BetSelection|BetSetting|BetLeg/';

    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        expect($archivo->getContents())->not->toMatch($apuestas);
    }

    // Los modelos que usa el motor tampoco (User sí: cada usuario tiene sus apuestas)
    foreach (File::allFiles(app_path('Models')) as $archivo) {
        if (! in_array($archivo->getFilename(), ['Bet.php', 'BetLeg.php', 'BetSelection.php', 'BetSetting.php', 'User.php'], true)) {
            expect($archivo->getContents())->not->toMatch($apuestas);
        }
    }
});

it('solo una lista cerrada de clases toca las apuestas, y ninguna junta la cuota con la probabilidad', function () {
    $tocan = collect(File::allFiles(app_path()))
        ->filter(fn ($archivo) => $archivo->getExtension() === 'php'
            && preg_match('/\\bbets\\b|bet_selections|bet_legs|\\bBet\\b|BetSelection|BetLeg/', $archivo->getContents()));

    // Se agrega a propósito cada clase nueva de la Fase 5 que lea o guarde apuestas
    expect($tocan->map(fn ($archivo) => $archivo->getFilename())->sort()->values()->all())
        ->toBe(['AjustesDeApuestas.php', 'AnotadorDeApuestas.php', 'ApuestasController.php', 'Bet.php', 'BetLeg.php', 'BetSelection.php',
            // Crear apuesta (patas con varias condiciones, 2026-12-06)
            'CrearApuestaController.php',
            'EstadisticasDeApuestas.php', 'FoldController.php', 'LimitesDePerdida.php', 'LiquidadorDeApuestas.php',
            // Modo prueba: prueba:quitar solo cuenta y borra las apuestas de los usuarios de prueba (no lee la cuota)
            'PruebaQuitar.php',
            // Fase 6A: el aviso de resultados por Telegram (solo lee el resultado, nunca la cuota)
            'ResultadosDeApuestas.php', 'User.php']);

    // Nada de "valor" ni "ventaja" por la cuota: ninguna línea usa la cuota y la probabilidad juntas
    foreach ($tocan as $archivo) {
        foreach (explode("\n", $archivo->getContents()) as $n => $linea) {
            expect(preg_match('/\\bodds?\\b.*probab|probab.*\\bodds?\\b|cuota.*probab|probab.*cuota/i', $linea))
                ->toBe(0, $archivo->getFilename().':'.($n + 1));
        }
    }
});

// Fase 5, paso 6: la práctica automática elige solo con el sistema y la cuota solo mide la ganancia
it('la práctica automática no la usa el motor, solo escribe en su tabla y no junta la cuota con la probabilidad', function () {
    $clases = ['PracticaAutomatica', 'ReglasDelFantasma', 'ResumenDePracticaAutomatica', 'AvanceHaciaDineroReal'];

    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        expect($archivo->getContents())->not->toMatch('/PracticaAutomatica|practica_automatica/');
    }

    // Quién la usa (agregados a propósito)
    $usan = fn (string $clase) => collect(File::allFiles(app_path()))
        ->filter(fn ($archivo) => ! in_array($archivo->getFilename(), ["{$clase}.php", 'ResumenDePracticaAutomatica.php'], true)
            && preg_match("/\\b{$clase}\\b/", $archivo->getContents()))
        ->map(fn ($archivo) => $archivo->getFilename())->sort()->values()->all();
    expect($usan('PracticaAutomatica'))->toBe(['PracticaAutomaticaCommand.php'])
        // Paso 7: el avance hacia dinero_real y las estadísticas leen el resumen del fantasma (agregados a propósito)
        ->and($usan('ResumenDePracticaAutomatica'))->toBe(['AvanceHaciaDineroReal.php', 'EstadisticasController.php', 'EstadisticasDeApuestas.php',
            'PracticaAutomaticaCommand.php', 'PracticaAutomaticaController.php']);

    // No toca las apuestas de los usuarios ni las tablas del examen; el resumen solo lee
    foreach ($clases as $clase) {
        $codigo = File::get(app_path("Evaluacion/{$clase}.php"));
        expect($codigo)->not->toMatch('/\\bbets\\b|bet_selections|\\bBet\\b|BetSelection|examen_/');

        foreach (explode("\n", $codigo) as $n => $linea) {
            expect(preg_match('/\\bodds?\\b.*probab|probab.*\\bodds?\\b|cuota.*probab|probab.*cuota/i', $linea))->toBe(0, "{$clase}:".($n + 1));
        }
    }

    // El resumen y el avance solo leen, y no leen cuotas: solo la ganancia ya calculada
    foreach (['ResumenDePracticaAutomatica', 'AvanceHaciaDineroReal'] as $clase) {
        expect(File::get(app_path("Evaluacion/{$clase}.php")))->not->toMatch('/\\b(INSERT|UPDATE|DELETE)\\b|->(insert|update|upsert|delete|save|create)\\(|odds_reference|OddsReference/i');
    }

    // Lo que elige el fantasma y lo que mide el avance sale de los pronósticos en vivo y de sus reglas, que no leen cuotas
    foreach (['Services/Historial/PronosticosEnVivo.php', 'Services/Historial/PronosticoVigente.php', 'Evaluacion/ReglasDelFantasma.php'] as $archivo) {
        expect(File::get(app_path($archivo)))->not->toMatch('/\bodds?\b|odds_reference|OddsReference|cuota/i');
    }
});

// Cierre de la Fase 5: todas las clases y vistas de la fase, revisadas a propósito. Ninguna línea junta la cuota con
// la probabilidad (nada de "valor" ni "ventaja"), y una clase nueva en app/Apuestas o app/Evaluacion obliga a revisarla.
it('cubre todas las clases y vistas de la Fase 5', function () {
    $fase5 = [
        'Apuestas/AjustesDeApuestas.php', 'Apuestas/AnotadorDeApuestas.php', 'Apuestas/EstadisticasDeApuestas.php',
        'Apuestas/FoldEnArmado.php', 'Apuestas/LimitesDePerdida.php', 'Apuestas/LineaLibre.php', 'Apuestas/LiquidadorDeApuestas.php',
        'Apuestas/OpcionesParaAnotar.php',
        'Console/Commands/LiquidarApuestas.php', 'Console/Commands/PracticaAutomaticaCommand.php',
        'Evaluacion/AvanceHaciaDineroReal.php', 'Evaluacion/PracticaAutomatica.php', 'Evaluacion/ReglasDelFantasma.php',
        'Evaluacion/ResumenDePracticaAutomatica.php', 'Http/Controllers/AjustesDeApuestasController.php', 'Http/Controllers/ApuestasController.php',
        'Http/Controllers/CrearApuestaController.php', 'Http/Controllers/EstadisticasController.php', 'Http/Controllers/FoldController.php',
        'Http/Controllers/PracticaAutomaticaController.php',
        'Models/Bet.php', 'Models/BetLeg.php', 'Models/BetSelection.php', 'Models/BetSetting.php',
        'Services/Historial/PronosticosEnVivo.php',
    ];

    $carpeta = fn (string $c) => collect(File::files(app_path($c)))->map(fn ($a) => "{$c}/".$a->getFilename())->sort()->values()->all();
    expect($carpeta('Apuestas'))->toBe(array_values(array_filter($fase5, fn ($f) => str_starts_with($f, 'Apuestas/'))))
        // Las dos de la Fase 4 (vara de medir con Bet365) tienen sus propias pruebas arriba
        ->and($carpeta('Evaluacion'))->toBe(['Evaluacion/AvanceHaciaDineroReal.php', 'Evaluacion/ComparacionConBet365.php',
            'Evaluacion/PracticaAutomatica.php', 'Evaluacion/ReglasDelFantasma.php', 'Evaluacion/ResumenDePracticaAutomatica.php',
            'Evaluacion/SimulacionDeGanancia.php']);

    $archivos = array_merge(
        array_map(fn ($f) => app_path($f), $fase5),
        array_map(fn ($a) => $a->getPathname(), File::files(resource_path('views/apuestas'))),
    );

    foreach ($archivos as $archivo) {
        expect($archivo)->toBeFile();

        foreach (explode("\n", File::get($archivo)) as $n => $linea) {
            expect(preg_match('/\bodds?\b.*probab|probab.*\bodds?\b|cuota.*probab|probab.*cuota/i', $linea))
                ->toBe(0, basename($archivo).':'.($n + 1));
        }
    }

    // El motor de cálculo no llega a nada de la fase
    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        expect($archivo->getContents())->not->toMatch('/App\\\\Apuestas|App\\\\Evaluacion|PronosticosEnVivo|practica_automatica/');
    }
});

// Crear apuesta: la probabilidad de una línea libre sale solo de los esperados guardados y las fórmulas del modelo
it('las líneas libres de Crear apuesta no leen cuotas', function () {
    foreach (['Apuestas/LineaLibre.php', 'Services/Presentacion/RangoDeLineas.php'] as $archivo) {
        expect(File::get(app_path($archivo)))->not->toMatch('/\bodds?\b|odds_reference|OddsReference|cuota|\bBet\b|bet_/i');
    }

    // La página arma su tabla con LineaLibre::tabla (esperados y probabilidades), nunca con la cuota de la pata
    $vista = File::get(resource_path('views/apuestas/crear.blade.php'));
    expect($vista)->toContain("'tabla' => \$tabla")->not->toMatch('/CuotasDeReferencia|odds_reference/');
});

// Fase 6A: los avisos de Telegram nunca muestran cuotas y no las pueden leer
it('los avisos de Telegram no leen ni muestran cuotas', function () {
    $archivos = array_merge(
        array_map(fn ($a) => $a->getPathname(), File::files(app_path('Telegram'))),
        array_map(fn ($c) => app_path("Console/Commands/{$c}.php"), ['TelegramVincular', 'TelegramProbar', 'TelegramResumen']),
    );
    expect(collect(File::files(app_path('Telegram')))->map->getFilename()->sort()->values()->all())
        ->toBe(['Avisos.php', 'ClienteTelegram.php', 'FallosDelSistema.php', 'ResultadosDeApuestas.php', 'ResumenDelDia.php']);

    foreach ($archivos as $archivo) {
        expect(File::get($archivo))->not->toMatch('/OddsReference|odds_reference|CuotasDeReferencia|->odd\b|[\'"]odd[\'"]|\bprofit\b|\bstake\b|cuota|\bodds?\b/i', basename($archivo));
    }

    // El motor no llega a Telegram
    foreach (File::allFiles(app_path('Futbol')) as $archivo) {
        expect($archivo->getContents())->not->toMatch('/App\\\\Telegram/');
    }
});
