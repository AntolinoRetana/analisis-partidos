<?php

// Cómo se muestran los pronósticos. No cambia ninguna probabilidad ni nivel (no entra en la huella del modelo).
return [

    // "Casi segura": lo normal en la liga es este tanto o más. El interruptor de la lista la oculta.
    'casi_segura' => 0.85,

    // Nivel mínimo de la lista por defecto
    'nivel_por_defecto' => 'media_alta',

    // Orden de las ligas en el menú "Liga" y entre partidos que empiezan a la misma hora (nombres como están guardados;
    // las que no están aquí van después, por nombre)
    'orden_de_ligas' => ['Premier League', 'La Liga', 'Serie A', 'Bundesliga', 'Ligue 1', 'UEFA Champions League'],

    // Bandera de cada liga en los avisos de Telegram (nombres como están guardados); las demás llevan ⚽
    'banderas' => [
        'Premier League' => '🏴󠁧󠁢󠁥󠁮󠁧󠁿', 'La Liga' => '🇪🇸', 'Serie A' => '🇮🇹', 'Bundesliga' => '🇩🇪', 'Ligue 1' => '🇫🇷',
        'UEFA Champions League' => '⭐',
    ],

    // Resumen del día por Telegram (solo presentación). De cada partido, la mejor opción de cada tipo de mercado, hasta
    // 'maximo_picks'. Sin los "Mayor número" de córners y remates: solo los totales del partido. Con más de
    // 'ligas_plegadas_desde' partidos, cada liga va en un bloque que se despliega al tocarlo.
    'telegram' => [
        'maximo_picks' => 4,
        'sin_mercados' => ['corners_quien_mas', 'remates_quien_mas', 'remates_a_puerta_quien_mas'],
        'ligas_plegadas_desde' => 7,
    ],

    // Filtro "Hora" de la lista, en hora de El Salvador: [nombre en el menú, nombre corto, desde, hasta) ('HH:MM';
    // null = sin límite)
    'horas' => [
        'temprano' => ['Temprano (antes de 9:00)', 'Temprano', null, '09:00'],
        'media_manana' => ['Media mañana (9:00 a 12:00)', 'Media mañana', '09:00', '12:00'],
        'tarde' => ['Mediodía y tarde (desde 12:00)', 'Mediodía y tarde', '12:00', null],
    ],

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

    // Rango completo de líneas en "Más datos del partido", solo para ver (2026-12-04). Se calcula en pantalla con los
    // esperados guardados y las mismas fórmulas del modelo, pero NO se guarda: no tiene nivel ni entra en la lista, el
    // fantasma, el historial ni la regla dinero_real. No es parte de config/modelo.php, así que no cambia la huella.
    // [desde, hasta]: líneas fijas, de 1 en 1. 'alrededor' => d: del esperado − d al esperado + d (cada .5 que cae
    // dentro); 'minimo' => [desde, hasta]: además, al menos esas.
    'rango_de_lineas' => [
        'goles' => ['total' => [0.5, 5.5], 'equipo' => [0.5, 3.5]],
        'corners' => ['total' => ['alrededor' => 4, 'minimo' => [6.5, 13.5]], 'equipo' => [2.5, 8.5]],
        'tarjetas' => ['total' => [1.5, 7.5], 'equipo' => [0.5, 3.5]],
        'remates' => ['total' => ['alrededor' => 5], 'equipo' => ['alrededor' => 5]],
        'remates_a_puerta' => ['total' => ['alrededor' => 3], 'equipo' => ['alrededor' => 3]],
        // Cuántas líneas se ven alrededor de la más pareja antes de "Ver todas las líneas", en el celular y en PC
        'en_el_celular' => 5,
        'en_pc' => 7,
    ],

    // Mercados que la tarjeta de la lista no muestra (siguen en el reporte)
    'fuera_de_la_tarjeta' => ['corners_quien_mas'],

    // Rachas del reporte: solo las que pasan este tanto o más sobre lo esperado (el modelo o lo normal) y con al
    // menos estos partidos (con 5 es casi pura suerte). La lista guardada en el pronóstico no se filtra.
    'rachas' => ['sobre_minimo' => 0.15, 'partidos_minimo' => 10, 'mostrar' => 8],

    // Página /historial (solo presentación: no cambia cómo se cuentan los aciertos)
    // "Cómo llegan": fuerza de cada rival (F / M / D) por su puesto en la tabla antes del partido
    // Partido anterior y siguiente de cada equipo (solo hay calendario de ligas y Champions; las demás quedan listas
    // para cuando haya datos). Chip ámbar "posibles rotaciones" en el reporte y en la lista si, a estos días o menos,
    // el siguiente es de otra competición o el anterior fue de otra competición importante.
    'calendario' => [
        'dias_rotaciones' => 4,
        'importantes' => ['UEFA Champions League', 'UEFA Europa League', 'UEFA Europa Conference League', 'FIFA Club World Cup'],
        // Copas nacionales: importantes solo de cuartos en adelante (por el nombre de la ronda)
        'copas_nacionales' => ['Copa del Rey', 'FA Cup', 'League Cup', 'DFB Pokal', 'Coppa Italia', 'Coupe de France'],
        'rondas_desde_cuartos' => '/^(quarter-finals|semi-finals|final)\b/i',
        'nombres_cortos' => [
            'UEFA Champions League' => 'Champions',
            'UEFA Europa League' => 'Europa League',
            'UEFA Europa Conference League' => 'Conference League',
            'FIFA Club World Cup' => 'Mundial de Clubes',
        ],
    ],

    // Derbis y clásicos (nombres como están guardados; se puede editar). En ellos: chip "Derbi" en la lista y "Duelo
    // directo" a la vista en el reporte; en los demás partidos, plegado en "Más datos". Solo presentación.
    'derbis' => [
        ['Arsenal', 'Tottenham'],
        ['Real Madrid', 'Ath Madrid'],
        ['Barcelona', 'Real Madrid'],
        ['AC Milan', 'Inter'],
        ['AS Roma', 'Lazio'],
        ['Dortmund', 'Schalke 04'],
        ['Bayern Munich', 'Dortmund'],
        ['Paris SG', 'Marseille'],
        ['Liverpool', 'Everton'],
        ['Man City', 'Man United'],
        ['Sevilla', 'Betis'],
        ['Ath Bilbao', 'Sociedad'],
    ],

    // Duelo directo: cuántos enfrentamientos se ven y desde cuántos seguidos sin perder se dice "no pierde desde"
    'duelo_directo' => ['mostrar' => 10, 'racha_minima' => 3],

    // Reporte, "Lo destacado": frases armadas con reglas fijas (LoDestacado). El puntaje ordena de la más llamativa a
    // la menos; sin ninguna, el cuadro no sale.
    'destacado' => [
        'maximo' => 5,
        'maximo_por_tipo' => 2,
        // "X hizo 16 remates o más en 6 de sus 8 partidos fuera" (líneas de rango_de_lineas, por equipo): pasa en 75 % o
        // más, o en 25 % o menos, y se aleja 20 puntos o más de lo que pasa en la liga en la misma condición
        'frecuencia' => ['partidos_minimo' => 6, 'alto' => 0.75, 'bajo' => 0.25, 'sobre_liga' => 0.20],
        // Puesto en la liga por promedio por partido: solo top 3, top 5 o los 3 últimos
        'ranking' => ['partidos_minimo' => 6, 'puntaje' => ['top_3' => 0.35, 'top_5' => 0.25, 'ultimos_3' => 0.30]],
        // Goles esperados por remate: solo los 3 más altos o los 3 más bajos de la liga
        'xg' => ['partidos_minimo' => 6, 'puntaje' => 0.30],
        // Racha actual (victorias, sin perder, derrotas o sin ganar), todas las competiciones, de 4 o más
        'racha' => ['minimo' => 4, 'puntaje' => 0.20, 'por_partido' => 0.03, 'por_condicion' => 0.02, 'puntaje_maximo' => 0.45],
        // Al descanso perdiendo o ganando (liga, esta temporada y la anterior): 8 casos o más y 15 puntos o más lejos de la liga
        'medio_tiempo' => ['casos_minimo' => 8, 'sobre_liga' => 0.15],
    ],

    // Reporte, "Esta temporada · local en casa vs visita fuera": con menos partidos, "pocos datos" en gris
    // "Si jugaran como en sus ligas" (copas): referencia de los partidos por jugar de estos días (como los
    // pronósticos). Solo para ver; se guarda aparte en referencia_ligas.
    'referencia_ligas' => [
        'dias' => 7,
    ],

    'casa_y_fuera' => [
        'partidos_minimo' => 4,
    ],

    'fuerza_del_rival' => [
        // Con menos partidos jugados por el rival, "—" (primeras jornadas)
        'partidos_minimo' => 5,
        // En copa: si el rival no jugó liga en estos días (pretemporada, liga sin datos), "—"
        'dias_sin_liga' => 90,
    ],

    'historial' => [
        // Color de la diferencia "% real − % esperado": turquesa si es 0 o más, ámbar hasta estos puntos abajo, rojo
        // si está más abajo. Con menos opciones que 'pocas_opciones', "pocos datos" en gris.
        'abajo' => 0.05,
        'pocas_opciones' => 30,
        // Periodos del filtro (días hacia atrás); 'temporada' = desde el 1 de julio
        'periodos' => ['7' => 7, '30' => 30],
        // Partidos en "Últimos partidos" y opciones que se ven en cada tarjeta antes de "Ver N más"
        'ultimos_partidos' => 24,
        'opciones_por_tarjeta' => 6,
    ],

    // PDF "Forma reciente" de los partidos de copa de un día (reporte:forma). Solo presentación.
    'reportes' => [
        'carpeta' => storage_path('app/reportes'),
    ],

];
