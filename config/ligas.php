<?php

// Competiciones de la fase 1. País y nombre tal como los escribe API-Football.
// 'csv' es el código en football-data.co.uk; 'activa' marca las que se usan al desarrollar.
return [

    'nucleo' => [
        ['pais' => 'Spain', 'nombre' => 'La Liga', 'csv' => 'SP1', 'activa' => true],
        ['pais' => 'England', 'nombre' => 'Premier League', 'csv' => 'E0', 'activa' => true],
        ['pais' => 'Italy', 'nombre' => 'Serie A', 'csv' => 'I1'],
        ['pais' => 'Germany', 'nombre' => 'Bundesliga', 'csv' => 'D1'],
        ['pais' => 'France', 'nombre' => 'Ligue 1', 'csv' => 'F1'],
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
        ['pais' => 'Mexico', 'nombre' => 'Liga MX'],
        ['pais' => 'USA', 'nombre' => 'Major League Soccer'],
        ['pais' => 'Brazil', 'nombre' => 'Serie A'],
        ['pais' => 'Argentina', 'nombre' => 'Liga Profesional Argentina'],
        ['pais' => 'World', 'nombre' => 'CONMEBOL Libertadores'],
        ['pais' => 'World', 'nombre' => 'CONMEBOL Sudamericana'],
        ['pais' => 'World', 'nombre' => 'CONCACAF Champions League'],
        ['pais' => 'Brazil', 'nombre' => 'Copa Do Brasil'],
        ['pais' => 'Argentina', 'nombre' => 'Copa Argentina'],
    ],

    // Zonas de la tabla por id de API-Football. Son aproximadas: cambian por el coeficiente UEFA y por quién gana
    // las copas. 'desempate': 'enfrentamientos' (LaLiga) o 'diferencia' (Premier).
    'zonas' => [
        140 => ['titulo' => 1, 'champions' => 4, 'europa' => 5, 'conference' => 6, 'descenso' => 3, 'desempate' => 'enfrentamientos'],
        39 => ['titulo' => 1, 'champions' => 4, 'europa' => 5, 'conference' => 6, 'descenso' => 3, 'desempate' => 'diferencia'],
    ],

    // Puntos quitados por sanciones. Nombre del equipo como en los CSV.
    'sanciones' => [
        ['liga' => 39, 'temporada' => 2023, 'equipo' => 'Everton', 'puntos' => -8],
        ['liga' => 39, 'temporada' => 2023, 'equipo' => "Nott'm Forest", 'puntos' => -4],
    ],

];
