<?php

// Fase 5: apuestas de práctica y registro de las reales. No entra en la huella del modelo.
return [

    // Valores con que empieza cada usuario (decisión del usuario, 2026-12-04)
    'por_defecto' => [
        'stake_percent' => 1.0,     // % de la banca por apuesta
        'daily_limit' => 3.0,       // unidades que se pueden perder en un día
        'weekly_limit' => 6.0,      // unidades que se pueden perder en una semana (lunes a domingo)
        'fold_max' => 3,            // selecciones de un fold de práctica
    ],

    // Lo que se puede elegir en los ajustes: [mínimo, máximo]
    'rangos' => [
        'bankroll' => [1, 1000000],
        'stake_percent' => [0.5, 2.0],
        'daily_limit' => [1, 5],
        'weekly_limit' => [1, 15],
        'fold_max' => [1, 5],       // 1 = sin folds
    ],

    // Cuota que se puede escribir: [mínimo, máximo]
    'cuota' => [1.01, 1000],

    // Avisos del modo real (la apuesta se guarda igual y queda marcada)
    'avisos' => [
        'pasa_unidad' => 'Pasa tu unidad',
        'limite_dia' => 'Pasaste tu límite del día',
        'limite_semana' => 'Pasaste tu límite de la semana',
        'fold_grande' => 'Fold de más de 3',
        'nivel_baja' => 'Nivel Baja',
        'sin_pronostico' => 'Sin pronóstico',
    ],

    // Folds de más de esto llevan aviso (en práctica al elegir el máximo; en real, la apuesta queda marcada)
    'fold_sin_aviso' => 3,

    // Crear apuesta: condiciones por partido (pata) como máximo
    'condiciones_max' => 6,

    // Estadísticas por margen (Crear apuesta): cuánto queda la línea a favor del esperado. A favor = por debajo del
    // esperado en "Más de" y por encima en "Menos de". Cortes de mayor a menor: 2 o más, 1 a 2, 0 a 1 y en contra.
    'margenes' => [2, 1, 0],
    // Estadísticas por condición: con menos de estas, "pocos datos"
    'condiciones_minimo' => 30,

    // Práctica automática (paso 6, el "apostador fantasma"): 1 unidad a cada opción de 1X2 y de más/menos 2.5 con los
    // niveles de la regla, del pronóstico en vivo de cada partido (el último antes del inicio, de la versión más alta).
    // Solo de la versión mínima en adelante (las anteriores son versiones de desarrollo). El avance hacia dinero_real
    // usa solo Alta y Media-alta (config/examenes.php); el fantasma guarda también Media para leerla aparte.
    'practica_automatica' => [
        // Reglas del fantasma, de la más vieja a la más nueva. Cada una vale para los partidos que empiezan desde su día
        // 'desde' (hora de El Salvador) hasta el de la siguiente. Para cambiar la versión mínima o los niveles se agrega
        // una regla nueva al final, con fecha de hoy o después: las viejas no se editan ni se quitan (lo ya apostado
        // queda fijo y cada fila guarda su regla). PracticaAutomatica se niega a correr si alguna cambió.
        'reglas' => [
            ['desde' => '2026-07-01', 'version_minima' => '2.6.1', 'niveles' => ['alta', 'media_alta', 'media']],
        ],
        // Con menos apuestas que esto, "todavía pocos datos para concluir" (como la regla dinero_real)
        'minimo' => 200,
        // Racha perdedora más larga de las sencillas en los exámenes (examen:ganancia, modelo 2.6: opciones Alta y
        // Media-alta de Ganador y más/menos 2.5, todas las ligas, en orden de fecha). Para el texto del fantasma.
        'racha_de_los_examenes' => ['examen_1' => 6, 'examen_2' => 9],
    ],

];
