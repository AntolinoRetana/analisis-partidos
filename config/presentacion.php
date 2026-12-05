<?php

// Cómo se muestran los pronósticos. No cambia ninguna probabilidad ni nivel (no entra en la huella del modelo).
return [

    // "Casi segura": lo normal en la liga es este tanto o más. El interruptor de la lista la oculta.
    'casi_segura' => 0.85,

    // Nivel mínimo de la lista por defecto
    'nivel_por_defecto' => 'media_alta',

    // Tarjeta de la lista: "Favorito: X (77 %)" si un equipo pasa de este tanto; si no, "Partido parejo"
    'favorito_minimo' => 0.45,

    // Frase de los goles esperados (los dos equipos juntos): muchos desde 'muchos', pocos hasta 'pocos'
    'goles' => ['muchos' => 3.0, 'pocos' => 2.2],

    // Tipos de mercado que la lista no muestra con "Todos" (solo con su propio filtro)
    'ocultos_por_defecto' => ['remates'],

    // Mercados que se pueden apostar en Bet365 tal cual (confirmados con capturas): van primero en la lista y en el
    // reporte. Los demás (lo de un solo equipo y el doblete) van después, en "Otros datos". Solo cambia el orden en
    // pantalla: no toca probabilidades ni niveles. Este es también el orden de las cajas de "Lo que hay en Bet365" en el
    // reporte (2026-12-04).
    'en_bet365' => [
        '1x2', 'doble_oportunidad', 'goles', 'ambos_marcan',
        'corners_total', 'tarjetas_total', 'tarjetas_ambos', 'remates_a_puerta_total', 'remates_total',
        'goleador_local', 'goleador_visita',
        // "Mayor número", al final
        'corners_quien_mas', 'tarjetas_quien_mas', 'remates_a_puerta_quien_mas', 'remates_quien_mas',
        'marcador',
    ],

    // Mercados que la tarjeta de la lista no muestra (siguen en el reporte)
    'fuera_de_la_tarjeta' => ['corners_quien_mas'],

    // Rachas del reporte: solo las que pasan este tanto o más sobre lo esperado (el modelo o lo normal) y con al
    // menos estos partidos (con 5 es casi pura suerte). La lista guardada en el pronóstico no se filtra.
    'rachas' => ['sobre_minimo' => 0.15, 'partidos_minimo' => 10, 'mostrar' => 8],

];
