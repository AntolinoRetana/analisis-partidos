<?php

// Qué fuente completa cada competición. Los números son ids de API-Football.
return [

    // Con plan Pro se completan con API-Football: Champions, Europa League y Conference
    'pro_completar' => [2, 3, 848],

    // Con plan gratis, football-data.org cubre goles, resultados y goleadores: id => código
    'football_data_org' => [2 => 'CL', 71 => 'BSA'],

    // Goleadores de football-data.org (lista completa, con asistencias): id => código.
    // LaLiga y Premier: los partidos salen de los CSV, los goleadores de aquí.
    'goleadores' => [2 => 'CL', 71 => 'BSA', 140 => 'PD', 39 => 'PL'],

];
