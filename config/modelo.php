<?php

// Parámetros del modelo de goles. Se ajustan solo con las temporadas de estudio: php artisan modelo:calibrar
return [

    // Temporadas con las que se ajustan los parámetros
    'estudio' => [2022, 2023],

    // Desde esta fecha empiezan los exámenes (2024/25 y 2025/26): el calibrador nunca lee partidos posteriores
    'examenes_desde' => '2024-07-01',

    // Calibrados el 2026-12-02 con 2022/23 y 2023/24 (LaLiga y Premier, 1520 partidos).
    // El refuerzo de los últimos 5 empeoraba el pronóstico con cualquier valor probado (×1.25 a ×3).
    'parametros' => [
        // Días para que un partido valga la mitad
        'vida_media' => 240,
        // Cuántas veces más pesan los últimos partidos de cada equipo
        'refuerzo' => 1.0,
        // Cuántos partidos cuentan como "últimos"
        'recientes' => 5,
        // Partidos imaginarios de nivel promedio que se suman a cada equipo
        'acercar' => 12.0,
        // Cuánto peor que el promedio se supone a un equipo recién ascendido
        'ascendido' => 0.2,
        // Corrección Dixon-Coles
        'rho' => 0.01,
    ],

    // Córners, tarjetas y remates: mismo modelo de fuerza, con su propia calibración.
    // 'dispersion': variación extra (null = Poisson; más bajo = más variación).
    // Calibrados el 2026-12-02 con 2022/23 y 2023/24 (LaLiga y Premier).
    'conteos' => [
        'corners' => ['vida_media' => 240, 'acercar' => 40.0, 'ascendido' => 0.2, 'dispersion' => 10.0],
        'tarjetas' => ['vida_media' => 120, 'acercar' => 40.0, 'ascendido' => 0.0, 'dispersion' => null],
        'remates' => ['vida_media' => 120, 'acercar' => 40.0, 'ascendido' => 0.2, 'dispersion' => 20.0],
        'remates_a_puerta' => ['vida_media' => 240, 'acercar' => 40.0, 'ascendido' => 0.2, 'dispersion' => 30.0],
    ],

    // Partidos imaginarios de árbitro promedio (0 = no usar el árbitro).
    // Calibrado solo con la Premier (los CSV de LaLiga no traen árbitro): mejora muy poco.
    'arbitro_acercar' => 80.0,

    // Mínimo de partidos con el dato por equipo; con menos se muestra "sin datos"
    'minimo_partidos' => 5,

    // Goleador: jugadores con al menos estos partidos jugados en la temporada (con menos, el promedio engaña).
    // 'acercar': partidos imaginarios hacia su ritmo en todos los partidos del equipo.
    // Elegido a mano (no hay goleadores de temporadas pasadas): revisar con el historial de 2026/27.
    'goleador' => ['minimo_partidos' => 3, 'acercar' => 5.0, 'mostrar' => 5],

    // Líneas que se muestran
    'lineas' => [
        'corners' => ['total' => [8.5, 9.5, 10.5, 11.5], 'equipo' => [3.5, 4.5, 5.5]],
        'tarjetas' => ['total' => [3.5, 4.5, 5.5], 'equipo' => [0.5, 1.5, 2.5]],
        'remates' => ['total' => [20.5, 22.5, 24.5], 'equipo' => [9.5, 11.5, 13.5]],
        'remates_a_puerta' => ['total' => [6.5, 7.5, 8.5], 'equipo' => [2.5, 3.5, 4.5]],
    ],

];
