<?php

// Tareas que el sistema hace solo. No cambia el modelo (no entra en la huella).
// ponerse-al-dia revisa cada hora, en este orden, si cada tarea ya terminó bien en su periodo; si no, la corre.
// 'cada': 'hora' (una vez por hora), 'dia' (desde las 00:00 de hoy, o desde 'desde_hora' si la tiene) o 'semana'
// (desde el último martes a las 00:00), en hora de El Salvador.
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
        'plantillas:actualizar' => ['cada' => 'semana', 'depende' => []],
        'csv:proximos' => ['cada' => 'dia', 'depende' => []],
        // Córners, tarjetas y remates de los partidos ya jugados, cada mañana (desde las 6:00), para que el historial
        // y las apuestas los marquen al día siguiente sin esperar a csv:importar. Sin pendientes no descarga nada.
        'csv:recientes' => ['cada' => 'dia', 'desde_hora' => 6, 'depende' => []],
        'pronosticos:generar' => ['cada' => 'dia', 'depende' => ['csv:importar', 'datos:actualizar', 'csv:proximos', 'csv:recientes']],
        // Fase 6A: resumen del día por Telegram desde las 6:00, después de los pronósticos (solo el de hoy, una vez)
        'telegram:resumen' => ['cada' => 'dia', 'desde_hora' => 6, 'depende' => []],
        'historial:marcar' => ['cada' => 'dia', 'depende' => ['csv:importar', 'datos:actualizar', 'csv:recientes']],
        // Fase 5: liquida las apuestas con lo que acaba de marcar el historial
        'apuestas:liquidar' => ['cada' => 'dia', 'depende' => ['historial:marcar']],
        // Fase 5, paso 6: práctica automática con las cuotas nuevas de csv:importar y los resultados ya marcados
        'practica:automatica' => ['cada' => 'semana', 'depende' => ['csv:importar']],
        // Resultado final sin esperar al día siguiente: si no hay partidos pendientes, no consulta nada
        'resultados:recientes' => ['cada' => 'hora', 'depende' => []],
        // Copas: "Si jugaran como en sus ligas" de los partidos por jugar y, de los ya jugados, lo que pasó (solo si
        // hay datos reales). Solo presentación, tabla aparte; no gasta consultas.
        'referencia:ligas' => ['cada' => 'dia', 'depende' => ['csv:importar', 'datos:actualizar', 'csv:recientes']],
        // "Cómo llegan": lo que esperaba el modelo en los partidos jugados sin pronóstico (solo presentación; una
        // tabla aparte que solo lee el reporte). Solo calcula los nuevos; va al final porque es lo menos urgente.
        'esperados:pasados' => ['cada' => 'dia', 'depende' => ['csv:importar', 'datos:actualizar', 'csv:recientes']],
        // Copia de seguridad de la base, al final de todo (config/respaldos.php). Si falla, se reintenta la hora siguiente.
        'base:copia' => ['cada' => 'dia', 'depende' => []],
    ],

    // resultados:recientes: partidos con pronóstico que empezaron hace más de 'horas_despues' horas (y menos de
    // 'horas_maximo') y aún no tienen resultado. Pasado ese tiempo los trae datos:actualizar, como siempre.
    'resultados_recientes' => [
        'horas_despues' => 2,
        'horas_maximo' => 24,
    ],

    // Arranque: cuánto esperar a que la base de datos responda (después de un corte de luz tarda en arrancar)
    'espera_base' => [
        'segundos_maximo' => 90,
        'cada_segundos' => 3,
    ],

];
