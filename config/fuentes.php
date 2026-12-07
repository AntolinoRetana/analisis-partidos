<?php

// Qué fuente completa cada competición. Los números son ids de API-Football.
return [

    // Con plan Pro se completan con API-Football: Champions, Europa League y Conference
    'pro_completar' => [2, 3, 848],

    // Con plan gratis, football-data.org cubre goles, resultados y goleadores: id => código
    'football_data_org' => [2 => 'CL', 71 => 'BSA'],

    // Calendario de la temporada (con hora y jornada) de ligas que tienen CSV: id => código.
    // Solo se guardan partidos de equipos ya emparejados con su nombre del CSV, para no crear partidos repetidos.
    'calendario' => [140 => 'PD', 39 => 'PL', 135 => 'SA', 78 => 'BL1', 61 => 'FL1'],

    // Ligas cuyo CSV ya trae el árbitro: no se toma el de football-data.org, que lo escribe distinto
    // ("Michael Oliver" contra "M Oliver") y rompería su historial de tarjetas.
    'arbitro_del_csv' => [39],

    // Goleadores de football-data.org (lista completa, con asistencias): id => código.
    // Ligas con CSV (LaLiga, Premier, Serie A, Bundesliga, Ligue 1): los partidos salen de los CSV, los goleadores de aquí.
    'goleadores' => [2 => 'CL', 71 => 'BSA', 140 => 'PD', 39 => 'PL', 135 => 'SA', 78 => 'BL1', 61 => 'FL1'],

    // Plantillas de football-data.org (plantillas:actualizar, una vez por semana): una consulta por código.
    // Solo para elegir al jugador de una baja. Una plantilla con menos jugadores que el mínimo se toma como incompleta
    // y no se guarda (el equipo sigue con el campo de texto).
    'plantillas' => ['codigos' => ['CL', 'PD', 'PL', 'SA', 'BL1', 'FL1'], 'minimo_jugadores' => 11],

    // Partidos que API-Football trae mal y que no se pueden detectar solos: id del partido => datos correctos.
    // Se aplican también al reaplicar las respuestas guardadas.
    'correcciones_api_football' => [
        // Final de la Carabao 2024: 0-0 a los 90 minutos, Liverpool ganó en la prórroga. La API dice FT 0-1.
        1168059 => ['status' => 'AET', 'home_goals' => 0, 'away_goals' => 0],
    ],

];
