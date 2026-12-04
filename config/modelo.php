<?php

// Parámetros del modelo de goles. Se ajustan solo con las temporadas de estudio: php artisan modelo:calibrar
return [

    // Versión del modelo que se guarda con cada pronóstico. Subirla al cambiar el código del modelo.
    // (Un cambio en los parámetros de este archivo se nota solo: cambia la "huella".)
    'version' => '2.6.1',

    // Datos que pueden faltarle a un pronóstico (se guardan los códigos)
    'faltan' => [
        'lesionados' => 'Lesionados y sancionados',
        'alineaciones' => 'Alineaciones',
        'pocos_partidos' => 'Pocos partidos recientes de algún equipo',
        'corners' => 'Córners',
        'tarjetas' => 'Tarjetas',
        'remates' => 'Remates',
        'remates_a_puerta' => 'Remates a puerta',
        'arbitro' => 'Árbitro o su historial',
        'goleadores' => 'Goleadores',
        'liga_poco_fiable' => 'Tipo de cambio de una liga con pocos cruces',
        'copa_sin_calibrar' => 'Competición sin calibrar en el modelo cruzado',
    ],

    // Con menos partidos de liga en el último año, el equipo tiene "pocos partidos"
    'pocos_partidos' => 10,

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

    // Partidos imaginarios de árbitro promedio.
    // Calibrado solo con la Premier (los CSV de LaLiga no traen árbitro): mejora muy poco.
    'arbitro_acercar' => 80.0,

    // ¿El árbitro cambia las tarjetas esperadas? Versión 2.6.1: no. En la Fase 4 (paso 8) no mejoró las tarjetas de
    // la Premier en los exámenes y en LaLiga nunca se examinó. Su factor se sigue calculando y se muestra como información.
    'arbitro_en_tarjetas' => false,

    // Mínimo de partidos con el dato por equipo; con menos se muestra "sin datos"
    'minimo_partidos' => 5,

    // Modelo cruzado (copas y partidos entre ligas): php artisan modelo:calibrar-cruzado
    // Calibrado el 2026-12-03 con las copas 2022/23 y 2023/24, con las de América (779 partidos pronosticados de 2023/24).
    // Los factores de liga y competición se ajustan solo con partidos anteriores a 'examenes_desde' y quedan fijos.
    'cruzado' => [
        // Partidos imaginarios contra otras ligas que acercan cada liga a la fuerza media
        'acercar_liga' => 5.0,
        // Partidos imaginarios que acercan cada copa a la media de todas (casi no hay diferencias entre copas)
        'acercar_competicion' => 80.0,
        // Días para que un partido de copa pese la mitad (null = todos igual)
        'vida_media' => 365.0,
        // Sin partidos de liga en estos días, el equipo queda "sin datos"
        'dias_sin_liga' => 400,
        // En la calibración se pronostica desde aquí; los partidos anteriores (2022/23) sirven de arranque
        'evaluar_desde' => '2023-07-01',
        // Campo neutral (ids de API-Football): supercopas jugadas fuera del país, Copa Argentina (toda en cancha
        // neutral), finales y semifinales en Wembley. La final de la Copa do Brasil es de ida y vuelta.
        'neutral' => [
            'competiciones' => [556, 547, 130],
            'rondas' => ['Final'],
            'rondas_por_competicion' => [45 => ['Semi-finals']],
            'rondas_no_neutrales' => [73 => ['Final']],
        ],
    ],

    // Goleador: jugadores con al menos estos partidos jugados en la temporada (con menos, el promedio engaña).
    // 'acercar': partidos imaginarios hacia su ritmo en todos los partidos del equipo.
    // Elegido a mano (no hay goleadores de temporadas pasadas): revisar con el historial de 2026/27.
    'goleador' => ['minimo_partidos' => 3, 'acercar' => 5.0, 'mostrar' => 5],

    // Ajuste por bajas marcadas por el administrador (elegido a mano: no hay lesionados de temporadas pasadas
    // para calibrarlo; se revisa con el historial). Solo cambia los goles, el marcador y el goleador.
    'bajas' => [
        // Atacante o mediocampista de la tabla de goleadores: el ataque baja su parte de goles + asistencias del
        // equipo × (1 − reemplazo), porque el suplente también aporta
        'reemplazo' => 0.5,
        // Atacante o mediocampista elegido por impacto (no está en la tabla de goleadores)
        'impacto_ataque' => ['bajo' => 0.03, 'medio' => 0.07, 'alto' => 0.12],
        // Lo más que puede bajar el ataque de un equipo, sumando sus bajas
        'tope_ataque' => 0.30,
        // Defensa o portero: multiplica los goles que recibe el equipo; varios se multiplican entre sí
        'impacto_defensa' => ['bajo' => 1.03, 'medio' => 1.07, 'alto' => 1.12],
        'tope_defensa' => 1.25,
        // Baja clave (la confianza de todo el partido baja un nivel): parte de 15 % o más con al menos 5 goles +
        // asistencias (en un equipo que marca poco, 3 goles ya son el 15 %), o impacto medio o alto
        'clave_parte' => 0.15,
        'clave_minimo_ga' => 5,
        'clave_impacto' => ['medio', 'alto'],
    ],

    // Detector de patrones: "N de los últimos M", solo con partidos anteriores al inicio
    'patrones' => [
        'ventanas' => [5, 10, 20],
        // Últimos partidos entre los dos equipos
        'h2h' => 10,
        // Racha fuerte: pasó en el 80 % o más, con al menos 5 partidos
        'racha' => ['minimo' => 0.8, 'partidos' => 5],
        // Rachas que se guardan por partido
        'mostrar' => 8,
        // Señal "últimos N" de cada equipo (en cualquier condición), como información
        'ultimos' => 5,
        // "Lo normal" en la liga: con menos partidos con el dato, no se calcula
        'normal_minimo' => 50,
    ],

    // Líneas que se muestran
    'lineas' => [
        'corners' => ['total' => [8.5, 9.5, 10.5, 11.5], 'equipo' => [3.5, 4.5, 5.5]],
        'tarjetas' => ['total' => [3.5, 4.5, 5.5], 'equipo' => [0.5, 1.5, 2.5]],
        'remates' => ['total' => [20.5, 22.5, 24.5], 'equipo' => [9.5, 11.5, 13.5]],
        'remates_a_puerta' => ['total' => [6.5, 7.5, 8.5], 'equipo' => [2.5, 3.5, 4.5]],
    ],

];
