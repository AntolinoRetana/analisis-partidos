<?php

// Fase 4: prueba con temporadas pasadas. Todo lo de este archivo se fijó el 2026-12-03, ANTES de correr ningún examen.
// Nada de aquí cambia una probabilidad ni entra en la huella del modelo.
return [

    // Modelo congelado: los exámenes solo corren con esta versión y esta huella (VersionDelModelo).
    // Si el modelo cambia, los resultados de los exámenes ya no son de ese modelo.
    'congelado' => [
        'version' => '2.6',
        'huella' => '6e1a6c79286a',
        'fecha' => '2026-12-03',
    ],

    // Ligas: por temporada (año en que empieza; en las ligas de año calendario, el año). Ninguna liga de estas se
    // usó para ajustar parámetros fuera de LaLiga y Premier 2022/23 y 2023/24.
    // Copas: el examen empieza en modelo.examenes_desde (2024-07-01), porque las copas anteriores ajustaron los
    // factores del modelo cruzado. Solo hay copas de 2024 (el plan gratis no permite 2025).
    'periodos' => [
        'estudio' => [2022, 2023],
        'examen_1' => [2024],
        'examen_2' => [2025],
    ],

    // Grupos de ligas: [país, nombre] (el nombre solo no basta: hay dos "Serie A" y dos "Bundesliga").
    // 'otras_europeas' son todas las demás ligas con CSV.
    'grupos' => [
        'ajuste' => [
            'nombre' => 'LaLiga + Premier',
            'ligas' => [['Spain', 'La Liga'], ['England', 'Premier League']],
        ],
        'control' => [
            'nombre' => 'Serie A + Bundesliga + Ligue 1',
            'ligas' => [['Italy', 'Serie A'], ['Germany', 'Bundesliga'], ['France', 'Ligue 1']],
        ],
        'america' => [
            'nombre' => 'América (solo goles)',
            'ligas' => [['Mexico', 'Liga MX'], ['USA', 'Major League Soccer'], ['Brazil', 'Serie A'],
                ['Argentina', 'Liga Profesional Argentina']],
        ],
        'otras_europeas' => [
            'nombre' => 'Otras europeas',
            'ligas' => 'resto',
        ],
    ],

    // Margen de error: 2 errores estándar, agrupando por partido (las opciones de un mismo partido no son
    // independientes)
    'errores_estandar' => 2,

    // Paso 4 (contra lo normal): con menos opciones que esto no se da veredicto ("pocos datos")
    'opciones_minimas' => 200,

    'reglas' => [

        // ¿Memoriza? Alerta si en un tipo de mercado el Brier del examen es peor que el del estudio por más del
        // margen, o si "dijo contra pasó" se aleja más de 3 puntos en una franja con 200 opciones o más.
        'memoriza' => ['puntos' => 0.03, 'opciones_minimas' => 200],

        // Señales de patrones: se encienden solo si B (con señales) le gana a A (sin señales) en el Brier en los dos
        // exámenes, con un margen que no cruce cero. Si no, quedan solo como información.
        'senales' => ['examenes' => ['examen_1', 'examen_2']],

        // Córners y tarjetas suben de "Media" solo si en los dos exámenes están calibrados (±3 puntos) en las
        // opciones de 65 % o más y le ganan a "lo normal" en el Brier con un margen que no cruce cero.
        'tope_media' => ['mercados' => ['corners', 'tarjetas'], 'desde' => 0.65, 'puntos' => 0.03],

        // Árbitro: se queda solo si mejora el Brier de tarjetas en los dos exámenes (solo Premier tiene árbitro).
        'arbitro' => ['examenes' => ['examen_1', 'examen_2']],

        // Ascendidos con tipo de cambio: se adopta si mejora el Brier en el estudio y no empeora (más allá del
        // margen) en ningún examen.
        'ascendidos' => ['examenes' => ['examen_1', 'examen_2']],

        // Modelo cruzado: se mantiene si el examen queda dentro del margen del estudio. Reajustar los factores con
        // todas las copas se decide después de los exámenes.

        // Bet365 y la simulación de ganancia solo informan: nunca cambian el modelo ni los niveles.

        // ¿Listo para apostar con dinero real? Sí, solo si en los dos exámenes, en Ganador y en Goles totales
        // (cada uno por separado), con nivel Alta o Media-alta:
        //  - el modelo le gana a lo normal (Brier más bajo),
        //  - está calibrado: lo que dijo y lo que pasó difieren 3 puntos o menos (Alta y Media-alta juntas),
        //  - la ganancia simulada no es negativa (0 o más),
        //  - y hay al menos 200 apuestas simuladas en cada examen.
        // Lo normal y la calibración se miden con todas esas opciones; la ganancia y las 200 apuestas, solo con las
        // que tienen cuota Bet365 guardada (en Goles totales, solo más/menos 2.5). Todas las ligas juntas.
        // Si hay menos de 200 apuestas, no está demostrado. Si no se cumple, en 2026/27 se usa solo de práctica
        // (apuestas anotadas sin dinero) hasta que el historial lo demuestre.
        'dinero_real' => [
            'tipos' => ['ganador', 'goles'],
            'niveles' => ['alta', 'media_alta'],
            'examenes' => ['examen_1', 'examen_2'],
            'puntos' => 0.03,
            'ganancia_minima' => 0.0,
            'apuestas_minimas' => 200,
        ],
    ],

    // Simulación de ganancia: 1 unidad a cada opción con estos niveles, con la cuota Bet365 guardada
    'simulacion' => ['unidad' => 1.0, 'niveles' => ['alta', 'media_alta']],

];
