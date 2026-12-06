<?php

// Copias de seguridad de la base (base:copia y base:restaurar). No cambia el modelo.
return [

    // Carpeta del host (fuera del proyecto) que docker-compose monta en /respaldos. Sin ella, no se copia nada.
    'configurada' => (string) env('BACKUP_DIR', '') !== '',

    // Dentro de los contenedores de PHP
    'carpeta' => '/respaldos',

    // Cuántas se quedan: las últimas diarias y las semanales (la del domingo, hora de El Salvador)
    'diarias' => 7,
    'semanales' => 4,

    // Una copia más chica que esto se considera mala (la base comprimida pesa ~5 MB)
    'minimo_bytes' => 1_000_000,

    // Tablas que se copian sin datos (solo su estructura): se pueden regenerar con examen:correr
    'sin_datos' => ['examen_*'],

    // En el panel de administración: aviso en ámbar si la última copia buena tiene más de estos días
    'dias_aviso' => 2,
];
