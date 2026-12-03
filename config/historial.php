<?php

// Historial de aciertos. No cambia ninguna probabilidad (no entra en la huella del modelo).
return [

    // Días que se espera un dato (córners del CSV semanal, tabla de goleadores, partido aplazado).
    // Después la opción queda "sin datos" (o "anulada" si el partido no se jugó).
    'esperar_dias' => 14,

    // Se vuelven a revisar los partidos de estos últimos días (por si se corrige un resultado)
    'revisar_dias' => 30,

    // Menos partidos que esto: se avisa "todavía pocos datos"
    'pocos_partidos' => 30,

    // Bandas de "sobre lo normal" (en puntos): menos de 0, 0-10, 10-20, 20 o más
    'bandas_sobre' => [0, 0.10, 0.20],

];
