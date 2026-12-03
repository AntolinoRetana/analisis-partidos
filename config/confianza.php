<?php

// Escala de confianza. Se revisa con las temporadas de estudio (Fase 3, paso 3).
// Cualquier cambio aquí cambia la "huella" de los pronósticos.
return [

    // Probabilidad mínima de cada nivel; por debajo de 'media' es Baja
    'niveles' => ['alta' => 0.75, 'media_alta' => 0.65, 'media' => 0.55],

    // Las señales (patrones) no bajan el nivel: en 2022/23 y 2023/24 no mejoraron el acierto ni el Brier
    // (confianza:control, 2026-12-03). Se leen, se guardan y se muestran solo como información.
    'senales_bajan' => false,

    // Señales, comparadas con la probabilidad del modelo: a favor si su frecuencia está como mucho este tanto
    // por debajo (o por encima); en contra si está este tanto o más por debajo; neutral en medio
    'a_favor' => 0.05,
    'en_contra' => 0.15,

    // Con menos partidos, la señal no cuenta
    'muestra_minima' => [
        'temporada_local' => 5,
        'temporada_visita' => 5,
        'ultimos_local' => 5,
        'ultimos_visita' => 5,
        'h2h' => 3,
    ],

    // Datos que faltan (config/modelo.php, 'faltan') que impiden la confianza Alta
    'impiden_alta' => ['pocos_partidos', 'liga_poco_fiable', 'copa_sin_calibrar'],

    // Mercados que no pasan de Media: motivo => comienzo del nombre del mercado
    'maximo_media' => [
        'corners' => 'corners_',
        'tarjetas' => 'tarjetas_',
        'goleador' => 'goleador_',
    ],

];
