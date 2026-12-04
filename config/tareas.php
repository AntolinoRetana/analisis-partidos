<?php

// Tareas que el sistema hace solo. No cambia el modelo (no entra en la huella).
// ponerse-al-dia revisa cada hora, en este orden, si cada tarea ya terminó bien en su periodo; si no, la corre.
// 'cada': 'dia' (desde las 00:00 de hoy) o 'semana' (desde el último martes a las 00:00), en hora de El Salvador.
// 'depende': si una de estas terminó bien después que la tarea, la tarea vuelve a correr (por ejemplo, los pronósticos
// se hicieron sin internet y después llegaron los datos nuevos).
return [

    // Día que empieza la semana de csv:importar (0 = domingo, 2 = martes)
    'dia_de_la_semana' => 2,

    // Solo una corrida a la vez. Si una se cuelga, su candado se suelta solo después de este tiempo
    'candado_minutos' => 180,

    'lista' => [
        'csv:importar' => ['cada' => 'semana', 'depende' => []],
        'datos:actualizar' => ['cada' => 'dia', 'depende' => []],
        'csv:proximos' => ['cada' => 'dia', 'depende' => []],
        'pronosticos:generar' => ['cada' => 'dia', 'depende' => ['csv:importar', 'datos:actualizar', 'csv:proximos']],
        'historial:marcar' => ['cada' => 'dia', 'depende' => ['csv:importar', 'datos:actualizar']],
        // Fase 5: liquida las apuestas con lo que acaba de marcar el historial
        'apuestas:liquidar' => ['cada' => 'dia', 'depende' => ['historial:marcar']],
        // Fase 5, paso 6: práctica automática con las cuotas nuevas de csv:importar y los resultados ya marcados
        'practica:automatica' => ['cada' => 'semana', 'depende' => ['csv:importar']],
    ],

];
