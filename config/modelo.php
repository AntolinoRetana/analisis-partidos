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

];
