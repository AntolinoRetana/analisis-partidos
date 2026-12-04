<?php

// Competiciones de la fase 1. País y nombre tal como los escribe API-Football.
// 'csv' es el código en football-data.co.uk ('new/XXX': archivo con todas las temporadas, solo resultados);
// 'activa': se pronostica y se muestra. 'calibracion': sus partidos ajustan los parámetros del modelo (solo LaLiga y
// Premier; las otras grandes son de control). Las dos solo se ponen al crear la competición (ligas:cargar).
return [

    'nucleo' => [
        ['pais' => 'Spain', 'nombre' => 'La Liga', 'csv' => 'SP1', 'activa' => true, 'calibracion' => true],
        ['pais' => 'England', 'nombre' => 'Premier League', 'csv' => 'E0', 'activa' => true, 'calibracion' => true],
        ['pais' => 'Italy', 'nombre' => 'Serie A', 'csv' => 'I1', 'activa' => true],
        ['pais' => 'Germany', 'nombre' => 'Bundesliga', 'csv' => 'D1', 'activa' => true],
        ['pais' => 'France', 'nombre' => 'Ligue 1', 'csv' => 'F1', 'activa' => true],
        ['pais' => 'Spain', 'nombre' => 'Copa del Rey'],
        ['pais' => 'Spain', 'nombre' => 'Super Cup'],
        ['pais' => 'England', 'nombre' => 'FA Cup'],
        ['pais' => 'England', 'nombre' => 'League Cup'],
        ['pais' => 'Germany', 'nombre' => 'DFB Pokal'],
        ['pais' => 'Germany', 'nombre' => 'Super Cup'],
        ['pais' => 'Italy', 'nombre' => 'Coppa Italia'],
        ['pais' => 'Italy', 'nombre' => 'Super Cup'],
        ['pais' => 'France', 'nombre' => 'Coupe de France'],
        ['pais' => 'World', 'nombre' => 'UEFA Champions League'],
        ['pais' => 'World', 'nombre' => 'UEFA Europa League'],
        ['pais' => 'World', 'nombre' => 'UEFA Europa Conference League'],
        ['pais' => 'Mexico', 'nombre' => 'Liga MX', 'csv' => 'new/MEX'],
        ['pais' => 'USA', 'nombre' => 'Major League Soccer', 'csv' => 'new/USA'],
        ['pais' => 'Brazil', 'nombre' => 'Serie A', 'csv' => 'new/BRA'],
        ['pais' => 'Argentina', 'nombre' => 'Liga Profesional Argentina', 'csv' => 'new/ARG'],
        ['pais' => 'World', 'nombre' => 'CONMEBOL Libertadores'],
        ['pais' => 'World', 'nombre' => 'CONMEBOL Sudamericana'],
        ['pais' => 'World', 'nombre' => 'CONCACAF Champions League'],
        ['pais' => 'Brazil', 'nombre' => 'Copa Do Brasil'],
        ['pais' => 'Argentina', 'nombre' => 'Copa Argentina'],
    ],

    // Solo datos para el modelo cruzado (sin pronósticos): ligas de los equipos que juegan copas europeas
    // y segundas divisiones que juegan las copas nacionales. No gastan consultas: salen de los CSV.
    'extra' => [
        ['pais' => 'England', 'nombre' => 'Championship', 'csv' => 'E1'],
        ['pais' => 'England', 'nombre' => 'League One', 'csv' => 'E2'],
        ['pais' => 'England', 'nombre' => 'League Two', 'csv' => 'E3'],
        ['pais' => 'Spain', 'nombre' => 'Segunda División', 'csv' => 'SP2'],
        ['pais' => 'Italy', 'nombre' => 'Serie B', 'csv' => 'I2'],
        ['pais' => 'Germany', 'nombre' => '2. Bundesliga', 'csv' => 'D2'],
        ['pais' => 'France', 'nombre' => 'Ligue 2', 'csv' => 'F2'],
        ['pais' => 'Netherlands', 'nombre' => 'Eredivisie', 'csv' => 'N1'],
        ['pais' => 'Belgium', 'nombre' => 'Jupiler Pro League', 'csv' => 'B1'],
        ['pais' => 'Portugal', 'nombre' => 'Primeira Liga', 'csv' => 'P1'],
        ['pais' => 'Turkey', 'nombre' => 'Süper Lig', 'csv' => 'T1'],
        ['pais' => 'Greece', 'nombre' => 'Super League 1', 'csv' => 'G1'],
        ['pais' => 'Scotland', 'nombre' => 'Premiership', 'csv' => 'SC0'],
        // Solo resultados (archivos new/): modelo de goles; córners y tarjetas "sin datos"
        ['pais' => 'Austria', 'nombre' => 'Bundesliga', 'csv' => 'new/AUT'],
        ['pais' => 'Switzerland', 'nombre' => 'Super League', 'csv' => 'new/SWZ'],
        ['pais' => 'Denmark', 'nombre' => 'Superliga', 'csv' => 'new/DNK'],
        ['pais' => 'Norway', 'nombre' => 'Eliteserien', 'csv' => 'new/NOR'],
        ['pais' => 'Sweden', 'nombre' => 'Allsvenskan', 'csv' => 'new/SWE'],
        ['pais' => 'Poland', 'nombre' => 'Ekstraklasa', 'csv' => 'new/POL'],
        ['pais' => 'Romania', 'nombre' => 'Liga I', 'csv' => 'new/ROU'],
    ],

    // Copas que se descargan de API-Football para el modelo cruzado (temporadas 2022 a 2024, una sola vez)
    'copas_cruzado' => [
        ['pais' => 'World', 'nombre' => 'UEFA Champions League'],
        ['pais' => 'World', 'nombre' => 'UEFA Europa League'],
        ['pais' => 'World', 'nombre' => 'UEFA Europa Conference League'],
        ['pais' => 'Spain', 'nombre' => 'Copa del Rey'],
        ['pais' => 'Spain', 'nombre' => 'Super Cup'],
        ['pais' => 'England', 'nombre' => 'FA Cup'],
        ['pais' => 'England', 'nombre' => 'League Cup'],
        ['pais' => 'Germany', 'nombre' => 'DFB Pokal'],
        ['pais' => 'Germany', 'nombre' => 'Super Cup'],
        ['pais' => 'Italy', 'nombre' => 'Coppa Italia'],
        ['pais' => 'Italy', 'nombre' => 'Super Cup'],
        ['pais' => 'France', 'nombre' => 'Coupe de France'],
        // América (año calendario: la temporada 2024 es de enero a diciembre de 2024)
        ['pais' => 'World', 'nombre' => 'CONMEBOL Libertadores'],
        ['pais' => 'World', 'nombre' => 'CONMEBOL Sudamericana'],
        ['pais' => 'World', 'nombre' => 'CONCACAF Champions League'],
        ['pais' => 'Brazil', 'nombre' => 'Copa Do Brasil'],
        ['pais' => 'Argentina', 'nombre' => 'Copa Argentina'],
    ],

    // Amistosos, femeninas y asiáticas: confianza máxima "Media". Formato: ['pais' => , 'nombre' => ].
    // Aún no hay ninguna guardada (Fase 8).
    'confianza_maxima_media' => [],

    // Zonas de la tabla por id de API-Football. Son aproximadas: cambian por el coeficiente UEFA y por quién gana
    // las copas. 'desempate': 'enfrentamientos' (LaLiga, Serie A) o 'diferencia' (Premier, Bundesliga, Ligue 1).
    // Bundesliga y Ligue 1 (18 equipos): el descenso cuenta el puesto 16, que juega la promoción.
    'zonas' => [
        140 => ['titulo' => 1, 'champions' => 4, 'europa' => 5, 'conference' => 6, 'descenso' => 3, 'desempate' => 'enfrentamientos'],
        39 => ['titulo' => 1, 'champions' => 4, 'europa' => 5, 'conference' => 6, 'descenso' => 3, 'desempate' => 'diferencia'],
        135 => ['titulo' => 1, 'champions' => 4, 'europa' => 5, 'conference' => 6, 'descenso' => 3, 'desempate' => 'enfrentamientos'],
        78 => ['titulo' => 1, 'champions' => 4, 'europa' => 5, 'conference' => 6, 'descenso' => 3, 'desempate' => 'diferencia'],
        61 => ['titulo' => 1, 'champions' => 4, 'europa' => 5, 'conference' => 6, 'descenso' => 3, 'desempate' => 'diferencia'],
    ],

    // Puntos quitados por sanciones. Nombre del equipo como en los CSV.
    'sanciones' => [
        ['liga' => 39, 'temporada' => 2023, 'equipo' => 'Everton', 'puntos' => -8],
        ['liga' => 39, 'temporada' => 2023, 'equipo' => "Nott'm Forest", 'puntos' => -4],
    ],

];
