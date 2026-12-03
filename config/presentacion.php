<?php

// Cómo se muestran los pronósticos. No cambia ninguna probabilidad ni nivel (no entra en la huella del modelo).
return [

    // "Casi segura": lo normal en la liga es este tanto o más. El interruptor de la lista la oculta.
    'casi_segura' => 0.85,

    // Nivel mínimo de la lista por defecto
    'nivel_por_defecto' => 'media_alta',

    // Rachas del reporte: solo las que pasan este tanto o más sobre lo esperado (el modelo o lo normal) y con al
    // menos estos partidos (con 5 es casi pura suerte). La lista guardada en el pronóstico no se filtra.
    'rachas' => ['sobre_minimo' => 0.15, 'partidos_minimo' => 10, 'mostrar' => 8],

];
