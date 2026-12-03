<?php

// Cómo se muestran los pronósticos. No cambia ninguna probabilidad ni nivel (no entra en la huella del modelo).
return [

    // "Casi segura": lo normal en la liga es este tanto o más. El interruptor de la lista la oculta.
    'casi_segura' => 0.85,

    // Nivel mínimo de la lista por defecto
    'nivel_por_defecto' => 'media_alta',

    // Rachas del reporte: solo las que pasan este tanto o más sobre lo esperado (el modelo o lo normal)
    'rachas' => ['sobre_minimo' => 0.15, 'mostrar' => 8],

];
