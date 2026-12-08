# CLAUDE.md — Sistema de análisis de partidos

Instrucciones del proyecto para Claude Code. Léelas completas antes de cada tarea.

## Qué es

Sistema web multiusuario que analiza partidos de fútbol antes de jugarse (estilo Previa90) y genera
pronósticos con nivel de confianza, armador de folds, registro de apuestas e historial de aciertos.
Más adelante se agregan NBA, NFL y UFC como módulos.

## Stack

- Laravel 12 + PHP 8.3+, PostgreSQL, Docker Compose.
- Desarrollo: Windows 11 + WSL 2 (Ubuntu), proyecto en `~/proyectos/`.
- Producción: Raspberry Pi 5 (8 GB, ARM64) con el mismo `docker-compose.yml`, publicado con Tailscale Funnel.
- Las imágenes Docker deben funcionar en amd64 y arm64.
- Diseño mobile-first (se usa sobre todo desde el celular). Interfaz en español.
- Zona horaria de la app: `America/El_Salvador`. La API entrega fechas en UTC: guardar en UTC, mostrar en hora local.

## Reglas de oro (no negociables)

1. **El modelo NUNCA usa cuotas de casas de apuestas.** Todo pronóstico sale solo de datos de fútbol.
   - Las cuotas (Bet365, desde API-Football o los CSV) se guardan en una tabla aparte (`odds_reference`).
   - Las clases del modelo no pueden leer esa tabla. Solo la capa de presentación la muestra, en el recuadro punteado
     "Cuotas de referencia" del reporte (al final de la columna derecha; "Solo para medir después. El modelo no las
     usa."). Ese recuadro solo muestra la cuota: no la compara con el modelo ni opina (decisión del usuario, 2026-12-03).
   - Las cuotas que el usuario anota en sus apuestas (Fase 5) van solo a las tablas de apuestas (`bets`,
     `bet_selections`): sirven para medir la ganancia, nunca se comparan con la probabilidad ni recomiendan apuestas.
   - Si alguna vez una tarea pide mezclar cuotas en el cálculo, detente y avisa.
2. **La IA (si se agrega) solo explica lo que el modelo ya calculó.** Nunca calcula ni cambia probabilidades.
3. **Nunca subir secretos.** La API key va en `.env`. `.env` está en `.gitignore`. Nunca escribir claves en el código ni en commits.
4. **Respetar la cuota de la API.** Toda llamada pasa por un solo servicio que cuenta consultas y bloquea al llegar al límite.

## Guía de estilo de la interfaz (2026-12-04)

Tema oscuro propio (aprobado por el usuario). Solo presentación: no toca el modelo, los niveles, las tareas ni la regla
de las cuotas. No copiar colores ni logos de Bet365.

- **Colores** (`tailwind.config.js`): `fondo` #0E1116, `tarjeta` #171B22 con borde `borde` #222832, `fila` #1F242D,
  `menu` #12161C; texto `texto` #E8EAED, `secundario` #9AA3AE, `apagado` #7C8591; acento `acento` #5EEAD4 (turquesa);
  `ambar` #FBBF24 (avisos, ✗, "Bet365: …"); `peligro` #F87171 (borrar, quitar). Barra 1X2: local #5EEAD4, empate
  #4B5563, visita #F59E0B.
- **Contraste 4.5:1 como mínimo.** `apagado` solo sobre `fondo`, `tarjeta` o `menu`: sobre `fila` o la insignia Baja no
  llega (4.2 y 3.8); ahí va `secundario`.
- **Niveles** (`x-nivel`): Alta fondo turquesa y texto `fondo`; Media-alta turquesa al 14 % con borde al 50 % y texto
  turquesa; Media fondo #3A2F14 y texto ámbar; Baja fondo #262B33 y texto `secundario`. Mayúsculas, 11 px, negrita,
  ancho mínimo 78 px.
- **Letras:** Inter para el texto y Space Grotesk para los títulos (`font-titulo`; h1 y h2 la llevan solos), de Google
  Fonts (`layouts/_fuentes`). Radios: 14 px las tarjetas (`rounded-tarjeta`), 10 px las filas (`rounded-fila`).
  Botones y enlaces que se tocan: 44 px de alto como mínimo (`min-h-boton`).
- **Formularios:** `resources/css/app.css` pone oscuros todos los campos aunque la vista no les ponga clases. En una fila
  con campo y botón: `flex-1 min-w-0` al campo y `shrink-0` al botón (si no, la página se sale en el celular).
- **Ancho (2026-12-04):** contenedor `max-w-pagina` (1680 px) centrado, con 32 px a los lados en PC (`md:px-8`) y 16 en
  el celular.
- **Menú:** barra fina arriba (48 px): punto turquesa y nombre a la izquierda; pestañas Partidos, Historial, Apuestas y
  Mi fold (la activa con raya turquesa de 2 px abajo; Mi fold con un globito con las selecciones del fold en armado,
  `FoldEnArmado::cuantas`); a la derecha, el usuario con "▾" (perfil, administración, salir). En el celular, las
  pestañas van en el menú fijo de abajo con iconos SVG (`x-icono`), no en una hamburguesa.
- **Filtros de la lista (en una fila; en el celular se acomodan en varias):** segmentado "Hoy y mañana / 7 días /
  14 días" (`dias` = 2, 7 o 14), menús Alpine "Liga: Todas ▾", "Mercado: Todos ▾", "Nivel: Media-alta o más ▾" y
  "Hora: Todas ▾" (2026-12-05: Temprano antes de 9:00, Media mañana 9:00 a 12:00, Mediodía y tarde desde 12:00, en hora
  de El Salvador; rangos en `presentacion.horas`; `hora` en la URL) y las casillas "Ocultar casi seguras" y "Solo los
  que faltan" (esconde los que ya empezaron; apagada; `faltan=1`). Los dos filtros nuevos valen para las dos vistas y
  no tocan "Mi fold" ni "Anotar". El segmentado "Partidos / Mejores opciones" va a la derecha del título. Debajo de
  1536 px, menos relleno (`px-2.5`), el valor de cada menú se corta a 7.5rem y "Nivel" dice "Media-alta" (sin "o más"):
  así todo cabe en una fila a 1280 con los valores por defecto y los normales (con todos los valores largos a la vez,
  la última casilla baja a otra fila). Un menú que no cabe a la derecha del botón se abre hacia la izquierda.
- **Lista:** tarjetas en cuadrícula `repeat(auto-fill, minmax(min(290px, 100%), 1fr))`: 5 a 1600 px, 4 a 1280, 1 en el
  celular. Cada tarjeta: liga y hora, equipos, "Favorito: X (74 %)" o "Partido parejo", barra 1X2 de 6 px (si no cabe,
  se corta el nombre, nunca el porcentaje), tres cuadritos Goles / Córners / Tarjetas esperados (total grande y
  "(2.8 – 0.9)" local – visita chiquito debajo; córners y tarjetas solo si están guardados en `details.conteos`: en copas, solo Goles)
  y un cuarto, "Ambos marcan" (2026-12-06, `CabeceraDelPartido::ambos`): la probabilidad del Sí del pronóstico vigente
  y debajo "Sí · Baja" (su nivel guardado), neutro, solo un dato (`AYUDA_AMBOS`: "Dato del modelo, no recomendación.
  Llega como máximo a Media (precaución)."); sin ese mercado, no sale. Los 4 caben en una fila a 390, 1280 y 1600
  (títulos de 10 px, cuarta columna 1.35 veces más ancha). Las 2 mejores opciones
  de Bet365, "Otros datos (N) ▾" plegado (lo de un solo equipo) y el aviso de bajas. Toda la tarjeta lleva al reporte
  (enlace estirado; lo que se toca dentro va con `relative z-10`). La tarjeta no muestra "Mayor número" de córners
  (`presentacion.fuera_de_la_tarjeta`; sigue en el reporte). Partido terminado: insignia blanca "Final: 2-1" y cada
  opción con ✓ (turquesa) o ✗ (ámbar). Copa sin opciones con nivel mayor que Media (2026-12-05): "En copas el nivel máximo
  es Media (faltan alineaciones). Ver con Nivel: Media", enlace que cambia solo ese filtro. Igual con Mercado "Ambos
  equipos anotarán" y un nivel mayor que Media, si la lista queda vacía (2026-12-06): arriba, "Este mercado llega como
  máximo a Media (precaución). Ver con Nivel: Media".
- **Días desplegables** (2026-12-05, vista Partidos; `DiasDeLaLista`, Alpine `diasDeLaLista` en `resources/js/app.js`):
  un bloque por día en hora de El Salvador. Encabezado que se toca entero, flecha SVG (`x-icono nombre="chevron"`, gira
  al abrir; no ▶/▼, que algunos navegadores pintan como emoji), "Hoy · sábado 5 dic" / "Mañana ·
  domingo 6 dic" / "Lunes 7 dic" y, a la derecha, "14 partidos · 9 Alta · 8 terminados" (sin terminados, esa parte no
  sale; Alta = partidos con alguna opción Alta de Bet365 en la tarjeta, con los filtros de ahora). Abierto: hoy; si
  todos los de hoy terminaron (o hoy no queda ninguno), también el siguiente día con partidos por jugar. Barra de chips
  fija debajo del menú ("Hoy", "Mañana", "Lun 7"; se desliza de lado en el celular; el chip tocado abre el día y baja
  hasta él; queda marcado el día que se ve) y botones "Abrir todos" / "Cerrar todos". Los filtros se aplican antes:
  los números cambian y un día sin partidos no sale (ni su chip). Lo abierto se guarda en `localStorage`
  (`partidos-dias-abiertos`) solo para el día de hoy. No cambia las tarjetas. Los menús de filtros van por encima de
  la barra de días (`z-[35]`; la barra es `z-30`, el menú de arriba `z-40`) y se cierran al tocar fuera, al hacer scroll
  o al tocar un chip (evento `cerrar-menus`).
  **Orden dentro del día** (2026-12-06, `DiasDeLaLista::ordenar`): por hora de inicio (hora de El Salvador); a la misma
  hora, por liga (`presentacion.orden_de_ligas`: Premier League, La Liga, Serie A, Bundesliga, Ligue 1, Champions; las
  demás después, por nombre) y por nombre del local. Vale con cualquier filtro. El menú "Liga" va en ese mismo orden.
  Separador de hora: la primera tarjeta de cada tanda lleva una etiqueta chica ("11:30") sobre su borde de arriba
  (`data-hora`; una fila entera por hora dejaba una tarjeta por fila a 1280). Las opciones dentro de cada tarjeta y la
  vista "Mejores opciones" siguen por nivel y "sobre lo normal".
- **Primero lo que se apuesta en Bet365** (2026-12-04, `presentacion.en_bet365`, `TiposDeMercado::enBet365`): resultado
  final, doble oportunidad, goles totales, ambos anotarán, córners, tarjetas, remates y remates al arco totales, "Mayor
  número" (córners, tarjetas, remates y remates al arco), ambos recibirán tarjetas, goleador y marcador correcto. Lo de
  un solo equipo (goles, córners, tarjetas, remates y remates al arco) y el doblete van después, en "Otros datos", con
  "Bet365 ofrece una sola línea por equipo (la elige la casa): revisa si coincide." Vale para la tarjeta, la vista
  "Mejores opciones" y "Confianza por mercado" del reporte; dentro de cada parte, el orden de siempre (nivel y sobre lo normal).
  Solo cambia el orden en pantalla.
- **Reporte (2026-12-04):**
  - Cabecera grande. Izquierda: liga, jornada, fecha y hora; "Local vs Visita" grande; "Final: 2-1" si terminó; barra
    1X2 de 10 px con los tres % debajo; insignias "Favorito: X" (o "Partido parejo"), estado de las bajas, árbitro y
    campo neutral; botones "Anotar apuesta" (turquesa lleno), "Agregar al fold" y "Crear apuesta" (borde turquesa). Derecha (solo en
    `xl`): "Lo que se espera" (`partidos/_lo_que_se_espera`), tabla con filas Goles, Córners, Tarjetas, Remates y Remates
    al arco y columnas Total, local y visitante, con 1 decimal, de lo guardado en el pronóstico (`expected_home/away` y
    `details.conteos`, vía `CabeceraDelPartido::de`; nada se calcula en la vista). Las filas sin dato no salen (copas:
    solo Goles). Última fila "Ambos marcan" (el % del Sí y "Sí · Media") con la ayuda debajo, solo si está guardado. Nota: "Cuántos se esperan en promedio. El % de cada opción dice qué tan seguro es pasar esa línea." En
    el celular la misma tabla va en una tarjeta justo arriba de "Confianza por mercado".
  - En `xl` tres columnas (`320px | flexible | 330px`). Izquierda: "En resumen" (también córners y tarjetas
    esperados), Bajas (el formulario del administrador va plegado en "Marcar una baja") y "Cómo llegan" (2026-12-05,
    maqueta "Cómo llegan · pasó contra esperado"): una tabla por equipo con sus últimos 5 (el más reciente arriba).
    "Partido": cuadrito G/E/P, marcador y rival; debajo F / M / D (puesto del rival en el tercio de arriba, del medio o
    de abajo de su tabla de liga justo antes de ese partido, `FuerzaDelRival` con `TablaDeLiga::enFechas`; en copa, su
    propia liga; "—" sin tabla o con menos de 5 partidos jugados), casa o visita y MT (medio tiempo). Córners, Tarj.,
    Rem. y Al arco con el total del partido: grande lo que pasó (`fixture_stats`) y chico lo que esperaba el modelo
    (`EsperadosPasados`); turquesa si pasó más, si no normal; "—" sin datos. Abajo, "Hoy se espera" (del pronóstico
    vigente). Debajo de cada equipo, "Antes: Champions hace 3 días · Después: Real Madrid (Champions) en 3 días"
    (2026-12-05, `Calendario`; solo hay calendario de ligas y Champions, y la leyenda lo dice). Chip ámbar "posibles
    rotaciones" (`x-rotaciones`) si, a 4 días o menos, el siguiente es de otra competición o el anterior fue de otra
    competición importante (`presentacion.calendario`: Champions, Europa League, Conference League, Mundial de Clubes y
    copas nacionales de cuartos en adelante, por el nombre de la ronda; las demás quedan listas para cuando haya
    datos), con "Aviso por calendario: las rotaciones se confirman con las alineaciones (1 hora antes)" debajo. El chip
    también va en la tarjeta de la lista (el aviso, al pasar el mouse) y en `/historial`, "Más detalles", "Posibles
    rotaciones y los demás" (Con rotaciones contra Otros, como la de derbis; solo para medir). Al tocar una fila (o clic, Enter o espacio; Alpine, sin depender del mouse) se abre debajo el detalle:
    rival, "puesto 6 de 20", local o visita, competición y los números del equipo a favor – en contra ("Córners 7–3 ·
    Tarjetas 1–2 · …", "—" sin datos; también "· Faltas 15–11": las faltas solo van aquí y en "Esta temporada", el modelo no las calcula); tocar otra vez lo cierra. Lo esperado de un partido pasado: su pronóstico guardado antes del inicio (`PronosticoVigente`); si no
    tiene, el modelo vigente con corte al inicio del día del partido (solo datos de antes, como los exámenes), guardado
    en `esperados_pasados` (aparte de `predictions`; no lo leen el historial, el fantasma, `dinero_real` ni la lista:
    `EsperadosPasadosTest`). `esperados:pasados` lo llena (607 partidos de esta temporada en ~4 min la primera vez;
    después solo los nuevos) y corre cada día con `ponerse-al-dia`, al final. Debajo, "Esta temporada · Local en casa
    vs Visita fuera" (2026-12-05, `CasaYFuera`, `partidos/_casa_y_fuera`): partidos de liga de la temporada actual antes
    de este; promedio por partido a favor – en contra de goles, remates, al arco, córners, tarjetas y faltas
    (`fixture_stats.fouls`, solo aquí: el modelo no las usa), 1 decimal; número chico si un dato tiene menos partidos;
    con menos de 4, "pocos datos" en gris (`presentacion.casa_y_fuera`). Centro: "Lo destacado" (2026-12-05,
    `LoDestacado`, `partidos/_lo_destacado`): hasta 5 frases armadas con reglas fijas (`presentacion.destacado`), cada
    una con su número de partidos; sin ninguna, no sale. Frecuencia en casa o fuera con las líneas por equipo de
    `rango_de_lineas` (75 % o más, o 25 % o menos, 6 partidos, 20 puntos o más lejos de la liga), puesto en la liga
    por promedio (top 3, top 5 o los 3 con menos), xG por remate (3 más altos o más bajos), racha actual de 4 o más
    (todas las competiciones) y medio tiempo perdiendo o ganando (liga, esta temporada y la anterior, 8 casos, 15
    puntos lejos de la liga). Una por tipo y equipo, máximo 2 por tipo. Después, "Confianza por mercado". Derecha: tabla "Goles · Más/Menos
    de" (1.5, 2.5, 3.5), "Marcador más probable" (los 3 primeros) y "Cuotas de referencia" (recuadro punteado,
    `partidos/_cuotas`). En el celular, una columna: resumen, opciones, bajas y cómo llegan, y los números (con `order`;
    la columna izquierda es `contents` hasta `xl`).
  - "Confianza por mercado": pestañas "Lo que hay en Bet365" / "Otros datos (N)". Un recuadro por mercado
    (`partidos/_caja_de_mercado`, datos de `ConfianzaDelPartido::porMercado`) con el nombre una sola vez arriba y, en
    goles, córners, tarjetas, remates y remates al arco, "10.3 esperados" (`ConfianzaDelPartido::esperados`). Orden de
    las cajas de Bet365 = orden de `presentacion.en_bet365`: Resultado final, Doble oportunidad, Goles, Ambos equipos
    anotarán, Tiros de esquina, Tarjetas, Ambos equipos recibirán tarjetas, Remates al arco, Remates, Anotará en
    cualquier momento y, al final, los "Mayor número" (en "Otros datos", por tipo de mercado y mejor opción); 2 recuadros por fila desde `2xl`
    (1536 px; a 1280 quedaban de ~250 px y las opciones se partían), uno por fila debajo. 3 filas por recuadro y "Ver N
    más"; las Baja, detrás de su botón.
  - **Derbis y duelo directo** (2026-12-05, `DueloDirecto`, `partidos/_duelo_directo`): lista editable de derbis y
    clásicos en `presentacion.derbis` (nombres como están guardados). En ellos, chip ámbar "Derbi" en la tarjeta de la
    lista y "Duelo directo" a la vista debajo de "En resumen"; en los demás, plegado en "Más datos" ("Duelo directo
    (N)"). Últimos 10 enfrentamientos de todas las competiciones guardadas, desde 2021/22 (fecha, marcador, MT, en
    negrita el ganador), rachas ("5 victorias seguidas de Arsenal", "Arsenal no pierde desde mayo de 2022 (8 duelos)",
    empates seguidos) y promedios de goles, córners y tarjetas del partido. En `/historial`, "Más detalles": "Derbis y
    los demás" (Derbis contra Otros, las columnas de "Por nivel"); solo para medir, el modelo no los trata distinto.
  - **Copas: En su liga, En esta Champions y referencia** (2026-12-07; en los partidos de copa reemplazan a "Esta
    temporada"). Solo presentación: no cambian el modelo cruzado, los niveles, el fantasma ni Telegram.
    - "En su liga" (`EnSuLiga`, `partidos/_en_su_liga`): la liga de cada equipo con la regla del cruzado
      (`FuerzaEnSuLiga::ligaDe`, sin calcular fuerzas), temporada de ese partido, jugados antes del inicio. Goles,
      córners, remates, al arco y tarjetas por partido, a favor – en contra: el local en casa y la visita fuera ("Ver
      todos" cambia a todos sus partidos), al lado del promedio de su liga (locales en casa, visitas fuera o cada equipo
      en todo). "—" y "sin datos de su liga" si su liga no trae el dato (las `new/` solo traen el marcador). Chip ámbar
      "Ligas distintas: los números no se comparan directo". Al 2026-12-07, de los 36 de la Champions: 29 con todo, 3
      solo goles (LASK, Bodø/Glimt, Viking) y 4 sin liga (Sabah, Shakhtar, Slavia, Slovan).
    - "En esta Champions" (`EnEstaCopa`, `partidos/_en_esta_copa`; el nombre corto de la copa): sus partidos anteriores
      en esa competición y temporada (G/E/P, marcador, rival, casa/fuera/neutral, MT, fecha) y goles por partido.
      Córners y remates: "—" (sin datos de copa en el plan gratis). Arriba de la lista de cada equipo (2026-12-07),
      "Más de 1.5 goles: X de N · Más de 2.5 · Ambos marcaron · Marcó · No recibió gol" con el marcador de 90 minutos
      de esos mismos partidos (N = los de la tarjeta; con N = 0 no sale) y al pie "Solo información: no cambia las
      probabilidades ni el nivel." Nada fuera del reporte lee `EnEstaCopa` (`EnSuLigaTest`).
    - "Si jugaran como en sus ligas" (`ReferenciaDeLigas`, `partidos/_referencia_ligas`): cada equipo = (lo que hace a
      favor en su liga + lo que recibe el rival en la suya) / 2, con el local en casa y la visita fuera; el total, la suma.
      Goles, córners, remates, al arco y tarjetas. Sin nivel, sin probabilidades, sin "+", con "Referencia sin ajuste
      por fuerza de liga: no es pronóstico". Se guarda en `referencia_ligas` (aparte, como `esperados_pasados`) con
      `referencia:ligas` (diaria en `ponerse-al-dia`, antes de `esperados:pasados`; partidos de copa de los próximos 7
      días, `presentacion.referencia_ligas`; hasta el inicio, después queda fija) y, ya jugado, lo que pasó solo si hay
      datos reales (en la Champions con el plan gratis, solo goles). Ni el modelo, el historial, el fantasma,
      `dinero_real`, Telegram ni las apuestas la leen (`EnSuLigaTest`). Es para revisar en enero si sirve.
    - Tarjeta de la lista (copas): debajo de los cuadros, "Ref. ligas: 🚩 9.7 · 👟 27.3 · 🎯 9.8" de lo guardado, solo
      si hay datos.
    - **Acomodo en copa (2026-12-07, solo presentación):** en `xl` las tres tarjetas de copa van en una fila debajo de
      "Confianza por mercado", en el centro y la derecha (`data-copa-abajo`; la columna izquierda ocupa las dos filas con
      `xl:grid-rows-[auto_1fr]`): 3 columnas desde `2xl`; a 1280, "En su liga" y al lado las otras dos apiladas. En el
      celular, el mismo orden de antes (después de "Cómo llegan"). Las tarjetas de córners, tarjetas, remates y remates al
      arco que solo dirían "Sin datos." se juntan en una línea arriba de "Más datos": "Córners, tarjetas y remates: sin
      datos de copa. Mira «Si jugaran como en sus ligas»" (enlace a `#referencia-ligas`). Con bajas marcadas, la
      referencia dice "No cuenta las bajas marcadas." Las páginas de liga no cambian (`ReporteDelPartidoTest`).
    - "Datos que faltan" (liga y copa): con bajas marcadas a mano, "Lesionados y sancionados (marcadas a mano: N)".
    - **PDF "Forma reciente"** (2026-12-07, `php artisan reporte:forma AAAA-MM-DD`; `FormaReciente`,
      `reportes/forma`, dompdf): los partidos de copa de ese día (hora de El Salvador), uno por página y por hora. De
      cada equipo, sus últimos 5 de liga (como "Cómo llegan": fecha, rival, casa/fuera, marcador y córners, tarjetas,
      remates y al arco a favor – en contra; `FormaDelEquipo::ultimos` con `tipo` = 'liga') y sus últimos 5 en esta copa
      (como "En esta Champions": marcador y MT; córners, remates y tarjetas "—"), con el promedio de cada tabla (entre
      paréntesis, partidos con el dato si faltó en alguno). Ligas `new/`: "—" y "su liga solo trae el marcador". Sin
      cuotas, probabilidades ni niveles; sin consultas a ninguna API. Se guarda en `storage/app/reportes/forma-AAAA-MM-DD.pdf`
      (`presentacion.reportes.carpeta`, en `.gitignore`); sin partidos de copa ese día, no genera nada. Nada del modelo,
      el historial, Telegram ni las apuestas lo lee (`ReporteFormaTest`).
  - Debajo, "Más datos del partido" (en PC, 3 columnas): xG, tabla, fuerza o tipo de cambio, goles, córners, tarjetas,
    remates, remates al arco, goleadores, patrones, rachas, datos que faltan y árbitro (administrador).
  - **Rango completo de líneas** (2026-12-04, `Services/Presentacion/RangoDeLineas`, parcial `partidos/_rango_de_lineas`):
    en goles, córners, tarjetas, remates y remates al arco, una tabla del total y una por equipo con Más % y Menos % por
    línea. Rangos en `presentacion.rango_de_lineas`: goles total 0.5-5.5 y por equipo 0.5-3.5; córners total esperado
    ±4 (al menos 6.5-13.5) y por equipo 2.5-8.5; tarjetas total 1.5-7.5 y por equipo 0.5-3.5; remates ±5 y remates al
    arco ±3 (total y por equipo). Se calcula en pantalla con los esperados guardados y las mismas fórmulas
    (`MercadosDeGoles` con Dixon-Coles, `MercadosDeConteo`); en las 2,112 líneas guardadas de la 2.6.1 da lo mismo que
    lo guardado (diferencia máxima 0.0002, el redondeo). Las líneas que el modelo guarda muestran su probabilidad y su
    nivel guardados (el chip solo si es Media o más; Baja va sin chip); las demás, "sin nivel". Arriba: "Las líneas sin nivel son solo para ver el rango: el modelo no las
    ha probado." Fila más pareja (más cerca de 50 %) resaltada; córners y tarjetas totales con la traducción ámbar de
    Bet365. Se ven las líneas alrededor de la más pareja (5 en el celular, 7 en PC: `rango_de_lineas.en_el_celular` y
    `en_pc`) y "Ver todas las líneas (N)". **No se guarda** (nada en
    `prediction_markets`), no cambia la huella y no llega a la lista, el fantasma, el historial ni `dinero_real`
    (`RangoDeLineasTest` lo comprueba).
- **Nivel Baja oculto** detrás de "Ver también las de nivel Baja (N)" (reporte, anotar en real y agregar al fold).
- **Opción** (`x-opcion` en la lista, datos de `ConfianzaDelPartido::fila`): nivel y mercado (pequeño) en una línea,
  opción en negrita, nota, línea de Bet365 en ámbar y "sobre lo normal"; a la derecha, porcentaje y ✓/✗
  (`x-resultado-de-opcion`). En el reporte, `x-opcion-en-caja` (sin el mercado, que va en el recuadro): nivel, opción,
  nota (ámbar o "Pierdes con empate"), porcentaje con "+14 sobre lo normal" pequeño debajo, ✓/✗ y, si el partido no
  ha empezado, botón "+" de 44 px que agrega la opción a Mi fold con la acción que ya existía (`POST
  /partidos/{id}/fold`, con `volver_al_reporte`: vuelve al reporte con "Agregada al fold: … Mi fold: N."; si su partido
  ya está en Mi fold, se suma a esa pata como otra condición). Los nombres salen de `NombreDeOpcion::partes` (los códigos internos no cambian):
  Resultado final (equipo o Empate); Doble oportunidad "A o Empate" / "Empate o B" / "A o B" con la nota de cuándo se
  pierde; Goles · Más/Menos de; Ambos equipos anotarán (Sí/No); "{equipo} · Anotará"; "{equipo} · Goles Más/Menos de";
  Tiros de esquina, Tarjetas, Remates y Remates al arco (total, "{equipo} · dato" y "dato · Mayor número", con Empate);
  Ambos equipos recibirán tarjetas; Anotará en cualquier momento (goleador); Marca 2 o más goles; Marcador correcto.
- **Líneas de Bet365** (`Services/Presentacion/LineaDeBet365`, con pruebas): solo córners y tarjetas **totales del
  partido**. Bet365 tiene una línea principal con .5 ("Tiros de esquina - 2 opciones", "Número de tarjetas en el
  partido") y alternativos con líneas enteras y "Exactamente" aparte. "Más de 9.5" → "(10 o más)" y en ámbar, corto, "Bet365:
  9.5 · alternativos: Más de 9"; "Menos de X.5" → "(X o menos)" y "Bet365: X.5 · alternativos: Menos de X+1". En las tablas del reporte (celdas estrechas): "En alternativos: Más de 9" y una nota debajo. Goles, remates y
  todo lo de un solo equipo no se traducen (Bet365 usa .5).
- **`/historial` (2026-12-05, solo presentación):** responde, en orden, ¿le atina el modelo?, ¿en qué más y en qué
  menos? y ¿qué pasó en los últimos partidos? Arriba, 4 cuadros (2 por fila en el celular): opciones marcadas, acierto
  en Alta y en Media-alta ("% real" grande y "el modelo esperaba X %") y avance hacia dinero real (una barra por tipo,
  Ganador y Goles totales, con las apuestas del fantasma de `AvanceHaciaDineroReal`, "Se decide en junio de 2027"; no
  cambia con los filtros). Filtros en una fila: Periodo (7 días / 30 días / Temporada = desde el 1 de julio), Liga,
  Mercado (nombres de Bet365) y Nivel mínimo (por defecto Media o más; "Todos" suma Baja). Tablas "Por nivel" y "Por
  mercado" (`historial/_aciertos`, `ResumenDelHistorial`): Opciones, Acertó, % real, % esperado y Diferencia con color
  (turquesa igual o arriba, ámbar hasta 5 puntos abajo, `peligro` más abajo; "pocos datos" en gris con menos de 30
  opciones; `presentacion.historial`); en el celular el nombre va en su propia línea para que la tabla quepa.
  "Últimos partidos" (`UltimosPartidos`): una sola rejilla como la lista (5 a 1600, 4 a 1280, 1 en el celular, sin
  huecos entre días; día y hora en cada tarjeta), del más nuevo al más viejo, con el final y sus opciones (chip, ✓ / ✗ /
  ⏳ y la nota de espera), en el orden de la lista (nivel y "sobre lo normal", `MejoresOpciones::puntaje`) y con
  "Ocultar casi seguras" encendido por defecto (`casi=0` las muestra; no cambia los números de arriba); toda la tarjeta
  lleva al reporte. Debajo del marcador, lo real y lo esperado (`NumerosDelPartido`, de `fixture_stats` y
  `details.conteos`): "Córners 12 (9.4) · Tarjetas 5 (4.2) · Remates 27 (24.1) · Al arco 9 (8.7)", el real en turquesa
  si pasó de lo esperado y en gris si no (sin rojo); en copas, solo lo real; si aún no llega (ligas con CSV), "⏳
  córners, tarjetas y remates llegan 1 o 2 días después". Lo de antes (versión, margen de error, Brier, bajas, ligas,
  últimas corregidas) va plegado en "Más detalles"; "Fuera de tiempo" queda visible abajo ("Ninguno." si está vacío).
  Los números salen de `LectorDelHistorial` (`PronosticoVigente` y el candado de fuera de tiempo), sin cambiar cómo se
  cuenta.
- Revisión en el navegador: a 390, 1280 y 1600 px, nada se sale de la pantalla y la lista muestra 4 tarjetas por fila a
  1280 y 5 a 1600 (Playwright, base de prueba aparte).

## Estilo de código

- Comentarios cortos, en español sencillo y fáciles de entender.
- No poner nombres de personas (autor, integrantes) en el código ni en comentarios.
- Código claro antes que ingenioso. Servicios pequeños con una sola responsabilidad.
- Tests (Pest o PHPUnit) para el motor de cálculo: Poisson, confianza, folds.
- Las pruebas nunca usan claves reales ni salen a internet (2026-12-06): `phpunit.xml` deja vacías (con `force`) las
  claves de Telegram, football-data.org y API-Football; `tests/TestCase.php` pone `Http::preventStrayRequests()` y
  se niega a correr con la configuración en caché (`php artisan config:clear`). Lo que necesita HTTP usa `Http::fake`
  (`AislamientoDePruebasTest`).

## Fuentes de datos

### API-Football (api-sports.io)
- Base: `https://v3.football.api-sports.io`, header `x-apisports-key`.
- La misma clave sirve para las otras APIs de API-Sports (basketball, american-football, mma).
- Plan gratis: 100 consultas/día por API, se reinicia a las 00:00 UTC (6:00 p. m. hora de El Salvador).
  Luego se pasará al plan Pro (7,500/día). El límite debe ser configurable en `.env`.
- Verificar con `/status` qué temporadas permite el plan antes de cargar datos.
- Obtener los IDs de ligas con `/leagues` (no inventarlos) y guardarlos en la tabla de competiciones.

### CSV de football-data.co.uk
- Partidos con remates, remates a puerta, córners, faltas y tarjetas de las ligas europeas principales.
- Se descargan una vez por semana. Las columnas de cuotas se ignoran (excepto las de Bet365, que van a `odds_reference`).
- Ahorran consultas: córners, remates y tarjetas salen de aquí cuando la liga está cubierta.

### Fuentes descartadas
- UEFA.com no se usa como fuente: sus términos prohíben recopilar su contenido en bases de datos, bajarlo con programas
  automáticos y usarlo para desarrollar modelos (revisado el 07/12/2026).

### Tareas programadas: ponerse al día (2026-12-03)
- La laptop no siempre está encendida: el scheduler corre `ponerse-al-dia` cada hora (y una vez al arrancar el
  contenedor `scheduler`, con `--al-arrancar`, que suelta el candado de una corrida cortada por un apagado). En orden: `csv:importar` (semanal, desde el martes 00:00), `datos:actualizar`,
  `plantillas:actualizar` (semanal; ver "Plantillas y elegir al jugador de la baja"), `csv:proximos`, `csv:recientes` (diaria, desde las 6:00), `pronosticos:generar`, `telegram:resumen` (diaria, desde
  las 6:00; ver "Fase 6A"), `historial:marcar` y
  `apuestas:liquidar` (diarias, desde las 00:00) y
  `practica:automatica` (semanal; vuelve a correr si `csv:importar` termina bien después), `resultados:recientes`
  (cada hora), `referencia:ligas` (diaria; copas, solo presentación), `esperados:pasados` (diaria; solo para "Cómo llegan") y `base:copia` (diaria, la última; ver "Copias de
  seguridad"), en hora de El Salvador. Lista y dependencias en `config/tareas.php`; no toca el modelo ni la huella.
- **Arranque seguro (2026-12-04):** antes de correr nada, `ponerse-al-dia` espera a que la base responda (reintenta cada
  3 segundos, máximo 90; `tareas.espera_base`). Si no responde, avisa y la corrida de la hora siguiente lo intenta otra
  vez. Lo pidió un corte de luz: PostgreSQL aún arrancaba cuando corrió `--al-arrancar`.
- **Resultado final más rápido (`resultados:recientes`, 2026-12-04):** cada hora busca los partidos con pronóstico que
  empezaron hace más de 2 horas (y menos de 24) y aún no tienen resultado, solo de las competiciones que trae
  football-data.org (las 5 ligas activas, Champions y Brasileirão) y con su id de esa fuente. Si no hay ninguno, no
  consulta nada; si hay, hace **una sola consulta** (`matches?competitions=...&dateFrom=...&dateTo=...`, todas las
  competiciones y fechas juntas, sin la caché del día), guarda con el mismo sincronizador de `datos:actualizar`, marca el
  historial de esos partidos y liquida las apuestas al momento. Las ligas que solo llegan por CSV siguen igual. Córners,
  tarjetas y remates esperan el CSV, como siempre. Al llegar al límite del día o si la fuente pide esperar (429), no
  es error: lo intenta la hora siguiente. `--ver` muestra los pendientes sin consultar. Valores en
  `tareas.resultados_recientes`. El reporte y la lista dicen "Final: 2-1" (en copas, a los 90 minutos, con la nota de
  prórroga o penales en el reporte).
- **Córners, tarjetas y remates al día siguiente (`csv:recientes`, 2026-12-04):** cada mañana (desde las 6:00, opción
  `desde_hora` de `config/tareas.php`; antes de esa hora sigue el día de ayer) busca en las ligas activas (no las
  `new/`, que no traen esas estadísticas) los partidos ya jugados de la temporada actual a los que les faltan córners,
  tarjetas o remates de algún equipo. Si no hay ninguno, no descarga nada; si hay, baja el CSV de la temporada de esa
  liga y completa solo esos partidos (resultado, estadísticas y cuotas Bet365 aparte en `odds_reference`, como
  `csv:importar`). No toca los que ya están completos ni crea partidos o equipos: eso sigue en `csv:importar` semanal.
  `pronosticos:generar` e `historial:marcar` dependen de ella, así que en la misma corrida se rehacen los pronósticos,
  se marca el historial y se liquidan las apuestas. Descarga de football-data.co.uk: no gasta consultas de ninguna API.
  Los CSV traen los partidos uno o dos días después (al 2026-12-04, viernes, la Premier ya traía el partido del jueves 3).
- La tabla `tareas_programadas` guarda cuándo terminó bien cada tarea: lo hecho en su periodo no se repite. Si falla
  (sin internet, error de la fuente, excepción) no se marca, se anota el error y se reintenta la hora siguiente.
- Dependencias: si `csv:importar`, `datos:actualizar`, `csv:proximos` o `csv:recientes` terminan bien después de los
  pronósticos (por ejemplo, se hicieron sin internet), los pronósticos vuelven a correr; el historial, igual con
  `csv:importar`, `datos:actualizar` y `csv:recientes`.
- Los pronósticos se guardan aunque sea tarde para los partidos que no han empezado; los empezados se saltan.
- Las consultas a API-Football siguen pasando por el contador (bloquea al límite del día). Con el plan gratis estas
  tareas no gastan consultas de API-Football. Las de football-data.org también pasan por el contador (api
  `football-data-org`, freno propio de 200 al día en `FOOTBALL_DATA_ORG_DAILY_LIMIT`; la fuente solo pide 10 por
  minuto): `datos:actualizar` usa 14 al día, `plantillas:actualizar` 6 a la semana y `resultados:recientes` una por hora con partidos pendientes. El panel de
  administración muestra las dos cuentas.
- A mano: `php artisan ponerse-al-dia` (`--ver` solo muestra el estado). Registro en `storage/logs/ponerse-al-dia.log`.
- Todos los contenedores tienen `restart: unless-stopped`: arrancan solos cuando arranca Docker.

### Avisos por Telegram (Fase 6A, 2026-12-06)
- Solo se envían mensajes (sin webhook ni URL pública). Cliente Http de Laravel contra `api.telegram.org` (`sendMessage`
  y `getUpdates`), sin paquetes: `app/Telegram/ClienteTelegram`. `.env`: `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID` y un
  interruptor por aviso (`TELEGRAM_AVISO_DIA`, `TELEGRAM_AVISO_RESULTADOS`, `TELEGRAM_AVISO_FALLOS`), leídos en
  `config/services.php` ('telegram'). Sin token o sin chat no se manda nada: una nota en el log y todo sigue.
- Cada envío: 10 s como máximo y 2 reintentos (solo sin conexión, 5xx o 429). Si falla, nota en el log **sin el token**
  (`ClienteTelegram::sinToken`) y se sigue: un aviso nunca detiene liquidar, la copia ni los pronósticos. Mensajes de
  más de 4000 caracteres se parten entre partidos o entre ligas (un renglón con sangría va con el de arriba; un renglón
  que deja una etiqueta abierta, con el siguiente), y cada parte cierra sus etiquetas (un `<blockquote>` se vuelve a
  abrir en la parte siguiente). Texto en HTML de Telegram, escapado.
- Nada se manda dos veces: tabla `avisos_telegram` (tipo + clave únicos, `App\Telegram\Avisos`). Se anota antes de
  enviar y se borra si el envío falla, para intentarlo después.
- **Canal de solo lectura** (opcional, `TELEGRAM_CANAL_ID`; vacío = sin canal): solo recibe el resumen del día, con
  "Solo información del modelo, no es consejo de apuesta." al final. Cada destino se anota aparte (`dia` el chat,
  `dia_canal` el canal): si uno falla, el otro no se repite. Resultados de apuestas y fallos van solo al chat
  personal, nunca al canal (`Avisos::destino`).
- Avisos:
  - **Resumen del día** (`telegram:resumen`, en `ponerse-al-dia` justo después de `pronosticos:generar`, diaria desde las
    6:00; clave = el día): los partidos de hoy con algún pick Alta o Media-alta de `PronosticoVigente` (sin casi
    seguras). Versión 2 (2026-12-06, `presentacion.telegram`): "☀️ Resumen · lunes 7 dic", "3 partidos · 9 picks
    (8 🟢 · 1 🟡)"; cada liga con su bandera (`presentacion.banderas`, las demás ⚽; nombre corto de
    `calendario.nombres_cortos`: "⭐ Champions") en el orden de la lista; con más de 6 partidos, cada liga en un
    `<blockquote expandable>`. Cada partido una vez ("`13:45` · **Fiorentina – Cagliari**") y debajo, con sangría: lo
    que se espera ("⚽ 2.5 · 🚩 9.3 · 🟨 3.5 · 👟 24.1 · 🎯 8.2", de `CabeceraDelPartido`; lo que falta no sale, en copas
    solo ⚽), hasta 4 picks (la mejor opción de cada tipo de mercado de Bet365 con `MejoresOpciones`, también córners y
    remates totales, sin los "Mayor número" de córners y remates; por puntaje; 🟢 Alta, 🟡 Media-alta) y la primera
    frase de "Lo destacado" ("💡 …", solo información). Copas de ese día y del siguiente sin picks (tope Media): "⭐
    Champions (martes): 7 partidos con opciones Media → ver en la página". Los ya empezados al enviarlo, al final en
    `<blockquote expandable>` "⏱ Ya empezaron (N)" (si son todos, "Todos los partidos de hoy ya empezaron"). Pie: "⚽
    goles · 🚩 córners · 🟨 tarjetas · 👟 remates · 🎯 al arco" y "🟢 Alta · 🟡 Media-alta · Horas de El Salvador". Sin
    ninguno: "Hoy no hay picks Alta ni Media-alta. 😴" (más la línea de copas). Si la laptop se encendió tarde se
    manda igual ese día, una vez; nunca días pasados. Si Telegram falla, la tarea queda pendiente y se intenta la hora
    siguiente (solo el destino que falló). `--ver` muestra el texto tal como se envía (con etiquetas); `--prueba` lo
    manda sin anotarlo en `avisos_telegram`; `--canal` da la versión del canal (con `--prueba`, lo manda al canal); los
    tres aceptan `--fecha=AAAA-MM-DD`.
  - **Resultados de apuestas** (`ResultadosDeApuestas`, después de `apuestas:liquidar` y de `resultados:recientes`):
    las liquidadas en los últimos 3 días aún sin avisar (clave = id de la apuesta), en un solo mensaje, reales y
    práctica aparte ("🏁 Resultados de tus apuestas", "💵 Reales · 1 ✅ 1 ❌", "🧪 Práctica · 1 ✅"): sencilla
    "✅ **Leeds 2-1 Wolves**" con la opción debajo; fold "❌ **Fold de 3** · 2 de 3" (patas ganadas de las que cuentan)
    con cada pata (✅ / ❌ / ↩️, ⏳ si aún espera), partido con marcador y opción; las anuladas no cuentan en el total.
    Una pata de Crear apuesta: "✅ Arsenal 2-0 Spurs · Crear apuesta (2)" y debajo cada condición con el número real
    ("✅ Córners: Más de 6 · hubo 11"). Un solo chat:
    son las apuestas del administrador (el primero por id), porque cada usuario ve solo las suyas.
  - **Fallos** (`FallosDelSistema`, uno por día y motivo): `base:copia` falló; la última copia tiene más de 36 horas o
    no hay ninguna (al final de cada `ponerse-al-dia`); una tarea de `ponerse-al-dia` terminó con error (nombre y el
    último renglón de su salida, 160 caracteres, sin claves del `.env`, dentro de `<code>`). La copia y las tareas `telegram:*` no mandan
    el aviso de tarea.
- Nunca cuotas: `CuotasSeparadasTest` revisa `app/Telegram` y sus comandos (no leen ni muestran cuota, monto ni
  ganancia) y una prueba comprueba que el texto de resultados no lleva la cuota anotada.
- Comandos: `telegram:vincular` (muestra el chat_id de quien le escribió al bot y de los canales donde es
  administrador, con su título; no escribe el `.env`) y `telegram:probar` ("Conexión lista ✅"; `--canal`, al canal).
- Primera vez: crear el bot con @BotFather, poner el token en `.env`, escribirle al bot, `php artisan telegram:vincular`,
  copiar el chat_id en `TELEGRAM_CHAT_ID` y `php artisan telegram:probar`. Canal: agregar el bot como administrador
  del canal, publicar algo en el canal, `telegram:vincular`, copiar su id (empieza con -100) en `TELEGRAM_CANAL_ID` y
  `telegram:probar --canal`.

### Copias de seguridad (2026-12-05)
- `base:copia` (cada día, la última tarea de `ponerse-al-dia`): `pg_dump -Fc` de la base, sin los datos de `examen_*` (sí su
  estructura; se regeneran con `examen:correr`). Pesa ~5.2 MB y tarda ~9 s. Se comprueba con `pg_restore --list`; si
  falla o pesa menos de 1 MB, no se marca como hecha y se reintenta la hora siguiente.
- Carpeta: `BACKUP_DIR` del `.env`, fuera de WSL (en la laptop, `C:\Users\<usuario>\respaldos-analisis`); docker-compose
  la monta en `/respaldos` de los contenedores de PHP. Sin `BACKUP_DIR` no se copia nada (el panel lo avisa). En la Pi,
  apuntarla al disco externo. Nada se sube a internet; la clave va en el entorno de `pg_dump`, nunca en el código.
- Quedan las últimas 7 diarias (`diaria-AAAA-MM-DD.dump`) y 4 semanales (`semanal-AAAA-MM-DD.dump`, la del domingo). Solo
  se borran archivos con esos nombres; nunca otra cosa. Valores en `config/respaldos.php`.
- Panel de administración: fecha y tamaño de la última copia buena; aviso en ámbar si tiene más de 2 días o no hay.
- La imagen de PHP trae `postgresql-client-17` (de apt.postgresql.org), la misma versión que el servidor.
- Prueba real del 2026-12-05: copia restaurada en una base aparte, mismas filas en fixtures, predictions,
  prediction_markets, practica_automatica, practica_automatica_cambios, bets y users, y las mismas 38 tablas.

**Cómo restaurar, paso a paso:**
1. Mira las copias que hay: en Windows, abre la carpeta `respaldos-analisis`; o en la terminal, `ls` de la carpeta de
   `BACKUP_DIR`. Elige una (por ejemplo, `diaria-2026-12-05.dump`).
2. Para las tareas, para que nadie escriba mientras tanto: `docker compose stop queue scheduler`.
3. Restaura: `docker compose exec app php artisan base:restaurar diaria-2026-12-05.dump`. Te pide escribir el nombre
   de la base (`analisis`): si no coincide, no hace nada. Antes de restaurar guarda lo que hay ahora en
   `antes-de-restaurar-AAAA-MM-DD-HHMM.dump` (completa, con `examen_*`), por si te equivocaste de archivo.
4. Vuelve a arrancar las tareas: `docker compose start queue scheduler`. La siguiente hora, `ponerse-al-dia` se pone al
   día con lo que falte desde la fecha de la copia.
5. Las tablas `examen_*` quedan vacías: solo hacen falta para los comandos `examen:*`. Para volver a tenerlas,
   restaura la copia `antes-de-restaurar-…` en otra base o corre `examen:correr` (~1.5 horas, con el modelo congelado).
6. Si algo salió mal: restaura el `antes-de-restaurar-…` igual que en el paso 3. Esos archivos no se borran solos:
   bórralos a mano cuando ya no los necesites.
- Para probar sin tocar nada: `create database analisis_prueba` en PostgreSQL y
  `base:restaurar diaria-… --base=analisis_prueba`; al terminar, `drop database analisis_prueba`.

### Estrategia de caché (obligatoria)
- Tabla de posiciones: 1 vez al día por liga.
- Partidos del día: 1 consulta por fecha.
- Estadísticas de equipo: se refrescan solo si el equipo jugó desde la última descarga.
- Partido terminado: se descarga una sola vez y queda guardado para siempre.
- Historial entre dos equipos (H2H): se guarda y solo se refresca si volvieron a enfrentarse.
- Contador de consultas visible para el administrador.

## Modelo de análisis (fútbol)

### Goles (Poisson)
- Goles esperados de cada equipo = promedio de la liga × ataque propio × debilidad defensiva del rival,
  × factor de localía de la liga para el local.
- Ataque y defensa se calculan con **todos** los partidos del equipo (casa y fuera), no separando casa/visita:
  la localía va en un factor por liga, para no perder la mitad de los datos.
- Ajuste por fuerza del rival: todos los equipos se calculan juntos, así marcar o recibir contra un rival fuerte
  pesa distinto que contra uno débil.
- Más peso a partidos recientes (decaimiento por tiempo) y refuerzo extra a los últimos 5 de cada equipo
  (de cualquier condición). La fuerza del refuerzo se fija con las temporadas de estudio. En la calibración del
  2026-12-02 todo refuerzo (×1.25 a ×3) empeoró el pronóstico: quedó en ×1 (confirmado por el usuario).
- Acercar a la media cuando hay pocos partidos (equipos ascendidos, inicio de temporada).
- Corrección Dixon-Coles para los marcadores bajos (0-0, 1-0, 0-1, 1-1).
- Matriz de marcadores → 1X2, doble oportunidad, más/menos 1.5/2.5/3.5, ambos marcan, goles por equipo,
  marcadores más probables (top 5).
- Ambos marcan se suma de la matriz. Sin Dixon-Coles es igual a P(local ≥ 1) × P(visitante ≥ 1). Se valida con
  datos reales.
- xG: se calcula y se muestra como segunda lectura, sin entrar en la probabilidad oficial hasta validarlo con 2026/27.

### Otros mercados
- Córners, tarjetas, remates y remates a puerta usan el mismo modelo de fuerza que los goles (cuánto genera y concede
  cada equipo, localía por liga), con sus propios parámetros (`config/modelo.php`, calibrados con 2022/23 y 2023/24).
- Distribución: córners, remates y remates a puerta con binomial negativa (necesitan más variación que Poisson);
  tarjetas (amarillas + rojas) con Poisson, porque la calibración no pidió variación extra.
- Árbitro en el reporte (2026-12-05, `ArbitroDeLaTemporada`, `partidos/_arbitro_temporada`): en la tarjeta de
  Tarjetas, sus amarillas y rojas por partido esta temporada (los dos equipos, partidos con datos) y cuántos partidos.
  Solo información.
- Árbitro: desde la versión 2.6.1 **no cambia las tarjetas** (`modelo.arbitro_en_tarjetas` = false): en los exámenes
  no mejoró la Premier y LaLiga nunca se examinó (Fase 4, paso 8). Su factor (historial acercado a la media con 80
  partidos imaginarios) se calcula, se guarda y se muestra solo como información.
- El total de un partido supone que los dos equipos son independientes.
- Córners, tarjetas (por equipo y totales, con datos del árbitro cuando esté designado), remates y remates a puerta.
- Mercados por equipo: equipo marca, goles de un equipo, tarjeta para cada equipo, gana un equipo concreto.

### Copas y partidos entre ligas (modelo cruzado)
- Cada equipo llega con su ataque y defensa medidos en su propia liga (antes de la fecha del partido). Un factor por
  liga hace de "tipo de cambio" entre ligas; cada copa tiene un pequeño ajuste propio de goles y localía.
- Goles esperados = media de las copas × localía (nada en campo neutral) × fuerza en su liga (se traslada el 78 %)
  × factor de su liga ÷ factor de la liga rival.
- Parámetros calibrados el 2026-12-03 con las copas 2022/23 y 2023/24 (`modelo:calibrar-cruzado`). Los factores se
  ajustan solo con copas anteriores al 2024-07-01 y quedan fijos: las copas 2024/25 son examen.
- En 2023/24 acertó el favorito 1X2 el 50.8 % de 779 partidos (sin diferencia entre ligas: 45.8 %; promedio de cada
  copa: 44.9 %). Recalibrado el 2026-12-03 con las copas de América 2022-2024 (versión 2.6, Fase 4 paso 0):
  `acercar_liga` 20 → 5 y `acercar_competicion` 200 → 80. En las copas europeas acertó 51.3 % (antes 51.6 %).
- América y Europa no se cruzan en ninguna copa: los factores de cada bloque solo se comparan dentro del bloque
  (Brasil ×1.85 contra Premier ×1.47 no dice que Brasil sea más fuerte). Un partido entre los dos bloques (Mundial de
  Clubes) no tiene tipo de cambio fiable.
- Campo neutral: finales a un partido, Copa Argentina completa, supercopas fuera del país y semifinales de la FA Cup.
  La final de la Copa do Brasil es de ida y vuelta (no es neutral).
- Solo goles: córners, tarjetas y remates salen "sin datos". Equipos sin liga con datos (amateurs) no se calculan.
- Los factores se guardan en caché. La llave lleva una huella de los partidos anteriores a `examenes_desde` y de la
  configuración: si cambian (copas nuevas, resultados corregidos), se recalculan solos (~1 minuto) en el siguiente
  pronóstico de copa.

### Pronósticos guardados
- `pronosticos:generar` (cada día, con `ponerse-al-dia`) guarda los partidos por jugar de los próximos 7 días (como la
  lista; antes 3): ligas activas con el modelo de liga y copas con el modelo cruzado. Medido el 2026-12-04 en una copia
  de la base: 64 partidos (3 sin datos suficientes) en ~45 s; ~106 s si hay que recalcular los factores del cruzado. Tablas `predictions` (uno por partido y versión) y
  `prediction_markets` (una fila por mercado y opción).
- Se recalcula hasta el inicio del partido; desde ahí queda fijo y es el que se compara con el resultado.
- Cada pronóstico guarda la versión del modelo (`modelo.version`: subirla al cambiar el código del modelo) y una huella
  de los parámetros de `config/modelo.php`. Una versión nueva guarda otro pronóstico sin borrar el anterior.
- **Cuál se muestra y se mide** (`Services/Historial/PronosticoVigente`, 2026-12-04): partido por jugar (lista, reporte,
  anotar y fold), solo el de la versión vigente (`modelo.version`); si no hay, "Pronóstico en camino" y nada de una
  versión vieja. Partido empezado (reporte, total de `/historial`, fantasma y avance hacia `dinero_real` con
  `PronosticosEnVivo`), el último guardado antes del inicio, de la versión más alta. Las versiones viejas no se borran.
- **Sin pronóstico, con motivo** (2026-12-05, `Services/Presentacion/SinPronostico`): un partido por jugar de copa sin
  pronóstico vigente hace la misma comprobación del modelo cruzado (`FuerzaEnSuLiga::ligaDe` con el corte al inicio del
  día del partido). Si a un equipo le falta su liga, la lista y el reporte dicen "Sin pronóstico: Sabah FK no tiene datos
  de su liga" (los dos: "X y Y no tienen datos de su liga"); si no, "Pronóstico en camino". Solo lee: no calcula
  fuerzas ni cambia el modelo.
- **Candado del historial** (2026-12-05): solo cuentan los pronósticos con `updated_at` antes del inicio. Si uno quedó
  después (por ejemplo, el inicio se adelantó), `historial:marcar` marca sus opciones `fuera_de_tiempo`: no cuentan en
  ningún número de `/historial` (aunque aún no estén marcadas), se muestran aparte en la tarjeta "Fuera de tiempo", la
  apuesta con esa selección espera al usuario y el fantasma la deja anulada. Si el inicio vuelve a quedar después del
  pronóstico, se marca de nuevo. Cada cambio del inicio de un partido con pronóstico, venga de donde venga
  (`datos:actualizar`, `csv:proximos`, `csv:importar`, a mano), se anota en `cambios_de_hora` (evento `updated` de
  `Fixture`) y se ve en esa misma tarjeta.

### Control de calibración (paso 12)
- `modelo:control-calibracion` (~2 min, sin consultas, no cambia nada): junta las probabilidades del lado más probable
  de cada mercado por niveles y las compara con lo que pasó. Solo 2022/23 y 2023/24, cada partido con datos anteriores.
- Resultado del 2026-12-03 (todos los mercados juntos): lo que dice y lo que pasa difieren en 1.2 puntos o menos en
  LaLiga + Premier (1520 partidos), en Serie A + Bundesliga + Ligue 1 (2058, no se usaron para ajustar) y en copas con
  el modelo cruzado (651), salvo copas de 85 % o más (dijo 88.4 %, pasó 91.7 %). Ningún mercado salió inflado.
- Se quedó corto: ganador 55-65 % en LaLiga + Premier (59.4 % → 65.2 %) y en copas (59.4 % → 68.1 %); goles por equipo
  85 % o más en copas (88.4 % → 93.2 %). No se cambió el modelo.
- Límites: los parámetros se ajustaron con esos mismos datos de LaLiga y Premier (resultado optimista). Calibrado no es
  lo mismo que útil: córners y tarjetas calibran bien pero casi no superan al promedio de la liga. El goleador y el xG
  no se revisan (no hay datos de esas temporadas). La prueba de verdad es la Fase 4.

### Reporte y lista (web)
- `/dashboard`: próximos partidos (hoy y mañana, 7 o 14 días; por defecto 7) en hora de El Salvador. Dos vistas:
  "Partidos" (una tarjeta por partido con sus 2 mejores opciones de Bet365 y el resto plegado; `vista=partidos`) y
  "Mejores opciones" (todas las opciones de los partidos por jugar, en una lista; `vista=opciones`).
  Filtros por liga, tipo de mercado y nivel mínimo (por defecto Media-alta).
- Orden (paso 4 de la Fase 3) de las opciones (dentro de cada tarjeta y en "Mejores opciones"; las tarjetas de la vista
  "Partidos" van por hora desde el 2026-12-06): primero el nivel y después "sobre lo normal" = probabilidad del modelo − lo que pasa
  normalmente en la liga (`LoNormal`, temporada actual y anterior, guardado en `prediction_markets.usual`). No se
  llama "ventaja" (suena a cuotas). El interruptor "Ocultar casi seguras" (encendido) esconde las opciones que pasan
  el 85 % o más de las veces en la liga (`config/presentacion.php`), para que remates y "menos de 3.5" no tapen el resto.
- Tipos de mercado (`Services/Presentacion/TiposDeMercado`): Ganador, Doble oportunidad, Goles totales, Ambos marcan,
  Goles por equipo, Remates, Córners, Tarjetas, Goleador. Esos nombres (`TIPOS`) siguen en los comandos, `/historial` y
  la regla `dinero_real`; en la web, los filtros y grupos usan `EN_PANTALLA` (nombres como Bet365, ver "Guía de estilo").
- `/partidos/{id}`: reporte con el pronóstico **guardado** que elige `PronosticoVigente` (no recalcula). Diseño propio mobile-first;
  **pendiente ajustarlo cuando el usuario mande las capturas de Previa90**.
- Las cuotas solo las lee `Services/Presentacion/CuotasDeReferencia`, para el recuadro "Cuotas de referencia" del
  reporte (al final de la columna derecha), que solo muestra la cuota. Una prueba impide que el modelo la use.
- Los cambios hechos a mano (árbitro, partido nuevo) recalculan el pronóstico en la cola (`CalcularPronostico`).

### Detector de patrones
- Frecuencias "N de los últimos M" en últimos 5, 10 y 20 partidos, separando casa y fuera, más el H2H.
- Ejemplos: "Atlético marcó en 18 de sus últimos 20 de visita", "9 de 10 H2H con menos de 3.5 goles".
- Listar automáticamente las rachas fuertes de cada partido.
- Hecho en `app/Futbol/Patrones` (Fase 3, paso 1). Usa todas las competiciones guardadas, marcador de 90 minutos, sin
  partidos ganados en la mesa y solo anteriores al inicio. "Temporada" = desde el primer partido de la liga que juega
  el equipo. H2H: últimos 10 desde 2021/22, vistos desde el local. Parámetros en `config/modelo.php` ('patrones').
- Cada pronóstico guarda la muestra de partidos (`details.patrones`) y las rachas fuertes (`details.rachas`); la
  tabla del reporte se calcula con esa muestra. Para verlo: `php artisan partido:patrones {id}`.

### Factores de contexto
- Posición y lo que se juega en la tabla (título, Europa, descenso).
- Forma (últimos 5), rachas, lesionados y suspendidos, goleador disponible. Con el plan gratis, las bajas las marca el
  administrador en el reporte (Fase 3, paso 6).
- Cansancio: días de descanso y si viene de Champions/copa.
- Alineaciones confirmadas: recalcular 1 hora antes del partido.

## Escala de confianza

| Nivel | Probabilidad del modelo |
|---|---|
| Alta | ≥ 75 % |
| Media-alta | 65–75 % |
| Media | 55–65 % |
| Baja / no recomendado | < 55 % |

Desde la versión 2.3 el nivel sale solo de la probabilidad y los topes (las señales de patrones, últimos 5 y H2H no
mejoraron el acierto en 2022/23 y 2023/24: se muestran solo como información). Detalle en la Fase 3.

Reglas de tope:
- **Calidad de datos:** si la liga o el partido tiene pocos datos, nunca puede ser "Alta".
- **Copas:** confianza máxima "Media" hasta que salgan las alineaciones (rotaciones).
- **Amistosos, femeninas y asiáticas:** confianza máxima "Media".
- **Córners y tarjetas:** confianza máxima "Media", salvo los lados que cumplieron la regla de la Fase 4 (paso 8,
  `confianza.pueden_subir`): córners local más, visita más, visita menos y "quién más" el local; tarjetas del local y
  de la visita (más y menos) y total menos. **Goleador:** máximo "Media".
- **Precaución (versión 2.6.1):** "Ambos marcan" (sí y no) y "Menos de 2.5" goles, máximo "Media" hasta la 2.7: no le
  ganan a lo normal o salen inflados (Fase 4, pasos 3, 4 y 10).
- **Baja clave** marcada por el administrador: todas las opciones del partido bajan un nivel.
- El análisis de copas se hace sobre los 90 minutos (sin prórroga ni penales).
- Los umbrales deben ser configurables: se ajustarán con la prueba de temporadas pasadas.

## Funciones del sistema

- **Reporte del partido** estilo Previa90: tarjetas con números + texto resumen.
- **Lista del día**: partidos por día y hora; opciones ordenadas de mayor a menor confianza ("Mejores opciones").
- **Armador de folds** (Fase 5): máximo 3 selecciones (configurable hasta 5, con aviso), siempre de partidos distintos.
  Propone las de mayor confianza y muestra la probabilidad combinada (producto) de forma muy visible, con el aviso de que
  en los exámenes las combinadas acertaron menos que el producto.
- **Historial de aciertos:** cada pronóstico se guarda y se marca acierto/fallo al terminar el partido.
  Estadísticas por nivel de confianza, mercado, liga y versión (hecho en la Fase 3, `/historial`); por tamaño de fold
  en la Fase 5.
- **Prueba con temporadas pasadas (backtesting):** 3 temporadas, usando solo datos anteriores a cada partido.
- **Registro de apuestas** por usuario: monto, resultado, ganancia/pérdida, rendimiento mensual.
- **Unidades** (Fase 5, decisión del usuario del 2026-12-04): monto fijo, 1 % de la banca por apuesta (máximo 2 %),
  media unidad permitida, nunca más. Baja no se anota.
- **Límite de pérdidas** semanal por usuario con aviso al alcanzarlo.
- **Panel de estadísticas** y **segunda opinión** (comparar con `/predictions` de API-Football, sin mezclarlo en el modelo).
- **Bot de Telegram:** pronósticos de la mañana y avisos de bajas de último momento.
- **Equipos favoritos** por usuario.

## Usuarios y seguridad

- Registro cerrado desde el 2026-12-08 (`/register` da 404): las cuentas las crea el administrador (`admin:crear` o
  tinker, sin dejar nombres en el código). Roles: `admin` y `usuario`.
- Todos ven los mismos pronósticos; cada usuario tiene su propio registro de apuestas, unidades, folds y Telegram.
- Límite de intentos (rate limiting) en login y registro.
- Copias de seguridad automáticas de PostgreSQL (hechas, ver "Copias de seguridad"; en la Pi, a un disco externo).

## Ligas por fases

1. **Núcleo:** LaLiga, Premier League, Serie A, Bundesliga, Ligue 1 + sus copas (Copa del Rey, Supercopa de España,
   FA Cup, Carabao Cup, DFB-Pokal, Supercopa alemana, Coppa Italia, Supercoppa, Coupe de France);
   Champions, Europa League, Conference; Liga MX, MLS, Brasil, Argentina; Libertadores, Sudamericana,
   Concacaf Champions Cup, Copa do Brasil, Copa Argentina.
2. **Ampliación:** más ligas disponibles en Bet365 (Portugal, Países Bajos, Turquía, segundas divisiones…),
   eliminatorias y Nations League en fechas FIFA.
3. **Extra:** femeninas, asiáticas y amistosos (confianza máxima "Media").

Durante el desarrollo se trabaja con pocas ligas para no gastar la cuota.

## Otros deportes (fases posteriores)

Arquitectura por módulos: la base (usuarios, historial, folds, apuestas, Telegram, panel) es común y cada deporte
aporta su propio modelo.
- **NBA:** ritmo de juego y eficiencia ofensiva/defensiva → puntos totales y hándicap.
- **NFL:** pocos partidos por temporada, alta variación.
- **UFC/MMA:** datos por peleador; muestras pequeñas, confianza casi nunca "Alta".

## IA local (fase opcional al final)

- Ollama en la Pi con un modelo pequeño (~3B). Laravel la llama por HTTP local.
- Solo redacta reportes, responde preguntas y resume bajas a partir de números ya calculados.
- Los reportes se generan de madrugada para que estén listos en la mañana.

## Orden de construcción

1. ~~Base: Docker Compose (app, PostgreSQL, colas, scheduler), Laravel 12, autenticación, servicio de API con contador
   y caché, importación de CSV, ligas del núcleo.~~
2. ~~Motor Poisson + mercados + reporte del partido.~~ (cerrada el 2026-12-03)
3. ~~Escala de confianza, detector de patrones e historial de aciertos.~~ (cerrada el 2026-12-03)
4. ~~Prueba con 3 temporadas pasadas (antes de usar el sistema para apostar).~~ (cerrada el 2026-12-04)
5. ~~Registro de apuestas, unidades, límite de pérdidas y armador de folds.~~ (cerrada el 2026-12-04; también la
   práctica automática y las estadísticas de apuestas)
6. Panel de estadísticas y bot de Telegram. Pendiente: bot de Telegram y leer la imagen de Bet365 (ver
   "Pendientes para la Fase 6"; el rediseño de `/historial` ya está hecho).
7. Despliegue en la Raspberry Pi (Tailscale Funnel, copias de seguridad).
8. Ampliación de ligas, otros deportes e IA local.

## Forma de trabajar

- Trabajar una fase a la vez. Antes de empezar una fase, mostrar el plan y esperar confirmación.
- Al terminar cada fase, mostrar la lista completa de fases con las terminadas tachadas (~~así~~).
- El motor de cálculo (Poisson, confianza, patrones) es tema nuevo para el usuario: explicarlo paso a paso,
  con analogías sencillas, y confirmar que se entendió antes de seguir.
- Respuestas al punto, claras y concisas.
- Antes de cualquier acción que gaste muchas consultas de la API, avisar cuántas se van a usar.

## Fase 2: plan aprobado (2026-12-02)

Decisiones:
- Proteger los exámenes: todos los parámetros del modelo (ρ de Dixon-Coles, vida media, refuerzo de los últimos 5,
  acercar a la media, ascendidos) se ajustan solo con 2022/23 y 2023/24, pronosticando cada partido solo con
  partidos anteriores. 2024/25 y 2025/26 nunca se usan para ajustar. Usar 2025/26 como datos para pronosticar
  2026/27 sí está bien. 2021/22 se importa solo como historia previa para los primeros partidos de 2022/23.
- xG: opción A (segunda lectura, fuera de la probabilidad oficial).
- Goleadores de LaLiga y Premier desde football-data.org.
- Consultas autorizadas a API-Football, una sola vez: copas europeas 2022-2024 (9; la Champions 2024 ya está
  guardada) y copas nacionales del núcleo 2022-2024 (27).
- Importar los CSV extra de football-data.co.uk (ligas europeas, segundas divisiones y, si existen, Liga MX, MLS,
  Brasil y Argentina), verificándolos antes.
- Reporte: diseño propio inspirado en las capturas de Previa90 que mandará el usuario. Incluye la forma de los
  últimos 5 de cada equipo (rival, resultado, casa/fuera).

Pasos:
1. Calculadora Poisson con Dixon-Coles: matriz de marcadores y mercados de goles.
2. Fuerza de los equipos (todos los partidos, localía por liga, rival, reciente con refuerzo a los últimos 5,
   acercar a la media, ascendidos).
3. xG como segunda lectura.
4. Tabla de posiciones calculada con nuestros resultados.
5. Córners (binomial negativa), tarjetas y remates; árbitro a mano; "sin datos" en ligas sin estadísticas.
6. Goleador.
7. Datos para el modelo cruzado (CSV extra + 36 consultas autorizadas).
8. Modelo cruzado + ingreso manual de partidos.
9. Próximos partidos (`fixtures.csv`, football-data.org, openfootball).
10. Guardar cada pronóstico con la versión del modelo y los datos faltantes.
11. Reporte del partido y lista de próximos partidos.
12. Control de calibración con 2022/23 y 2023/24.

## Fase 3: plan aprobado (2026-12-03), cerrada el 2026-12-03

Sin consultas a la API. No cambia ninguna probabilidad salvo al marcar una baja (paso 6).

Decisiones:
- Confianza = el menor entre el nivel por probabilidad y el nivel por señales, y después los topes. Llevan nivel todas
  las opciones (menos de 55 % = Baja), no solo la más probable de cada pregunta; todos los lados tienen su fila.
  Sin nivel: marcador exacto y doblete. En el goleador, solo "sí marca".
- **Versión 2.3 (decisión del usuario, 2026-12-03): el nivel sale solo de probabilidad y topes (versión A).** Las
  señales y rachas se muestran solo como información. Por qué: en 2022/23 y 2023/24, a probabilidad parecida, lo que
  las señales bajaban acertaba igual que lo que dejaban (LaLiga + Premier +0.2 ± 0.8 puntos; control −1.3 ± 0.7), y
  saber el nivel con señales no mejoró el Brier (0.19241 contra 0.19227). La "Baja" por señales acertó más que su
  "Media". Las reglas de señales quedan en el código (`confianza.senales_bajan` = false) para revisarlas en la Fase 4.
  Lo de abajo (lectura de señales y su orden) es cómo se leen; ya no cambia el nivel.
- Señales (temporada local, temporada visitante, últimos 5 de cada uno, H2H) comparadas con la probabilidad del modelo:
  en contra si su frecuencia está 15 puntos o más por debajo; a favor si está a 5 puntos o menos por debajo, o por
  encima; neutral en medio. Valores en `config/confianza.php`, se revisan en el paso 3. Con muestra chica la señal no
  cuenta (temporada y últimos 5: menos de 5 partidos; H2H: menos de 3).
- Nivel por señales, en este orden: ninguna con muestra suficiente → Media-alta; ninguna en contra → Alta (las
  neutrales no bajan); más de la mitad a favor → Media-alta; más en contra que a favor → Baja; si no, Media.
- Topes: `pocos_partidos`, `liga_poco_fiable` y `copa_sin_calibrar` impiden Alta; copas máximo Media hasta las
  alineaciones; amistosos, femeninas y asiáticas máximo Media; córners, tarjetas y goleador máximo Media.
- Bajas desconocidas (plan gratis): en ligas no bloquean Alta. Se muestra "Sin datos de bajas: revisa Sofascore antes
  de apostar".
- Si en el paso 3 las señales no mejoran el acierto, el nivel queda solo por probabilidad y topes, y los patrones se
  muestran solo como información.
- Bajas: solo el administrador las marca. Parte del jugador = (goles + asistencias del jugador) / (goles + asistencias
  del equipo). Reemplazo 0.5, tope −30 % de ataque por equipo; defensa o portero ×1.03 / ×1.07 / ×1.12 a los goles que
  recibe el equipo. La confianza baja un nivel solo si la baja es clave: atacante o mediocampista con 15 % o más de
  los goles + asistencias del equipo, o defensa o portero de impacto medio o alto.
- Paso 6 hecho (versión 2.4, decisiones del usuario del 2026-12-03): `app/Futbol/Bajas`, tabla `absences`, valores en
  `config/modelo.php` ('bajas'). La parte del jugador sale de la tabla de goleadores (temporada del partido o, en copas,
  su liga más reciente). Un jugador fuera de la tabla (por ejemplo, un mediocampista con pocos goles) se marca por
  impacto en el ataque: −3 % / −7 % / −12 % (medio o alto = baja clave). Por su parte, un atacante solo es clave con
  15 % o más y al menos 5 goles + asistencias (`clave_minimo_ga`, versión 2.5): en el Celta, 3 goles ya son el 16.7 %. Varios defensas se multiplican, tope ×1.25.
  Una baja clave baja un nivel todas las opciones del partido (motivo `baja_clave`). Córners, tarjetas y remates no se
  ajustan. El jugador de baja sale del goleador y del doblete; los demás hacen una parte mayor de los goles que quedan.
  Cada opción que cambia guarda su probabilidad sin bajas (`prediction_markets.probability_base`).
  Solo antes del inicio; el pronóstico se recalcula en el momento (si no se puede, la baja no se guarda).
  Botón "Bajas revisadas, sin novedades" (`fixtures.absences_reviewed_at`): no cambia probabilidades. Cada pronóstico
  guarda `predictions.absences` ('sin_revisar', 'revisadas', 'con_bajas'). `/historial` compara el Brier con ajuste
  contra sin ajuste (partidos con baja) y "dijo contra pasó" de revisados contra no revisados.
- **Plantillas y elegir al jugador de la baja (2026-12-06):** solo cambia cómo se elige al jugador; el cálculo de la
  baja es el mismo (elegir de la lista da lo mismo que escribir el nombre exacto: `BajasTest`).
  - `plantillas:actualizar` (semanal en `ponerse-al-dia`, o a mano): una consulta `competitions/{código}/teams` de
    football-data.org por competición (`fuentes.plantillas.codigos`: CL, PD, PL, SA, BL1, FL1 = 6 a la semana, con el
    contador y su freno de 200; no se guarda la respuesta cruda). Tabla `squad_players`: solo nombre, posición (POR,
    DEF, MED, DEL; la fuente da una general), número (la fuente no lo trae) y equipo, emparejado por `team_aliases`.
    Una plantilla con menos de 11 jugadores no se guarda. Cada descarga mueve al jugador a su equipo nuevo (fichajes)
    y quita a los que ya no están; si un jugador marcado de baja o en duda ya no está, avisa en el comando y en el
    reporte ("ya no está en la plantilla de su equipo… La baja sigue contando: revísala"), sin fallar.
  - Reporte, "Marcar una baja": buscador con la plantilla ("kan" → "Harry Kane · DEL" y su % de G+A si está en la
    tabla de goleadores) y "Ver plantilla" por posición (plegable). Elegir a un jugador llena el tipo (POR y DEF:
    defensa o portero; MED y DEL: atacante o mediocampista; se puede cambiar). Equipo sin plantilla: el campo de
    texto de antes. Un nombre escrito que no está en la tabla de goleadores ni en la plantilla no se guarda en
    silencio: "No está en la tabla de goleadores. ¿Quisiste decir Harry Kane?" (sin tildes ni mayúsculas), con
    "Usar …" o "Guardar así" (`JugadoresDeLaBaja::sugerencia`).
  - **Duda ⚠️:** tabla `absence_doubts`, aparte de `absences`: solo se muestra, no recalcula ni cambia nada.
  - Chips "Kane ❌ · Davies ⚠️" arriba de Bajas y en la tarjeta de la lista (`partidos/_chips_de_bajas`).
  - Varias bajas por partido y por equipo (una fila por jugador; el ajuste las suma con su tope). Guardar, quitar o un
    error vuelven a la tarjeta de Bajas (`#bajas`) con el mensaje ahí mismo; "Quitar" pide confirmación; si el recálculo
    falla, nada cambia y el motivo queda en el log (2026-12-07).
- Estadísticas por tamaño de fold: en la Fase 5.
- Paso 2 hecho: `app/Futbol/Confianza`, columnas `confidence`, `signals` y `reasons` en `prediction_markets` (versión
  2.2). Competiciones con tope por tipo (amistosos, femeninas, asiáticas): `config/ligas.php`,
  'confianza_maxima_media' (vacío).
- Paso 3 hecho: `php artisan confianza:control` (~6 min, solo 2022/23 y 2023/24, no cambia nada). Compara A
  (probabilidad y topes), B (con señales, la actual) y C (señales solo con 2 o más en contra). Resultado del 2026-12-03:
  a probabilidad parecida, lo que B baja falla igual en LaLiga + Premier (+0.2 ± 0.8 puntos) y apenas más en las ligas
  de control (−1.3 ± 0.7); saber el nivel no mejora el Brier. Las opciones que B manda a Baja en LaLiga + Premier
  pasaron el 71.4 %, más que sus Media (69.8 %). El usuario eligió la versión A (2.3).
  Opciones por jornada (10 partidos) con A, sin córners ni tarjetas: ~95-116 Alta con remates, ~47-50 sin remates.
- Paso 4 hecho: lista y reporte con niveles. El reporte muestra "Confianza por mercado" (cada opción con nivel,
  motivos y "sobre lo normal"), "Patrones (información)", "Rachas (información)" y el aviso de Sofascore.
- Paso 5 hecho: `historial:marcar` (cada día, con `ponerse-al-dia`, sin consultas; `--todo` revisa todo) marca cada opción del
  pronóstico fijo como acierto, fallo, anulada (cancelado, en la mesa, aplazado más de 14 días) o sin datos; las que
  esperan un dato quedan pendientes hasta 14 días (`config/historial.php`). Columnas `outcome` y `settled_at` en
  `prediction_markets`. Usa el marcador de 90 minutos y los mismos eventos de los patrones.
  Goleador y doblete (decisión del usuario): se comparan los goles del jugador en la tabla de goleadores de antes
  (guardada en el pronóstico, con su hora de descarga) y de después; solo si el equipo jugó un único partido entre
  las dos descargas. Si hay duda, "sin datos". Se marcan una sola vez.
  `/historial` (todos los usuarios): dijo contra pasó por nivel, tipo de mercado, liga y versión; bandas de "sobre lo
  normal"; Brier del modelo contra "lo normal" (columna `usual`) por tipo y en total, que dice claro "El modelo NO le
  gana a lo normal" cuando no lo supera; últimas corregidas. Cada versión por separado; en el total, un pronóstico por
  partido (`PronosticoVigente`: el último antes del inicio, de la versión más alta). Margen de error = 2 errores estándar agrupando por partido. Sin cuotas.
- Rachas en el reporte (paso 4): el filtro se aplica a todas las rachas de la muestra, antes de recortar a 8 (las
  guardadas en `details.rachas` aún no están filtradas). Solo las de 10 partidos o más (las de 5 son casi pura suerte;
  `presentacion.rachas.partidos_minimo`) que superan en 15 puntos o más a la probabilidad del modelo para esa opción,
  ordenadas por esa diferencia. Sin probabilidad del modelo, se comparan con el promedio de su liga en las mismas
  temporadas; si tampoco hay, no se muestran.

Pasos (todos hechos):
1. Detector de patrones (5/10/20 casa y fuera, H2H, rachas fuertes), solo con partidos anteriores.
2. Escala de confianza con señales y topes, guardada en `prediction_markets`.
3. Revisión de la escala con 2022/23 y 2023/24 (`confianza:control`), con todas las opciones con nivel.
4. Lista ordenada por confianza y reporte con niveles, motivos y patrones.
5. Historial de aciertos (`historial:marcar`, `/historial`).
6. Ajuste por bajas.
7. Cierre: pruebas, CLAUDE.md, lista de fases.

## Fase 4: plan aprobado (2026-12-03), cerrada el 2026-12-04

Decisiones:
- Exámenes: 2024/25 (ligas y copas) y 2025/26 (solo ligas). Nada se ajusta con ellos. Estudio = 2022/23 y 2023/24.
- Todas las ligas con CSV, por grupos: LaLiga + Premier (ajuste), Serie A + Bundesliga + Ligue 1 (control), otras
  europeas, América (solo goles).
- Resultados en la consola y un resumen en este archivo. Sin página `/examenes`.
- Copas de América 2022-2024 descargadas en el paso 0, antes de congelar el modelo.
- Las cuotas solo se usan en una clase de evaluación fuera de `app/Futbol` (comparación con Bet365 y simulación de
  ganancia), sin margen de la casa en el Brier. Nunca cambian el modelo ni los niveles.

Reglas de decisión (fijadas antes de ver los exámenes; margen = 2 errores estándar agrupando por partido):
- ¿Memoriza?: alerta si en un tipo de mercado el Brier del examen es peor que el del estudio por más del margen, o si
  "dijo contra pasó" se aleja más de 3 puntos en una franja con 200 opciones o más.
- Señales de patrones: se encienden solo si B (con señales) le gana a A en el Brier en los dos exámenes, con margen
  que no cruce cero. Si no, quedan solo como información.
- Córners y tarjetas suben de "Media" solo si en los dos exámenes están calibrados (±3 puntos) en 65 % o más y le
  ganan a "lo normal" en el Brier con margen que no cruce cero.
- Árbitro: se queda solo si mejora el Brier de tarjetas en los dos exámenes.
- Ascendidos con tipo de cambio: se adopta si mejora en el estudio y no empeora en ningún examen.
- Modelo cruzado: si el examen queda dentro del margen del estudio, se mantiene. Reajustar con todas las copas se
  decide después.
- Bet365 y simulación de ganancia: solo informan.
- **¿Listo para apostar con dinero real?** (cambiada por el usuario el 2026-12-03, antes de correr nada) Sí, solo si en
  los dos exámenes, en Ganador y en Goles totales (cada uno por separado) con nivel Alta o Media-alta: el modelo le gana
  a lo normal (Brier más bajo), está calibrado (±3 puntos, Alta y Media-alta juntas), la ganancia simulada no es
  negativa (0 o más) y hay al menos 200 apuestas simuladas en cada examen. Lo normal y la calibración con todas esas
  opciones; la ganancia y las 200 apuestas, solo con las que tienen cuota Bet365 (en Goles totales, solo 2.5). Todas
  las ligas juntas. Con menos de 200 apuestas no está demostrado. Si no se cumple, en 2026/27 se usa solo de práctica
  (apuestas anotadas sin dinero) hasta que el historial lo demuestre.
- Periodos: ligas por temporada (estudio 2022 y 2023, examen 1 = 2024, examen 2 = 2025; en las ligas de año calendario,
  el año). Copas: examen desde el 2024-07-01, porque las anteriores ajustaron los factores del cruzado.
- **Modelo congelado (paso 1, 2026-12-03):** versión 2.6, huella `6e1a6c79286a`. Todo en `config/examenes.php`.
  `ModeloCongelado` impide correr los exámenes con otro modelo y `ModeloCongeladoTest` falla si se cambia
  `config/modelo.php`, `config/confianza.php` o los topes de `config/ligas.php` durante la Fase 4. Al cerrar la fase
  (versión 2.6.1) la prueba pasó a comprobar que el congelado queda como registro y que el modelo actual es otro
  (los resultados de los exámenes son de la 2.6).

Pasos:
0. Copas de América 2022-2024 (15 consultas autorizadas) y recalibrar el modelo cruzado. Hecho (versión 2.6).
1. Congelar el modelo (versión y huella) y escribir las reglas en `config/examenes.php`. Hecho.
2. Motor del examen (`examen:correr`): cada partido solo con datos anteriores, mismo código para estudio y exámenes,
   tabla `examen_opciones` sin cuotas. Hecho (2026-12-03):
   - `app/Futbol/Examen/MotorDelExamen`: hace lo mismo que el `Pronosticador` (mismas piezas, topes, lo normal y
     árbitro), pero carga cada liga una vez y arranca cada ajuste del día anterior (el `Pronosticador` tardaría ~8 horas
     con 40,636 partidos; así, ~0.2 s por partido). Corte al inicio del día (UTC), como el pronóstico diario.
   - `examen:comprobar` compara partidos al azar con el `Pronosticador`: en 40 partidos reales de LaLiga y Premier,
     2,126 opciones, diferencia máxima 0.000009 y los mismos niveles.
   - Se guardan las tres opciones del 1X2 y, del resto, las de 50 % o más (el otro lado es su complemento), con nivel
     oficial, nivel con señales (paso 7), lo normal y si pasó. Variante `sin_arbitro` para las tarjetas (paso 8).
   - Copas del estudio (2023/24) con factores ajustados cada semana, como en la calibración; copas del examen con los
     factores congelados. Las copas siempre quedan en Media o menos (tope de copas).
   - `examen_corridas` anota versión, huella y tiempo de cada liga y periodo; lo ya hecho con el mismo modelo se salta
     (`--rehacer` lo repite). No corre si el modelo no es el congelado.
   - Corrida del 2026-12-03 (~1.5 horas, sin consultas): estudio 20,468 partidos de liga + 779 de copa; examen 1
     10,129 + 844; examen 2 10,039 (sin copas). 1.78 millones de opciones (331 MB). Segunda comprobación: 60 partidos
     al azar de todos los grupos, diferencia máxima 0.00001, mismos niveles.
   - `LoNormal` guarda en memoria todo lo que lee: el motor usa uno nuevo cada vez (si no, pasa de 1 GB).
3. Acierto, Brier y calibración por nivel y tipo de mercado, estudio contra exámenes. Hecho (2026-12-03):
   `php artisan examen:resultados` (~12 s, solo lee `examen_opciones`). Resultado (estudio → examen 1 → examen 2):
   - Acierto del favorito 1X2: LaLiga + Premier 54.1 → 52.5 → 50.5 % (± 2.6 a 3.6); Serie A + Bundesliga + Ligue 1
     51.8 → 52.4 → 53.5 %; otras europeas 48.5 → 48.5 → 48.1 %; América 46.2 → 46.4 → 47.6 %; copas 50.8 → 54.1 %.
     LaLiga + Premier baja en el examen 2 (Brier 1X2 0.578 → 0.600), dentro del margen; el grupo de control no baja.
   - Por nivel, todo junto: dijo y pasó a 0.2 puntos o menos en los tres periodos (Alta 82.9/82.9, 82.9/82.9,
     82.6/82.4; Media-alta 70.7/70.8, 70.6/70.5, 70.7/70.6; Media 66.3/66.4, 66.4/66.5, 66.0/66.0).
   - Alertas de la regla: 5, ninguna de memorización. Tarjetas (examen 1) y remates (examen 2) con Brier peor que el
     estudio: en tarjetas "lo normal" empeoró igual (temporada más difícil); en remates el modelo perdió algo de
     ventaja sobre lo normal (0.0183 → 0.0154) pero sigue muy por delante. "Ambos marcan" 55-65 y 65-75 y Ganador 65-75
     se alejan más de 3 puntos, pero el estudio ya se alejaba igual: son sesgos del modelo, no memoria.
   - Sesgo encontrado: "No marcan los dos" dice ~58 % y pasa ~52-53 % en los tres periodos (en 65-75: dice 67 %, pasa
     54-61 %); el control de calibración de la Fase 2 no lo vio porque juntaba los dos lados. Ganador 65-75 % se queda
     corto (dice 69 %, pasa 72-73 %), como ya se vio en la Fase 2.
4. Modelo contra "lo normal". Hecho (2026-12-03): `php artisan examen:contra-normal` (~20 s, solo lee
   `examen_opciones`). Mejora = Brier de lo normal − Brier del modelo en las mismas opciones; GANA o PIERDE solo si el
   margen no cruza cero; con menos de 200 opciones, "pocos datos" (`examenes.opciones_minimas`). Resultado:
   - Por nivel le gana en los tres periodos: Alta +11.5 / +11.6 / +10.1 %, Media-alta +5.1 / +5.2 / +4.4 %, Media
     +3.7 / +4.1 / +3.0 %. Le gana claro en Ganador (+7 a +11 % en las grandes, +2 a +4 % en América), Doble
     oportunidad, Goles por equipo, Remates, Córners (lados por equipo y "quién más") y Tarjetas.
   - **No le gana a lo normal:** Ambos marcan en ningún grupo ni periodo (el "no" pierde en el estudio: −0.7 %; sus
     opciones dicen 55 % y pasan 51 %, lo normal dice 50 %). Goles totales casi no le gana (+0.2 a +2.8 %, "igual" en
     América y en la mayoría de grupos; "menos de" igual a lo normal en estudio y examen 2). Córners totales ("igual"
     en algún examen). Tarjetas de LaLiga + Premier en el examen 2 y "ambos reciben tarjeta" en el examen 2: igual.
   - Sobre lo normal (opciones de 55 %+): pasan lo que dijo el modelo en todas las franjas (a 1.3 puntos o menos);
     las de +20 o más dicen 75 % y pasan 75.9 / 75.8 / 73.8 % (lo normal: 48 %).
   - Goles totales por línea: "Más de 1.5" se queda corto en Media (dice 62-68 %, pasa 67-70 %). "Menos de 2.5" sale
     inflado: Media-alta dice 68 % y pasa 62-65 %; Media dice 59 % y pasa 55-56 %. "Menos de 3.5" Alta dice 80 % y
     pasa 78-79 %. Más de 0.5 no es un mercado del modelo.
5. Modelo contra Bet365 (vara de medir). Hecho (2026-12-03): `php artisan examen:bet365` (~5 s). Las cuotas solo
   las lee `app/Evaluacion/ComparacionConBet365` (fuera de `app/Futbol`, solo lectura, permitida a propósito en
   `CuotasSeparadasTest`). 1 / cuota repartido para que sume 1. Solo partidos con pronóstico y cuota del mercado.
   Cuotas: ligas de CSV completas; otras europeas ~75 %; América solo 860 partidos del examen 2; copas, ninguna.
   En las ligas grandes la cuota es la de antes del cierre; en las `new/`, la de cierre (las dos saben más que el
   corte del modelo al inicio del día). Resultado (todas las ligas; estudio → examen 1 → examen 2):
   - Ganador 1X2: Bet365 mejor en todos los grupos salvo América (igual). Acierto del favorito: modelo 49.8 / 49.5 /
     48.8 %, Bet365 51.5 / 51.1 / 50.4 % (−1.5 a −1.7 puntos). Brier 1X2: modelo 0.606 / 0.608 / 0.614, Bet365 0.592 /
     0.594 / 0.601 (−0.013 a −0.014, ~2 %). Mismo favorito en el 86-87 % de los partidos.
   - Más/menos 2.5: Bet365 mejor (Brier −0.004 a −0.005, ~2 %); en LaLiga + Premier, igual en los dos exámenes.
     Acierto del lado favorito: modelo 56.4 / 55.6 / 55.2 %, Bet365 58.0 / 57.4 / 55.8 %.
   - Opciones Alta y Media-alta del Ganador: el modelo y Bet365 dicen casi lo mismo (80 % y 70 %) y pasa más (82-85 %
     y 69-74 %); Bet365 algo mejor en el estudio, igual en los exámenes salvo Media-alta del examen 1.
   - Más/menos 2.5 Media-alta: el modelo dice 68 %, Bet365 62-63 %, pasa 59-64 %. Bet365 mejor en los tres periodos:
     es el mismo sesgo del paso 4 ("menos de 2.5" inflado), y Bet365 no lo tiene.
   - Solo informa: no cambia el modelo ni los niveles.
6. Modelo cruzado con las copas 2024/25. Hecho (2026-12-03): `php artisan examen:copas` (~1.5 min, sin consultas).
   Clasifica cada partido con las reglas del modelo (`CopasDelExamen`, tabla temporal): liga de cada equipo
   (`FuerzaEnSuLiga::ligaDe`), división por el código del CSV (E0 = 1ª, E1 = 2ª, E2 = 3ª...), tamaño del tipo de cambio
   y campo neutral. El examen 1 de copas es todo desde el 2024-07-01: 773 partidos de 2024/25 y 71 de la Champions
   2026/27. Resultado (estudio 2023/24 → examen 1):
   - Por tipo: copas nacionales de Europa: favorito 50.6 → 56.8 %, Brier 1X2 0.593 → 0.549. Copas UEFA: 52.0 → 53.3 %,
     0.593 → 0.582. Copas de América (con Copa do Brasil y Copa Argentina): 48.4 → 49.4 %, 0.631 → 0.630. "Dijo contra
     pasó" en Media (55 %+) a 2 puntos o menos en todas. Le gana a lo normal en todas, salvo América en el examen 1
     (igual, 81 partidos). El examen queda dentro del margen del estudio: **el modelo cruzado se mantiene** (regla).
   - **El tipo de cambio funciona.** En el examen 1, con ligas distintas, quitarlo empeora el Brier 1X2 de 0.554 a 0.625
     (+0.070 ± 0.024 a favor) y el favorito de 56.9 a 46.5 %; con cambio chico no cambia nada, con medio y grande ayuda
     mucho. La victoria del equipo de la liga más fuerte: dijo 51.1 / 52.3 %, pasó 53.2 / 52.8 % (bien medido). Los
     cruces no se equivocan más que los partidos de la misma liga (Brier 0.584 / 0.554 contra 0.635 / 0.637: son más
     fáciles porque hay más diferencia).
   - Entre divisiones del mismo país (por ejemplo, 1ª contra 2ª) el cambio se queda algo corto: el equipo de la
     división de arriba gana más de lo que dice el modelo (estudio 54.4 → 60.1 %, ±7.4; examen 60.2 → 68.1 %, ±7.1).
   - Campo neutral (73 partidos, la mitad de la Copa Argentina): calibrado (dijo 72 %, pasó 70-71 %), Brier 0.624 /
     0.650, dentro del margen de los partidos con localía. Muestra chica.
   - 90 minutos: 1,552 de 1,623 comparados con la respuesta original de API-Football: todos iguales al marcador de 90
     (188 con prórroga), salvo la final de la Carabao 2024, ya corregida a mano porque la API se equivoca. Los 31 con
     prórroga sin empate a 90 son vueltas de eliminatorias. Los 71 de 2026/27 vienen de football-data.org (`regularTime`).
7. Señales de patrones (`senales_bajan`). Hecho (2026-12-03): `php artisan examen:senales` (sin consultas, no cambia
   nada). Recalcula las señales de cada opción de 55 % o más con la muestra de patrones guardada antes del partido
   (tabla `examen_senales`, 1.33 millones de opciones; `--recontar` empieza de cero, si se corta sigue donde quedó)
   y comprueba que dan el mismo nivel B guardado (todas coinciden). `EscalaDeConfianza::porSenales` pasó a ser
   pública para esto; no cambia lo que hace. Resultado (estudio → examen 1 → examen 2):
   - Cambian de nivel ~31 % de las opciones (las señales solo bajan). Más en Ganador (46-54 %), Remates (43-45 %),
     Doble oportunidad (42-43 %) y Goles por equipo (38-39 %); menos en Tarjetas (7-8 %) y Córners (15-16 %).
   - Las que bajarían pasan algo menos que las que quedan, a probabilidad parecida: −1.1 ± 0.3 / −1.0 ± 0.5 /
     −1.1 ± 0.5 puntos (55-65 %: −2.4 / −1.8 / −1.5). "Más en contra que a favor" (a Baja): dijo ~70 %, pasó ~68.5 %
     (−1.4 a −1.6). Avisan las señales del local (temporada y últimos 5 en contra: −0.8 a −1.2); las de la visita y el
     H2H casi no. Con señales a favor y ninguna en contra pasan +0.6 / +0.7 / +0.7 sobre lo que dijo.
   - Las dos versiones están calibradas por nivel (B: Baja −1.4 a −1.6). Pero saber el nivel B no mejora el Brier:
     B contra A +0.00002 ± 0.00003 / +0.00003 ± 0.00004 / +0.00003 ± 0.00004 (igual). Un aviso real pero de ~1 punto
     no cambia el pronóstico.
   - **Regla: las señales NO se encienden.** Quedan solo como información (`confianza.senales_bajan` = false).
8. Córners y tarjetas (tope Media) y árbitro. Medido (2026-12-04): `php artisan examen:corners-tarjetas` (~1.5 min, sin
   consultas, no cambia nada). Regla `tope_media` por tipo y por lado, opciones de 65 % o más, todas las ligas juntas:
   - **Pueden subir de Media** (calibradas a ±3 y le ganan a lo normal en los dos exámenes): córners local más, visita
     más, visita menos y "quién más" local; tarjetas local más, local menos, visita más, visita menos y total menos.
     Los dos tipos completos también cumplen (córners: dijo 73 %, pasó 72-73 %, +5 a +7 % sobre lo normal; tarjetas:
     dijo 79 %, pasó 79 %, solo +1.4 a +2.0 %).
   - **No suben:** córners total menos (igual a lo normal en el examen 2) y total más (igual en el examen 1); córners
     local menos (examen 2: dijo 72.1 %, pasó 67.7 %); córners "quién más" visita (188 opciones en el examen 2);
     tarjetas total más (igual a lo normal en los dos exámenes y examen 2 descalibrado: dijo 73.3 %, pasó 70.0 %);
     "ambos reciben tarjeta: sí" (igual a lo normal en el examen 2); tarjetas "quién más" visita (12 a 39 opciones).
   - En tarjetas le gana a lo normal por muy poco (1-4 % del Brier); en LaLiga + Premier, igual en el examen 2.
     "Local/visita más" de tarjetas es sobre todo "recibe al menos una" (~83 %): casi todas quedan ocultas como casi
     seguras.
   - **Árbitro (regla `arbitro`): en la Premier NO se queda.** En los partidos donde cambió algo (362 y 363 de 366),
     Brier de tarjetas sin árbitro − con árbitro: estudio +0.00035 ± 0.00084, examen 1 −0.00142 ± 0.00114 (empeora),
     examen 2 +0.00013 ± 0.00105 (igual). Solo para leer: en Championship, League One y League Two mejora en los dos
     exámenes (+0.0008 a +0.0020); en Escocia, no. En LaLiga no se pudo examinar (los CSV no traen árbitro), aunque
     en el día a día se usa el de football-data.org.
   - Árbitro en el día a día (pronósticos desde el 2026-12-03): de 22 partidos de liga, solo 1 jugado (Premier, con
     árbitro). Por jugar: Premier 0 de 10, LaLiga 1 de 11. Muestra demasiado chica para decir que "casi nunca" se
     conoce; `fixtures.csv` trae el árbitro de la Premier cuando publica la jornada (10 de 10 en la del 01-03/12, unos
     días antes) y nunca el de LaLiga. Volver a mirarlo con el comando cuando haya más jornadas.
   - Lo que se decide con esto (subir niveles, quitar el árbitro) es del cierre de la fase (paso 12): no se cambió nada.
9. Ascendidos con tipo de cambio. Medido (2026-12-04): `php artisan examen:ascendidos` (~3 min la primera vez, sin
   consultas; `--rehacer` recalcula). Variante: el ascendido arranca con su fuerza en la división de abajo
   × 0.78 + (factor de abajo − factor de la liga), con los factores congelados del estudio, en vez de −0.2. Solo goles.
   `AjusteDeFuerzas` recibió un parámetro opcional `$centros` para medirla; el modelo oficial no lo usa (el oficial
   recalculado da lo mismo que el examen guardado: diferencia máxima 0.000005 en 11,498 partidos). Tablas
   `examen_ascendidos` y `examen_ascendidos_equipos`.
   - Ligas con la división de abajo: LaLiga, Premier, Serie A, Bundesliga, Ligue 1, Championship y League One. Ascendidos
     de abajo por temporada (2022 a 2025): 3 en LaLiga, Premier, Serie A y Championship; 2 en la Bundesliga (el de la
     promoción siempre lo ganó el de la Bundesliga); Ligue 1 3, 2, 3, 3 (pasó a 18 equipos en 2023/24); 4 en League One.
   - Punto de partida medio de la variante (ataque / defensa; el oficial es −0.20): LaLiga −0.4 a −0.5 (más duro),
     Premier y Bundesliga −0.1 a −0.35, Ligue 1 −0.2 a −0.4, Serie A −0.05 a −0.17, Championship −0.03 a −0.16,
     League One −0.05 a +0.07.
   - Partidos con ascendido (1,562 / 790 / 790), mejora del Brier (oficial − variante): 1X2 −0.0009 ± 0.0035 /
     +0.0040 ± 0.0048 / −0.0007 ± 0.0041; goles +0.0001 ± 0.0007 / +0.0001 ± 0.0008 / −0.0005 ± 0.0009. Todo igual.
     Por tramos (jornadas 1-5, 6-10, 11-19, 20+) también igual, salvo examen 1 jornadas 1-5 en 1X2 (+0.025 ± 0.023) y
     6-10 en goles: sueltos, sin repetirse en el otro examen. Los demás partidos no cambian (±0.0001).
   - ¿Rinden como dice la variante? Ganan algo menos de lo que dice: estudio 28.6 % dice, 26.9 % pasa (−1.8 ± 2.0;
     jornadas 1-5: −4.9 ± 5.5), examen 1 −1.0 ± 2.8, examen 2 −0.3 ± 2.9. Va en la misma dirección que el paso 6 (el
     tipo de cambio entre divisiones se queda corto: el de arriba rinde más), pero aquí es pequeño y dentro del margen.
     El oficial acierta mejor cuánto ganan (dice 27.5 / 27.0 / 28.0 %).
   - **Regla: NO SE ADOPTA.** En el estudio la variante no mejora el Brier 1X2 (−0.0009); en goles mejora 0.0001 y
     ningún examen empeora más allá del margen. En la práctica las dos son iguales.
   - Hallazgo: los descendidos que llegan a la Championship y a League One (3 por temporada) el modelo también los
     trata como ascendidos (arrancan en −0.20, más débiles que el promedio). Ni el oficial ni la variante los mide
     aparte.
   - Límite: los factores del cruzado se ajustaron con copas de 2022-2024, que se solapan con el estudio.
10. Simulación de ganancia: 1 unidad a cada Alta y Media-alta con la cuota Bet365 guardada (solo Ganador y Goles
    totales 2.5 tienen cuota), por nivel y tipo, contra "apostar siempre al favorito de Bet365". Hecho (2026-12-04):
    `php artisan examen:ganancia` (~6 s; `--repeticiones` para las combinadas, 1000 por defecto). Las cuotas solo las
    lee `app/Evaluacion/SimulacionDeGanancia` (solo lectura, permitida a propósito en `CuotasSeparadasTest`).
    - **Regla `dinero_real`: NO SIRVE para apostar con dinero real en ningún mercado.** En 2026/27, solo de práctica.
      Ganador: le gana a lo normal, pero pierde dinero en los dos exámenes (−29.3 u, ROI −4.8 % ± 4.7 en 604 apuestas;
      −8.1 u, −1.4 % ± 4.9 en 577) y en el examen 2 no está calibrado (dijo 71.7 %, pasó 75.7 %: se queda corto).
      Goles totales: le gana a lo normal por poco y está calibrado, pero pierde (−46.3 u, −5.5 % ± 4.9 en 835; −55.8 u,
      −9.4 % ± 6.0 en 592).
    - Sencillas, todo junto (Alta + Media-alta): ROI −2.3 % ± 2.5 (estudio), −5.3 % ± 3.6 (examen 1), −5.5 % ± 4.0
      (examen 2). Ningún mercado y nivel gana en los dos exámenes con 200 apuestas: Ganador Alta +0.9 / −2.2 % (174 y
      146 apuestas; acierta 85 / 82 %, cuota media 1.19), Más de 2.5 Alta −3.2 / +12.8 % (53 y 44). El peor es "Menos
      de 2.5" Media-alta: −9.8 / −14.5 % (dice 68 %, pasa 59 / 55 %), el sesgo de pocos goles del paso 3. Por grupo,
      ningún grupo gana en los dos exámenes.
    - Contra los favoritos más claros de Bet365, con la misma cantidad de apuestas: 1X2 Bet365 −0.5 / −1.7 % contra el
      modelo −4.8 / −1.4 %; 2.5 Bet365 −4.0 / −6.3 % contra −5.5 / −9.4 %. Apostar a todos los favoritos de Bet365
      pierde ~4-6 % (el margen de la casa). El modelo no le saca ventaja a la cuota.
    - Rachas en sencillas (exámenes): racha perdedora más larga 6 y 9 (Ganador 3 y 4; más/menos 2.5 7 y 12); peor
      caída 78.6 y 68.1 u (78 % y 67 % de una banca de 100 u).
    - Combinadas al azar, una por fin de semana (viernes a lunes, ~40 por examen), percentiles 5 / 50 / 95 de 1000
      repeticiones. De 3: ganadas ~28-29 % (el modelo dice 34 %), ROI −23 / −19 % de mediana (rango −52 a +13 %).
      De 5: ganadas ~13 % (dice 16.5 %), ROI −31 % de mediana. De 10: la mediana no gana ninguna (dice 2.7 %),
      ROI −100 % de mediana, racha perdedora de toda la temporada. Las combinadas aciertan menos de lo que dice el
      producto de probabilidades.
    - Limitaciones: la cuota es la de antes del cierre (ligas grandes) o la de cierre (new/), que saben más que el modelo
      al inicio del día; no hay cuotas de copas ni de otros mercados (córners, tarjetas, doble oportunidad...).
11. Lo que no se puede examinar (goleador, bajas, xG): lectura del historial de 2026/27. Hecho (2026-12-04):
    `php artisan historial:vigilar` (segundos, solo lee el historial, sin cuotas) mide cada punto con los pronósticos
    fijos de 2026/27 y dice cuánto falta para su meta. Metas: "dijo contra pasó" a ±3 puntos pide ~1,000 opciones
    (4 × p × (1 − p) / 0.03²); las comparaciones de Brier, tantos partidos como un examen de liga (360-760). Con menos
    de 30 partidos marca "pocos datos". Al 2026-12-04 hay 1 partido corregido: nada se puede leer todavía.

    | Qué | Por qué no se examinó | Riesgo | Nivel máximo mientras tanto | Cómo se vigila | Meta (con LaLiga + Premier, ~20 partidos por semana) |
    |---|---|---|---|---|---|
    | Goleador ("sí marca") | No hay tablas de goleadores de temporadas pasadas | Inflado (penaltis, partidos jugados en vez de minutos, `acercar` a mano): Raphinha 62 % | Media (tope actual); casi todos quedan en Baja | `historial:vigilar` punto 1 por franjas; `/historial` tipo Goleador | 1,000 opciones (~5 semanas) y 300 de 35 % o más (~10 semanas) |
    | Doblete | Igual | Menor: probabilidades de 1-25 % | Sin nivel (como ahora) | Punto 1 | 1,000 opciones (~5 semanas); con p tan bajas solo detecta errores grandes |
    | Ajuste por bajas y revisión | No hay lesionados de temporadas pasadas; valores elegidos a mano | Ajuste mal medido; bajas no marcadas (al 2026-12-04, ninguna) | Sin tope; una baja clave baja un nivel. Sin revisión: aviso de Sofascore | Punto 2; `/historial` "Ajuste por bajas" y revisados contra no revisados | 100 partidos con baja marcada (depende del administrador: a 3 por jornada, ~1 temporada) |
    | Árbitro en el día a día | Solo la Premier tenía árbitro en el examen, y no mejoró; LaLiga lo usa (football-data.org) sin examen | El factor puede empeorar las tarjetas | Media (tope de tarjetas). Desde la 2.6.1 el árbitro no entra (solo información): se vigila qué habría pasado con él | Punto 3: Brier sin árbitro − con árbitro (recalculado con el factor guardado), y "dijo contra pasó" con y sin árbitro | 360 partidos con árbitro (~1 temporada de Premier) |
    | Copas 2025/26 y copas en curso | El plan gratis no tiene copas de 2025; el cruzado solo se examinó con 2024/25 | Rotaciones, cambio de nivel de las ligas; los factores no se reajustan | Media (tope de copas hasta las alineaciones) | Punto 4: opciones Media y Brier contra lo normal del modelo cruzado; `/historial` por liga | 300 partidos de copa y 1,000 opciones Media (Champions: 189 por temporada; más de 1 temporada sin plan Pro) |
    | xG (segunda lectura) | Los CSV solo traen xG desde 2026/27 | Ninguno en el pronóstico: no entra en la probabilidad | Solo información (como ahora) | Punto 5: Brier del xG − Brier oficial en 1X2, más de 2.5 y ambos marcan | 760 partidos (~1 temporada) |
    | Córners, tarjetas y remates en América y en copas | Sin estadísticas sin plan Pro | Ninguno: no se muestran ("sin datos") | No se muestran | No se puede hasta tener plan Pro | - |
    | Alineaciones y lesionados | No hay datos con el plan gratis | Bajas y rotaciones que el modelo no ve, sobre todo en copas y al final de la temporada | Copas en Media; ligas con el aviso de Sofascore | Punto 2 (revisados contra no revisados); con plan Pro, comparar el pronóstico de 1 hora antes | Con plan Pro |
    | Ganancia en mercados sin cuota Bet365 (doble oportunidad, goles por equipo, ambos marcan, 1.5 y 3.5, córners, tarjetas, remates, goleador) | Solo hay cuotas de 1X2 y más/menos 2.5 | Su calibración y Brier sí se examinaron, pero no si dan dinero; en 1X2 y 2.5 se pierde | El nivel no cambia (habla de probabilidad); ningún mercado para dinero real | Modo práctica de la Fase 5 con la cuota Bet365 anotada en cada apuesta: ROI por tipo | 200 apuestas por tipo para la regla (margen ~±10 %); ~2,000 para ±3 % |
12. Resultados, decisiones y cierre. Hecho (2026-12-04):
    - Reglas de `config/examenes.php` y su veredicto:

    | Regla | Qué pregunta | Veredicto | Qué se hizo |
    |---|---|---|---|
    | `memoriza` | ¿Rinde peor en los exámenes que en el estudio (se aprendió los datos de memoria)? | **No memoriza.** 5 alertas, ninguna de memoria: temporadas más difíciles o sesgos que ya estaban en el estudio (paso 3) | Nada |
    | `senales` | ¿Las señales de patrones mejoran el pronóstico si bajan el nivel? | **No.** Avisan ~1 punto, pero no mejoran el Brier en ningún examen (paso 7) | Siguen apagadas, solo información |
    | `tope_media` | ¿Córners y tarjetas pueden pasar de Media? | **Algunos lados sí** (paso 8): córners local más, visita más, visita menos y "quién más" local; tarjetas local y visita (más y menos) y total menos. Los demás no | Esos lados suben (2.6.1) |
    | `arbitro` | ¿El árbitro mejora las tarjetas de la Premier en los dos exámenes? | **No** (examen 1 empeora, examen 2 igual) | Apagado (2.6.1); se muestra como información |
    | `ascendidos` | ¿Arrancar a los ascendidos con su fuerza de abajo y el tipo de cambio es mejor? | **No se adopta:** igual en todo (paso 9) | Sin cambio |
    | `cruzado` | ¿El modelo de copas aguanta el examen 2024/25? | **Se mantiene:** dentro del margen del estudio; el tipo de cambio ayuda mucho (paso 6) | Sin cambio; factores congelados |
    | `dinero_real` | ¿Listo para apostar con dinero real? | **No.** Ganador y Goles totales pierden dinero en los dos exámenes (paso 10) | 2026/27 solo de práctica |

    - **Versión 2.6.1** (huella `30b6d2aaf77e`): solo lo que dictan las reglas y precauciones. Nada se recalibró; ninguna
      probabilidad de goles cambia.
      - Topes (`config/confianza.php`): `maximo_media` va por comienzos de "mercado:opción" y `pueden_subir` deja pasar los
        lados que cumplieron `tope_media`. Precaución (motivo `tope:precaucion`): "Ambos marcan" (sí y no) y "Menos de 2.5"
        goles, máximo Media hasta la 2.7. `EscalaDeConfianza::topes` recibe la opción.
      - Árbitro: `modelo.arbitro_en_tarjetas` = false. El factor se guarda en `details.conteos.tarjetas` con
        `arbitro_aplicado`; el reporte lo muestra como información ("solo información: no cambia estas probabilidades")
        y "arbitro" ya no es un dato que falta. `historial:vigilar` mide qué habría pasado con él. El motor del examen,
        `modelo:control-calibracion` y `confianza:control` siguen la misma opción.
      - Señales apagadas; ascendidos sin cambio.
      - Comandos del examen: los resultados son de la 2.6 (sigue en `config/examenes.php` como registro). Los que solo leen
        lo guardado (`examen:resultados`, `examen:contra-normal`, `examen:bet365`, `examen:corners-tarjetas`,
        `examen:ganancia`, y `examen:senales` y `examen:ascendidos` ya calculados) avisan que los números son del modelo
        2.6 y siguen. Los que recalculan con el modelo (`examen:correr`, `examen:comprobar`, `examen:copas`, contar señales
        y calcular ascendidos) se niegan con un mensaje claro (`ModeloCongelado::aviso` y `rechazo`). Las pruebas del
        motor usan `congelarModeloParaPruebas()` (tests/Pest.php).
    - **Ligas:** columna `competitions.calibration`, separada de `active`. De calibración (ajustan parámetros): solo LaLiga
      y Premier (`modelo:calibrar`, `modelo:control-calibracion`, `confianza:control`; el control sigue con los mismos
      1,520 partidos de ajuste y 2,058 de control). Activas (se pronostican y se muestran): además Serie A, Bundesliga y
      Ligue 1, con goleadores de football-data.org (`fuentes.goleadores`: 3 consultas más a football-data.org en cada
      `datos:actualizar`, ninguna a API-Football) y zonas de tabla en `config/ligas.php`. `tabla:ver` acepta "país
      nombre" ("Germany Bundesliga") y, con dos del mismo nombre, toma la activa.
    - Primeros pronósticos 2.6.1 (2026-12-04): 46 partidos de las 5 ligas. Los de la 2.6 quedan guardados; `/historial`
      separa las versiones.

## Plan de práctica 2026/27 (Fase 4, paso 11, 2026-12-04)

La regla `dinero_real` no se cumplió (paso 10): en 2026/27 el sistema se usa **solo de práctica, sin dinero real**,
con la versión 2.6.1 (cierre de la Fase 4) en LaLiga, Premier, Serie A, Bundesliga y Ligue 1.

- Qué se hace: se usan la lista y el reporte como siempre. Desde la Fase 5, cada apuesta se anota en el modo práctica
  con la cuota Bet365 de ese momento (todos los mercados, también córners y tarjetas), solo para medir la ganancia.
  El modelo nunca lee esas cuotas.
- Qué se revisa:
  - Cada semana (lo marca `ponerse-al-dia` con `historial:marcar`): `/historial`, "dijo contra pasó" por nivel
    (Alta y Media-alta a ±3 puntos) y el Brier contra lo normal por tipo de mercado.
  - Cada mes: `php artisan historial:vigilar` (lo que no se pudo examinar y cuánto falta para cada meta) y la ganancia
    de práctica por tipo de mercado (cuando exista la Fase 5).
- Cuándo se vuelve a evaluar:
  - A mitad de temporada (fin de enero de 2027): solo lectura; no se cambia nada salvo un error claro.
  - Al terminar la temporada (junio de 2027), o antes si una versión nueva (2.7) está lista: con la misma regla
    `dinero_real`, aplicada a las apuestas de práctica de 2026/27 (pronósticos fijos antes del inicio, cuota anotada):
    por tipo de mercado, le gana a lo normal, calibrado a ±3 puntos, ganancia de 0 o más y 200 apuestas o más.
    Si se cumple, se puede pasar a dinero real solo en esos tipos y niveles.
- Una versión nueva (2.7) es un modelo nuevo: los exámenes ya no la protegen. Su historial empieza el día que se
  activa y se evalúa aparte (`/historial` separa las versiones).

## Versión 2.7: plan (no hecha, 2026-12-04)

La 2.7 sería un modelo nuevo: los exámenes (2024/25 y 2025/26) ya se vieron y no la protegen. **Nada de esto se ajusta
ni se decide con los exámenes.** Se prueba con 2026/27: cada cambio se pronostica walk-forward (solo partidos
anteriores) sobre los partidos ya jugados de 2026/27 y se compara con la 2.6.1 en los mismos partidos (Brier y "dijo
contra pasó", margen de 2 errores estándar agrupando por partido). Se adopta solo si mejora con margen que no cruce
cero. Primera lectura a mitad de temporada (fin de enero de 2027, solo lectura); decisión al terminar la temporada.

Qué se prueba:
1. **Sesgo hacia pocos goles.** "Menos de 2.5" sale inflado 3 a 6 puntos y "No marcan los dos" ~6 puntos (dice ~58 %,
   pasa ~52 %), en estudio y exámenes (Fase 4, pasos 3, 4 y 10). Posibles causas: la corrección Dixon-Coles (ρ) o suponer
   goles independientes. Probar otro ρ, una distribución con dependencia entre los goles de los dos equipos o un poco
   más de variación. Si se corrige, quitar la precaución (`confianza.maximo_media.precaucion`).
2. **Descendidos tratados como ascendidos.** `HistorialDeLiga::ascendidos` marca a todo equipo nuevo en la liga, también
   a los que bajan de la división de arriba (Championship y League One, 3 por temporada), que arrancan en −0.20. Probar
   que arranquen con su fuerza de la división de arriba y el tipo de cambio. No toca LaLiga ni Premier (solo reciben
   ascendidos), pero sí a las segundas divisiones y la fuerza en su liga del modelo cruzado.
3. **Árbitro en Championship, League One y League Two.** Mejoró las tarjetas en los dos exámenes (+0.0008 a +0.0020 de
   Brier), pero la regla solo hablaba de la Premier. Medirlo con los partidos de 2026/27 de esas ligas (sus CSV traen
   árbitro); si se confirma, encenderlo solo en ellas (hoy no se pronostican: solo sirve si se activan).
4. **Recalibrar con las 5 ligas.** Ajustar los parámetros con LaLiga, Premier, Serie A, Bundesliga y Ligue 1 (y, por ser
   un modelo nuevo, con todas las temporadas hasta 2025/26). Después, `competitions.calibration` = true en las cinco y
   ya no quedan ligas de control: la única prueba es 2026/27.

5. **Líneas alrededor de lo esperado** (pedido del usuario, 2026-12-04). Hoy las líneas son fijas (`modelo.lineas`;
   goles 1.5 a 3.5 en `MercadosDeGoles`) y a veces quedan lejos del esperado (Frosinone – Inter: 36.1 remates
   esperados y líneas 20.5 a 24.5, todas de 93 a 98 %). Mientras tanto, el reporte muestra el rango completo solo para
   ver (`RangoDeLineas`, sin nivel, no se guarda). Para la 2.7:
   - Líneas que se acomodan alrededor del esperado (rangos como los de `presentacion.rango_de_lineas`).
   - Generalizar "lo normal" (`LoNormal`), el historial (`Eventos::catalogo`, `CorrectorDeOpciones`) y los controles
     (`ControlDeConfianza`, `ControlDeCalibracion`) a cualquier línea, no solo a las de `modelo.lineas`.
   - Que `confianza.pueden_subir` sea por línea probada, no por lado (hoy una línea nueva de un lado que pasó heredaría
     el permiso sin examen).
   - Examen con datos de 2026/27 (walk-forward, como el resto de la 2.7): calibración por distancia al esperado, no por
     línea fija. Hasta tener datos suficientes, sin nivel o máximo Media.

También candidatos (si hay tiempo): el tipo de cambio entre divisiones del mismo país se queda corto (paso 6) y el
goleador puede estar inflado (paso 11, `historial:vigilar`).

Al hacerla: subir `modelo.version` a 2.7 (cambia la huella), sus pronósticos se guardan aparte y su historial empieza el
día que se activa. La regla `dinero_real` se le aplica con sus propias apuestas de práctica.

## Fase 5: plan aprobado (2026-12-04), cerrada el 2026-12-04

**Resumen de la fase.** Sin consultas a la API; no cambia el modelo ni la huella (sigue la versión 2.6.1).
- Apuestas por usuario (`bets`, `bet_selections`, `bet_settings`), separadas del modelo: la cuota que anota el usuario
  solo mide la ganancia. **Práctica** (por defecto; 1 % de la banca, máximo 2 %, media unidad; límites −3 u por día y
  −6 u por semana; solo Media o más; sin repetir una opción pendiente) y **registro real** (la verdad: monto libre,
  cualquier nivel o sin pronóstico, nada se bloquea, solo avisos). Dinero real bloqueado hasta junio de 2027.
- Anotar desde el reporte, armador de folds (en la sesión), liquidación diaria con el historial y "Mis apuestas".
- **Apostador fantasma** (`practica:automatica`, semanal): el sistema solo, 1 unidad a cada opción de 1X2 y más/menos
  2.5 de nivel Media o más, desde la 2.6.1, con la cuota Bet365 del CSV (antes del partido o de cierre).
- **Estadísticas** (`/apuestas/estadisticas`): avance hacia `dinero_real` (Alta + Media-alta, la regla de la Fase 4),
  fantasma, mi práctica (contra el fantasma) y mi registro real; por mes, rachas y caídas.
- `CuotasSeparadasTest` revisa todas las clases y vistas de la fase.

Sin consultas a la API. No cambia el modelo ni la huella.

Decisiones (del usuario, 2026-12-04):
- **Modo práctica por defecto** (la regla `dinero_real` no se cumplió). El modo "dinero real" aparece bloqueado hasta la
  revisión de junio de 2027. Cada usuario ve solo sus apuestas (ni el administrador ve las de otros).
- **Anotar:** desde una opción del pronóstico guardado (Media o más; sin marcador exacto ni doblete), solo antes del
  inicio. Se copian la probabilidad, el nivel, lo normal y la versión de ese momento. La cuota Bet365 la escribe el
  usuario a mano y va solo a las tablas de apuestas: el modelo nunca la lee, nada la compara con la probabilidad ni
  recomienda apuestas por ella (`CuotasSeparadasTest`). Después del inicio no se edita ni se borra.
- **Unidades:** banca de práctica del usuario, 1 % por apuesta (máximo 2 %), media unidad permitida, nunca más (no hay
  campo de monto). Cambiar banca o porcentaje vale desde el lunes siguiente y no se puede subir si el mes va en pérdida.
- **Límites:** −3 unidades al día y −6 a la semana (lunes a domingo, hora de El Salvador). Cuentan lo perdido más lo que
  está en juego. Al llegar, no deja anotar hasta el día o la semana siguiente. Bajar un límite vale al momento; subirlo,
  desde la semana siguiente.
- **Folds:** máximo 3 (en ajustes hasta 5, con aviso), partidos distintos, 1 unidad. Cuota = producto de las cuotas
  anotadas; una selección anulada cuenta con cuota 1. Aviso fijo: en los exámenes, de 3 ganaron ~28 % (decía 34 %), de
  5 ~13 % (decía 16.5 %); con 10 casi nunca se gana.
- **Práctica automática:** cada semana, después de `csv:importar` (en `ponerse-al-dia`), se simulan solas las opciones
  de 2026/27 de 1X2 y más/menos 2.5 con cuota Bet365 de los CSV, como el paso 10 de la Fase 4, en `app/Evaluacion`. Se
  guardan las de nivel Media o más, pero **el avance hacia `dinero_real` usa solo Alta y Media-alta**, como la regla
  registrada en la Fase 4, que no se cambia (corrección del usuario, paso 7). Solo pronósticos de la versión 2.6.1 en
  adelante (regla del 2026-07-01 en `apuestas.practica_automatica.reglas`). Separada del cuaderno del usuario (que mide
  solo sus elecciones).
- **Registro de apuestas reales:** el usuario puede anotar también lo que apuesta de verdad en Bet365, marcado "real
  (registro)", aparte de la práctica. No cuenta para `dinero_real` ni desbloquea nada; muestra su ganancia o pérdida
  real con las mismas rachas y caídas. **Cambio del usuario (2026-12-04): el registro muestra la verdad.** Esas apuestas
  ya se hicieron, así que en modo real:
  - Se anota el monto que de verdad se apostó (campo libre) y el fold del tamaño que fue (hasta 10 o más), con sus
    cuotas.
  - Nada se bloquea (ni límites ni máximo del fold): se muestra un aviso ("pasa tu unidad", "pasaste tu límite del
    día / de la semana", "fold de más de 3") y la apuesta queda marcada (`bets.warnings`: `pasa_unidad`, `limite_dia`,
    `limite_semana`, `fold_grande`) para contar cuántas veces se pasó.
  - La práctica sigue igual, con sus bloqueos.
  - **Opción B (usuario, 2026-12-04):** en real se anotan opciones con pronóstico de cualquier nivel (las Baja llevan el
    aviso `nivel_baja`) y también selecciones escritas a mano sin pronóstico (aviso `sin_pronostico`): el usuario marca
    si ganó, perdió o se anuló, y un fold con una de estas se liquida cuando la marque. En las estadísticas del modo
    real se separa "dentro del sistema" (todas las selecciones con pronóstico de nivel Media o más) de "fuera del
    sistema" (alguna Baja o sin pronóstico).
- **Estadísticas:** acierto, ganancia y ROI (margen agrupado por partido) por tipo de mercado y nivel; sencillas y folds
  aparte (folds por tamaño, dijo contra pasó frente al producto). Avance hacia `dinero_real` por tipo (Ganador y Goles
  totales, Alta + Media-alta, en vivo desde la 2.6.1): le gana a lo normal y calibrado a ±3 puntos con el historial;
  ganancia de 0 o más y 200 apuestas con el fantasma (paso 7).

Pasos (commit por paso, push en los pasos 4 y 8):
1. Tablas (`bet_settings`, `bets`, `bet_selections`) y `CuotasSeparadasTest` ampliada. Hecho (2026-12-04).
2. Ajustes: banca de práctica y real, porcentaje, límites, máximo del fold. Hecho (2026-12-04): `/apuestas/ajustes`,
   `App\Apuestas\AjustesDeApuestas`, `config/apuestas.php`. Cada cambio es una fila de `bet_settings` con su fecha
   (`valid_from`, texto 'AAAA-MM-DD' en hora de El Salvador). Lo que baja el riesgo (unidad más chica, límite más bajo,
   fold más corto) vale desde hoy; lo que lo sube, desde el lunes siguiente (fila aparte; volver a los valores de hoy la
   cancela). La unidad de práctica no sube si el mes va en pérdida (práctica liquidada del mes). La banca real vale
   desde hoy: solo marca las apuestas reales que pasan la unidad. Rangos: porcentaje 0.5-2 %, día 1-5 u, semana 1-15 u
   (no menor que el día), fold de práctica 1-5 (más de 3 con aviso).
3. Anotar una sencilla desde el reporte (práctica o real), con la copia del momento, la cuota a mano y los bloqueos.
   Hecho (2026-12-04): botón "Anotar apuesta" en el reporte → `/partidos/{id}/anotar` (lista de opciones con nivel del
   último pronóstico guardado; en práctica solo Media o más). Real sin pronóstico: `/apuestas/real/nueva`.
   `App\Apuestas\AnotadorDeApuestas` copia probabilidad, nivel, lo normal y versión (la selección apunta al pronóstico,
   no a la fila del mercado, que se recrea al recalcular). `LimitesDePerdida`: unidades del periodo = lo perdido (las
   ganancias compensan, pero nunca baja de 0) + lo que está en juego, en las apuestas anotadas ese día o semana. Ya sirve
   para folds (partidos distintos, máximo de los ajustes en práctica, `fold_grande` en real).
4. Liquidar (`apuestas:liquidar` en `ponerse-al-dia`, después de `historial:marcar`) y "Mis apuestas". Hecho
   (2026-12-04): `App\Apuestas\LiquidadorDeApuestas` lee el resultado que `historial:marcar` puso en el pronóstico copiado
   (acierto → ganada, fallo → perdida, anulada → anulada). Ganada: monto × (producto de las cuotas de las ganadas − 1);
   las anuladas cuentan con cuota 1. Un fold se pierde en cuanto pierde una selección. Las sin pronóstico y las "sin
   datos" esperan que el usuario las marque (botones Ganó / Perdió / Anulada); marcar liquida al momento. Una apuesta
   liquidada no se vuelve a tocar (correrlo dos veces no cambia nada). `/apuestas` ("Mis apuestas", menú Apuestas):
   filtro práctica o real, totales (apostado, te pagaron, saldo; en real, también dentro y fuera del sistema),
   pendientes arriba y liquidadas después, avisos de cada apuesta real. Una pendiente se puede borrar solo antes del
   inicio de todos sus partidos.
5. Armador de folds. Hecho (2026-12-04): botón "Agregar al fold" en el reporte (`/partidos/{id}/fold`) y "Mi fold"
   (`/apuestas/fold`, menú). El fold en armado vive en la sesión (`App\Apuestas\FoldEnArmado`), no en la base: quitar,
   vaciar, cuota de cada selección y anotar en práctica o real con `AnotadorDeApuestas` (sus reglas, sin duplicarlas).
   En el armado entran opciones de cualquier nivel y selecciones sin pronóstico (marcadas "solo para real"); al anotar
   en práctica, el anotador las rechaza. Muestra en líneas separadas la cuota total (producto de las cuotas, calculado
   en la pantalla) y la probabilidad del sistema de acertar todas (producto de las probabilidades, aproximada), con
   "Cada selección que agregas baja la probabilidad de acertar todas." Un partido que ya empezó se quita solo, con aviso.
   `OpcionesParaAnotar` junta lo que comparten anotar y el fold (último pronóstico por jugar y sus opciones).
   Corrección del usuario (2026-12-04): en práctica no se anota dos veces la misma opción del mismo partido mientras la
   primera siga pendiente, sola o dentro de un fold ("Ya anotaste esta opción en práctica."); en real sí.
   Corrección del usuario (paso 6): el sistema no muestra afirmaciones sin datos. El aviso de "Mi fold" lleva los
   números de `examen:ganancia` (medianas de 1000 repeticiones, ~40 combinadas por examen): de 3 ganaron 28-29 %
   (decía 34 %), de 5 12.5-13 % (decía 16.5 %), de 10 la mayoría de las temporadas ninguna (decía 2.8 %).
6. Práctica automática (el "apostador fantasma"). Hecho (2026-12-04): `App\Evaluacion\PracticaAutomatica`, comando
   `practica:automatica` (`--ver` solo muestra) y página `/apuestas/practica-automatica` (enlace en "Mis apuestas", la
   misma para todos). Tabla propia `practica_automatica` (aparte de `bets` y de las tablas del examen; una fila por
   partido, mercado y opción: correrla otra vez no duplica nada).
   - Elige solo el sistema: partidos desde la primera regla ya marcados por el historial; de cada uno, su pronóstico en
     vivo (`PronosticosEnVivo`: el último guardado antes del inicio, de la versión más alta); todas las opciones de 1X2
     y de más/menos 2.5 con los niveles de la regla de su fecha. `elegir()` no lee ninguna cuota (lo comprueba una
     prueba).
   - **Lo apostado queda fijo (2026-12-05):** una fila nunca cambia de partido, opción, pronóstico, versión, nivel ni
     probabilidad, y nunca se borra (llaves sin borrado en cascada: borrar su partido o su pronóstico falla;
     `UnirPartidosRepetidos` deja el partido que tiene lo apostado). Un partido ya apostado solo suma opciones de su
     mismo pronóstico. Solo cambian el resultado (el del historial en su propio pronóstico; "sin datos", "fuera de
     tiempo" u opción quitada = anulada con ganancia 0) y la cuota (la que faltaba, o la de antes en vez de la de
     cierre), y con ellos la ganancia. Cada cambio va a `practica_automatica_cambios` (fila, campo, antes, después,
     motivo, fecha); la página y el comando dicen cuántos hay.
   - **Reglas con fecha** (`apuestas.practica_automatica.reglas`, `App\Evaluacion\ReglasDelFantasma`): cada una
     (versión mínima y niveles) vale para los partidos que empiezan desde su día (hora de El Salvador). Para cambiarla se
     agrega una al final con fecha de hoy o después. Las ya usadas se anotan en `practica_automatica_reglas`: si una
     vieja se edita o se quita, o una nueva empieza antes de hoy, `practica:automatica` se niega. Cada fila guarda su
     regla (`regla`). La primera vez (2026-12-05) registró 4 opciones, sin cuota todavía.
   - Después, 1 unidad con la cuota Bet365 del CSV de esa opción: la de antes del partido; si falta, la de cierre
     (columna `odd_moment`). Sin cuota: "sin cuota", aparte y sin ganancia. Acierto = cuota − 1, fallo = −1, anulada = 0.
   - `odds_reference.moment` ('antes' o 'cierre'): `csv:importar` guarda ahora también las de cierre (B365CH, B365CD,
     B365CA, B365C>2.5, B365C<2.5). Las de los archivos `new/` ya jugados quedaron como 'cierre'. El reporte y las
     comparaciones de la Fase 4 leen una por partido con `OddsReference::preferida()` (antes; si no, cierre): los
     números de los exámenes no cambian (comprobado: `examen:ganancia` y `examen:bet365` iguales).
   - Resumen (`ResumenDePracticaAutomatica`): apuestas, aciertos, ganancia en unidades y ROI ± 2 errores estándar
     agrupando por partido, en total, por mercado y por nivel. Con menos de 200 apuestas
     (`apuestas.practica_automatica.minimo`): "Todavía pocos datos para concluir".
   - Corrección del usuario (paso 7): solo pronósticos de la 2.6.1 en adelante (`version_minima` de la regla; las
     anteriores son de desarrollo). `App\Services\Historial\PronosticosEnVivo` elige el pronóstico de cada partido para
     el fantasma y para el avance (compara versiones con `version_compare`).
7. Estadísticas y avance hacia `dinero_real`. Hecho (2026-12-04): página `/apuestas/estadisticas` (solo lectura; el menú
   de la sección Apuestas es `apuestas/_menu`: Mis apuestas, Estadísticas, Práctica automática, Ajustes). Texto fijo:
   "La decisión se toma en junio de 2027. Revisión de mitad de temporada: fines de enero de 2027." Nunca sugiere subir
   montos ni pasar a dinero real.
   - Avance hacia `dinero_real` (`App\Evaluacion\AvanceHaciaDineroReal`): la regla de `config/examenes.php` por tipo, con
     Alta + Media-alta. Le gana a lo normal (Brier más bajo) y calibrado (±3 puntos) con las opciones del historial de
     los pronósticos en vivo (`LectorDelHistorial::filasDe` y `TablasDelHistorial`; en goles, todas las líneas); ganancia
     de 0 o más y 200 apuestas con el fantasma (`ResumenDePracticaAutomatica::mercado`). Cada condición: ✓, ✗ o "faltan
     datos", y la barra "X de 200". Hasta las 200 apuestas, todas dicen "faltan datos" con su lectura de ahora.
   - Apostador fantasma: total, por mercado y por nivel, con "el sistema decía contra pasó", ganancia y ROI ± margen.
   - Mi práctica (`App\Apuestas\EstadisticasDeApuestas`, en unidades): total, sencillas contra folds, folds por tamaño,
     sencillas por mercado y nivel. En un fold, "decía" es el producto. "Tus elecciones contra el fantasma": ROI tuyo
     contra el del fantasma en los partidos de las mismas semanas, con la diferencia ± margen.
   - Mi registro real (en dinero): total, dentro y fuera del sistema, sencillas contra folds, folds por tamaño. Aviso:
     no cuenta para decidir si el sistema sirve.
   - Margen: fantasma agrupando por partido; apuestas del usuario, por apuesta. Con menos de 200 apuestas, "Todavía
     pocos datos para concluir" en cada fila. `Bet::dentroDelSistema()` pasó del controlador al modelo.
8. Por mes, rachas y caídas; pruebas, CLAUDE.md y lista de fases. Hecho (2026-12-04):
   - Estadísticas: por mes (apuestas, ganancia y ROI), racha perdedora más larga, rachas de 5 o más y peor caída desde el
     punto más alto, para el fantasma, mi práctica y mi registro real. Mismo cálculo de los exámenes:
     `ExamenGanancia::rachas` (recibe ahora la banca: el fantasma con 100 u como en los exámenes, la práctica con
     100 / porcentaje por apuesta, el real con la banca real en dinero; sin banca real, la caída va sin %). Meses y
     rachas en orden del primer partido de cada apuesta, en hora de El Salvador.
   - Fantasma: "En los exámenes, una racha de 6 a 9 perdidas seguidas fue normal": la racha más larga de las sencillas
     Alta + Media-alta en `examen:ganancia` (6 en el examen 1, 9 en el examen 2;
     `apuestas.practica_automatica.racha_de_los_examenes`).
   - "Tus elecciones contra el fantasma" compara solo tus sencillas (corrección del usuario: los folds tienen mucha más
     varianza y van aparte).
   - `CuotasSeparadasTest` ("cubre todas las clases y vistas de la Fase 5"): lista cerrada de los archivos de la fase,
     ninguna línea junta la cuota con la probabilidad (también en las vistas de `resources/views/apuestas`), y una clase
     nueva en `app/Apuestas` o `app/Evaluacion` obliga a revisarla.
   - Revisado en el navegador en tamaño de celular (390 px, con datos de prueba en una base aparte): Estadísticas y "Mis
     apuestas" caben sin desplazamiento horizontal. El menú de Apuestas pasó a pestañas (los filtros siguen siendo
     botones redondos) y el ROI de cada mes ya no se parte en dos líneas.

## Fase 5, ampliación: Crear apuesta (2026-12-06)

Pedido del usuario. No cambia el modelo, la huella, los niveles ni el fantasma. La cuota sigue siendo solo para medir la
ganancia (`CuotasSeparadasTest` cubre `LineaLibre`, `BetLeg` y `CrearApuestaController`).
- **Patas:** una apuesta tiene patas (`bet_legs`: un partido, su cuota, su resultado, `settled_odd`) y cada pata una o
  más condiciones (`bet_selections`, con `bet_leg_id`). Cuota total = producto de las patas. Sencilla = 1 pata de 1
  condición; fold = varias patas (partidos distintos). Migración `2026_12_06_000200_create_bet_legs` (con `base:copia`
  antes): cada selección vieja pasó a ser su propia pata con su cuota, su resultado y si se marcó a mano; nada se borró
  (al migrar había 0 apuestas; la prueba lo comprueba con datos de antes).
- **Líneas libres** (`App\Apuestas\LineaLibre`): goles, córners, tarjetas, remates y remates al arco **totales del
  partido**, Más o Menos de cualquier línea de 0.5 en 0.5. "Más de 6" = 7 o más (con 6, perdida); "Menos de 6" = 5 o
  menos. Al anotar se guardan el esperado y la probabilidad de esa línea con las fórmulas de `RangoDeLineas`
  (`delTotal`), sin nivel (`free_line`). Si la línea es .5 y el modelo la guarda con nivel, se enlaza a esa opción (con su
  nivel) y se liquida con el historial. Sin esperados (copas: solo goles), "sin dato del modelo". Hasta 6 condiciones por
  pata (`apuestas.condiciones_max`).
- **Liquidar** (`LiquidadorDeApuestas`): línea libre con el número real (marcador de 90 minutos; `fixture_stats` de los
  dos equipos, tarjetas = amarillas + rojas); sin número, espera (el usuario puede escribirlo; se le pide al pasar
  `historial.esperar_dias` o si no hay datos del modelo); cancelado o en la mesa, anulada. Pata ganada si ganan todas,
  perdida si pierde una, anulada si se anulan todas; si se anula alguna y las demás ganan, la marca el usuario (Ganó con
  la cuota que pagó Bet365, en `settled_odd`; Perdió; Anulada). Apuesta: perdida si pierde una pata; ganada con el
  producto de las cuotas de las patas ganadas.
- **Corregir número** (lo que dijo Bet365): en las líneas libres de un partido terminado. Guarda `actual` (el usado) y
  `actual_source` (el de la fuente), marca `corrected` y vuelve a liquidar la condición, la pata y la apuesta (también
  si ya estaba liquidada). Las condiciones enlazadas a una opción del modelo guardan el número solo para mostrarlo.
- **Práctica:** las líneas libres se permiten (sin nivel); las opciones del modelo siguen pidiendo Media o más.
- **Páginas:** botón "Crear apuesta" en el reporte (`/partidos/{id}/crear-apuesta`, Alpine `crearApuesta`): filas de
  mercado, Más/Menos y línea (− / +) con el esperado (local – visita), la probabilidad, el nivel o "sin nivel" y "7 o
  más"; probabilidad de todas = producto (aproximada, "en un mismo partido sí dependen"). "Anotar apuesta" (práctica o
  real) o "Agregar a Mi fold". Mi fold (`FoldEnArmado::patas`): patas con sus condiciones y una cuota por pata; el "+"
  de una opción de un partido que ya está suma esa opción a su pata (la clave cambia: la cuota se vuelve a pedir); una
  sola pata de 2 condiciones o más ya se anota. Mis apuestas: cada pata con sus condiciones ✓/✗, "hubo N", "Corregir
  número" y "corregido a mano (la fuente decía 6)".
- **Estadísticas:** Crear apuesta y "Con líneas libres" en su propio grupo, fuera de sencillas, folds, la comparación con
  el fantasma y el avance hacia `dinero_real` (que sigue saliendo solo del fantasma). "Aciertos por condición" (cada
  condición sola, por mercado), "Por margen entre la línea y el esperado" (a favor = esperado − línea en Más, línea −
  esperado en Menos; tramos 2 o más, 1 a 2, 0 a 1 y en contra, `apuestas.margenes`; pocos datos con menos de 30) y
  "Correcciones: N (córners X, …)".
- **Telegram:** cada pata y sus condiciones con el número real, sin cuotas ("✅ Córners: Más de 6 · hubo 11").

## Decisiones aprobadas (Fase 5)

Tomadas solas, eligiendo la opción más segura, mientras el usuario no estaba; el usuario las aprobó tal cual el
2026-12-04. Las dudas nuevas van primero en "Dudas para revisar" (debajo) hasta que el usuario las apruebe.

1. **Apuestas reales también solo antes del inicio.** El paso 3 dice "solo antes de que empiece el partido" y se
   aplicó a los dos modos, para que nadie anote una apuesta con el resultado ya a la vista. Una real olvidada se puede
   anotar después como "sin pronóstico" (sin la copia del modelo). ¿Permitir las reales después del inicio?
2. **Límites:** cuentan las apuestas por el día y la semana en que se anotaron (no por la fecha del partido). Las
   ganancias compensan pérdidas del mismo periodo, pero no dan margen extra (lo perdido nunca baja de 0).
3. **Apuestas reales sin banca real:** se piden la banca real en los ajustes antes de anotar la primera real (hace falta
   para la unidad real, los avisos y los límites en unidades).
4. **Marcador exacto y doblete** no tienen nivel y no salen en la lista para anotar. En real se anotan como "sin
   pronóstico".
5. **"Sin datos" del historial** (por ejemplo, córners de un partido sin CSV o goleador dudoso): la selección no se anula
   sola; espera a que el usuario la marque, igual que las sin pronóstico (Bet365 sí sabe el resultado).
6. **Fold perdido al primer fallo**, como Bet365, aunque falten selecciones. Las que faltan se completan después sin
   cambiar la apuesta (sirven para las estadísticas por selección).
7. **Borrar:** solo una apuesta pendiente con todos sus partidos por empezar. Las que tienen una selección sin pronóstico
   no se borran (no hay hora de inicio). Después del inicio, nada se borra ni se edita.
8. **Totales de "Mis apuestas":** apostado, "te pagaron" (incluye lo devuelto por las anuladas) y saldo cuentan solo las
   liquidadas; lo pendiente sale aparte como "en juego".
9. **`apuestas:liquidar` corre una vez al día** (como `historial:marcar`, del que depende): una apuesta ganada se ve
   liquidada al día siguiente del partido. Marcar a mano liquida al momento.
10. **Un fold necesita al menos 2 selecciones**; para una sola se usa "Anotar apuesta" (paso 5).
11. **La foto del pronóstico se toma al anotar el fold**, no al agregar cada selección (si se recalculó en medio, se
    guarda lo último).
12. **El fold en armado se pierde al cerrar la sesión** (vive en la sesión, como se pidió).

Del paso 6, aprobadas el 2026-12-04:

13. **Anuladas del fantasma:** devuelven la unidad; no cuentan como apuesta ni en el ROI (se guardan con ganancia 0).
14. **"Esta temporada"** = partidos desde el 2026-07-01, de todas las competiciones con pronóstico. Las copas no tienen
    cuota Bet365: salen como "sin cuota".
15. **Cuota de antes o de cierre por opción** (no por mercado): si a una opción le falta la de antes, se usa su cierre.
16. **Una opción sin marcar todavía** (o "sin datos") no entra; entra en la siguiente corrida cuando el historial la marque.
17. **El fantasma corre cada semana** (después de `apuestas:liquidar`), y otra vez si `csv:importar` se repite. Un
    partido del lunes entra la semana siguiente.
18. **Página del fantasma para todos los usuarios**, aparte de "Mis apuestas" (es del sistema, no de un usuario).
19. **Cuotas de cierre guardadas para toda la tabla**, no solo para el fantasma; el reporte sigue mostrando la de antes.

Del paso 7, aprobadas el 2026-12-04:

20. **"Faltan datos" hasta las 200 apuestas** en las cuatro condiciones del avance (con su lectura de ahora), para no
    mostrar un ✓ o ✗ con 10 partidos. Con 200 o más, cada una da ✓ o ✗ como en la Fase 4 (le gana a lo normal: Brier
    más bajo, sin pedir margen).
21. **Las mismas semanas** (con un ajuste del usuario): cada sencilla tuya de práctica cuenta en la semana (lunes a
    domingo, hora de El Salvador) de su partido; el fantasma, en la de su partido. Solo tus sencillas, contra todas las
    del fantasma de esas semanas (Media o más); los folds van aparte. El margen de la diferencia suma los dos márgenes
    como si fueran independientes (aproximado: son los mismos partidos).
22. **Pocos datos = menos de 200 apuestas** en todas las secciones (la misma cifra de la regla), también en tu práctica
    y tu registro real.
23. **Por mes, rachas y caídas:** sí, hechos en el paso 8.

## Dudas para revisar

1. **Fase 6A, resultados de apuestas:** hay un solo chat (el del `.env`), así que se avisan solo las apuestas del
   administrador (el primero por id), para no mostrar las de otros usuarios. Cuando cada usuario tenga su chat (6B), cada
   quien recibirá las suyas.

## Fuentes de datos por competición

No hay marcador en vivo; el sistema muestra el resultado final cuando el partido termina.

Estado al 2026-12-04. El plan gratis de API-Football solo permite las temporadas 2022 a 2024.

| Competición | Temporada actual con plan gratis | Solo con API-Football Pro |
|---|---|---|
| LaLiga, Premier | CSV: resultados, remates, córners, faltas, tarjetas, xG. Árbitro solo en Premier. football-data.org: calendario (hora, jornada), resultados del día, goleadores, asistencias y plantillas | Lesionados y alineaciones (falta programarlo) |
| Serie A, Bundesliga, Ligue 1 | CSV: resultados, remates, córners, faltas, tarjetas. football-data.org: calendario, goleadores, asistencias y plantillas. Activas desde el cierre de la Fase 4 (se pronostican; no son de calibración) | Lesionados y alineaciones (falta programarlo) |
| Champions | football-data.org: resultados, goles, goleadores y plantillas | Córners, faltas, tarjetas, remates, lesionados (automático) |
| Europa League, Conference | Sin fuente | Partidos, córners, faltas, tarjetas, remates, lesionados (automático) |
| Brasileirão | football-data.org: resultados, goles y goleadores. CSV `new/BRA`: resultados | Córners, tarjetas, remates (falta programarlo) |
| Liga MX, MLS, Argentina | CSV `new/MEX`, `new/USA`, `new/ARG`: solo resultados | Falta programarlo |
| Ligas extra (solo datos del modelo cruzado) | CSV: Championship, League One y Two, Segunda, Serie B, 2. Bundesliga, Ligue 2, Eredivisie, Bélgica, Portugal, Turquía, Grecia, Escocia. CSV `new/` (solo resultados): Austria, Suiza, Dinamarca, Noruega, Suecia, Polonia, Rumania | - |
| Copas nacionales, europeas y de América 2022-2024 | Descargadas una vez con `copas:descargar` (solo resultados) | - |
| Libertadores, Sudamericana, Concacaf, copas de Brasil y Argentina (temporada actual) | Sin fuente | Falta programarlo |

- Temporadas 2022 a 2024: API-Football gratis permite cualquier competición, gastando consultas.
- Pasar a Pro: en `.env`, `API_FOOTBALL_PLAN=pro`, `API_FOOTBALL_DAILY_LIMIT=7500` y `API_FOOTBALL_PER_MINUTE=300`; luego
  `docker compose restart app queue scheduler`. La parte Pro está probada con respuestas simuladas, no con un plan Pro real.
- Cuotas: solo las de Bet365 de los CSV, en `odds_reference`, la de antes del partido y la de cierre (`moment`; en los
  archivos `new/` solo hay de cierre). Se lee una por partido con `OddsReference::preferida()`. Las de
  football-data.org no se guardan.
- `csv:importar` baja todas las competiciones con CSV, activas o no (una vez por semana, solo la temporada actual).
- Próximos partidos: `csv:proximos` (cada día, `fixtures.csv` y `new_league_fixtures.csv`: solo unos días, con árbitro
  de la Premier) y el calendario de las 5 grandes de football-data.org (`datos:actualizar`). De football-data.org
  solo se guardan partidos de equipos ya emparejados con su nombre del CSV; los demás salen como aviso.
  El servidor de football-data.co.uk a veces corta descargas: el importador rechaza un archivo incompleto.
- Los nombres de cada fuente se emparejan en `team_aliases` y se corrigen en `/admin/equipos`.

## Pendientes para otras fases

Todo lo que se deje para después se anota aquí, en la sección de su fase.

### Pendientes antes de usar el sistema para apostar

- El plan gratis de API-Football solo permite las temporadas 2022 a 2024 (comprobado el 2026-12-02).
  Para partidos actuales hay que pasar al plan Pro y subir `API_FOOTBALL_DAILY_LIMIT`.

### Pendientes del plan Pro

- Bajas desde la API: llenar las bajas con los lesionados y las alineaciones de API-Football, emparejar los nombres con
  la tabla de goleadores (football-data.org) y dejar que el administrador solo revise y elija el impacto de defensas y
  porteros.
- Estadísticas de copa (febrero de 2027, al comprar el mes de Pro): córners, tarjetas, remates y faltas de la Champions
  desde API-Football, en una tabla aparte (por ejemplo `estadisticas_de_copa`, con columna `fuente`; nunca en
  `fixture_stats`). Solo presentación ("En esta Champions" y "Cómo llegan", en vez de los "—"), con una prueba que vigile
  que el modelo no la lee (como la de EnSuLiga). La tarea va en `ponerse-al-dia`; si falla o tarda, se salta y se
  reintenta la hora siguiente. Su uso en el modelo se decide después, con examen.

### Pendientes para la Fase 2 (cerrada el 2026-12-03)

Los 12 pasos están hechos. Quedan abiertos:
- Ajustar el diseño del reporte cuando el usuario mande las capturas de Previa90.
- Con plan Pro, pedir lesionados y alineaciones de las ligas.
- La regla de pedir cada fecha una sola vez a API-Football (resultados y cambios de horario).

Notas de la fase:

- Las posiciones se calculan con nuestros resultados (`TablaDeLiga`, paso 4), no se guardan en `standings`.
  Esa tabla queda para comparar con la API cuando haya plan Pro. Zonas y sanciones en `config/ligas.php`
  (aproximadas: revisarlas cada temporada y al activar otra liga).
- Los partidos de una fecha se piden una sola vez: los resultados y cambios de horario hay que actualizarlos
  por partido o ajustar esa regla.

- Decidir cómo usa el modelo el xG. Los CSV de LaLiga y Premier solo lo traen en 2026/27: no hay xG en
  2022/23 a 2025/26, así que no se puede validar con las temporadas de la Fase 4.
- Con plan Pro, `datos:actualizar` solo completa Champions, Europa y Conference. Falta pedir lesionados y
  alineaciones de las ligas (LaLiga, Premier, etc.).
- Al activar Pro, revisar la pantalla de nombres de equipos. Al corregir un nombre, el partido que había quedado
  repetido (uno por fuente) se une solo; las cuotas Bet365 de la copia borrada vuelven en el siguiente `csv:importar`.
  Los nombres que no se parecen van en `config/equipos.php` y se aplican con `equipos:equivalencias`.
- Los CSV de LaLiga no traen el árbitro (los de Premier sí). football-data.org trae el de los partidos de LaLiga
  2026/27 y el administrador puede elegirlo en el reporte, de la lista de nombres guardados. En la Premier se ignora
  el de football-data.org (`fuentes.arbitro_del_csv`): lo escribe distinto que los CSV ("Michael Oliver" contra
  "M Oliver").

- Mercado de doble oportunidad (1X, X2, 12).
- Goleador (hecho en el paso 6): goles esperados del equipo × parte de los goles del equipo que hace el jugador
  por partido jugado, con Poisson. Límites que hay que revisar:
  - football-data.org da partidos jugados, no titularidades ni minutos: un suplente habitual sale con menos
    probabilidad de la que tendría como titular. Se muestra "si juega como hasta ahora".
  - Con pocos partidos jugados la parte podía salir inflada: se acerca a su ritmo contando todos los partidos del
    equipo, con 5 partidos imaginarios (`modelo.goleador.acercar`, elegido a mano). No hay goleadores de temporadas
    pasadas para calibrarlo: revisar ese 5 con el historial de aciertos de 2026/27 (o con la API en plan Pro).
- Modelo cruzado de competiciones (Champions, Europa, Conference y copas nacionales): usar los datos de liga de cada
  equipo (incluidas segundas divisiones), con un factor de fuerza por liga/división y otro por competición.
  Calcular los factores con los partidos 2022-2024 de API-Football (gasta consultas: avisar antes).
  Permitir ingresar un partido a mano.
- Próximos partidos (paso 9, hecho). openfootball no sirve: no tiene calendarios de copas 2026/27 (revisado el
  2026-12-03). Champions: football-data.org. Europa League, Conference, Libertadores, Sudamericana, Concacaf y copas
  nacionales: sin fuente gratis, se ingresan con `partido:ingresar` hasta tener plan Pro. Sin lesionados,
  sancionados ni alineaciones con el plan gratis.
- Árbitro ingresado a mano cuando la fuente no lo traiga; el sistema arma su historial de tarjetas.
- Ligas sin córners ni tarjetas (Liga MX, MLS, Brasil, Argentina): modelo solo de goles y "sin datos" en los demás
  mercados.

- Modelo cruzado (paso 8, hecho): con Austria, Suiza, Dinamarca, Noruega, Suecia, Polonia y Rumania, partidos
  2022-2024 con los dos equipos con datos de liga: Carabao y Supercopas 100 %; Coppa Italia 95 %; DFB-Pokal 57 %;
  Champions 58 %; Europa League 56 %; Copa del Rey 26 %; Conference 21 %; Coupe de France 15 %; FA Cup 11 %.
  Lo que falta son clubes amateur (sin datos, ni los habrá) y clubes de ligas sin CSV (Chequia, Croacia, Serbia,
  Ucrania, Israel, Chipre, Hungría, Eslovaquia...). Si un día se quiere subir la Conference, harían falta esas ligas.
- Libertadores, Sudamericana, Concacaf, Copa do Brasil y Copa Argentina 2022-2024: descargadas el 2026-12-03 (15
  consultas, Fase 4 paso 0) y en `copas_cruzado`. Sin datos de liga: equipos de Colombia, Chile, Uruguay, Paraguay,
  Perú, Ecuador, Bolivia, Venezuela, Centroamérica, Canadá y ascensos de Brasil y Argentina (no tienen CSV).
- Ingreso manual: `partido:ingresar` o la pantalla `/admin/partidos/nuevo` (solo administrador). La pantalla no crea
  equipos nuevos; para eso, `partido:ingresar --crear-equipos`.
- API-Football gratis también limita a 10 consultas por minuto. El servicio espera su turno (`API_FOOTBALL_PER_MINUTE`),
  contando las de los últimos 60 segundos. Las rechazadas por ese límite cuentan en nuestro contador, no en el de la API.

### Pendientes de la Fase 3 (cerrada el 2026-12-03)

Todo lo de abajo se decide con el historial de aciertos de 2026/27 (`/historial`), cuando el margen de error lo permita:
- "Sobre lo normal": si las opciones de +20 o más fallan más de lo que dijo el modelo, se quita del orden de la lista.
- Ajuste por bajas: tarjeta "Ajuste por bajas" (Brier con ajuste contra sin ajuste). Si el ajuste no ayuda, revisar
  los valores elegidos a mano (reemplazo 0.5, impactos, baja clave con 15 % y 5 goles + asistencias, tope ×1.25).
  No hay lesionados de temporadas pasadas: este ajuste no entra en la calibración.
- Revisión de bajas: comparar "dijo contra pasó" de partidos revisados contra no revisados.
- Córners y tarjetas: resuelto en la Fase 4 (paso 8 y versión 2.6.1, solo los lados que cumplieron la regla). El
  goleador sigue con máximo "Media".
- Para saber: el favorito 1X2 pasa del 75 % pocas veces y "ambos marcan" casi nunca pasa del 65 %: habrá pocas "Alta"
  en esos mercados.
- El goleador se marca comparando la tabla de goleadores del día siguiente: si una descarga falla y el equipo juega
  otra vez antes de la siguiente, queda "sin datos".

### Pendientes de la Fase 4 (cerrada el 2026-12-04)

Resueltos en el cierre (paso 12): ligas activas separadas de las de calibración, Serie A + Bundesliga + Ligue 1
activas, topes de córners y tarjetas, árbitro apagado y precaución en "Ambos marcan" y "Menos de 2.5".

Quedan abiertos:
- Versión 2.7: ver "Versión 2.7: plan" (sesgo hacia pocos goles, descendidos, árbitro en las ligas inglesas de abajo,
  recalibrar con las 5 ligas, tipo de cambio entre divisiones).
- Probar el plan Pro de API-Football: alineaciones y lesionados, con un pronóstico una hora antes del partido.
- Fase 5, modo práctica: al registrar una apuesta (también de córners o tarjetas), anotar la cuota que ofrecía Bet365,
  solo para medir en 2026/27 si hay ganancia. El modelo nunca la lee (va con las apuestas del usuario, no en
  `app/Futbol`).
- Modelo cruzado: decidir si los factores se reajustan con todas las copas guardadas (sería parte de una versión
  nueva). Descargar datos de API-Football que falten gasta consultas: avisar antes.
- Goleador: revisar si sale inflado (Raphinha 62 % contra el Celta el 2026-12-03) con `historial:vigilar` (paso 11).

### Pendientes de la Fase 5 (cerrada el 2026-12-04)

- Hecho: modo práctica (por defecto), registro real, folds, práctica automática y estadísticas.
- En junio de 2027 (o antes con una versión 2.7): aplicar la regla `dinero_real` con lo que muestra "Avance hacia
  dinero real". Hasta entonces, nada sugiere subir montos ni pasar a dinero real.

### Pendientes para la Fase 6

- ~~Fase 6A: avisos por Telegram (resumen del día, resultados de apuestas, fallos)~~: hecho el 2026-12-06 (ver "Avisos
  por Telegram"). Falta recibir mensajes (6B), el chat de cada usuario y los avisos de bajas de último momento.
- Bot de Telegram: pronósticos de la mañana y avisos de bajas de último momento.
- Telegram: aviso 1 hora antes del partido para confirmar alineaciones y bajas.
- ~~Rediseño de `/historial`~~: hecho el 2026-12-05 (ver "Guía de estilo").
- Registrar apuestas desde la imagen que genera Bet365 al compartir una apuesta o fold (pedido por el usuario el
  2026-12-04): subirla a la web o mandarla al bot de Telegram. El sistema lee la imagen (comparar OCR local gratis
  contra IA con visión), empareja los equipos con las equivalencias (`team_aliases`) y los mercados con los del
  sistema, y siempre muestra una pantalla para confirmar o corregir antes de guardar. La cuota leída va solo a las
  tablas de apuestas.

### Despliegue temporal en Railway (2026-12-08, mientras se monta la Pi)
- `railway/Dockerfile` (FrankenPHP, un solo contenedor; `APP_ENV=production`, `APP_DEBUG=false` y `LOG_CHANNEL=stderr`
  por defecto) y `.dockerignore` (sin `.env`, respaldos, `storage/app` ni `.git`). Variable `RAILWAY_DOCKERFILE_PATH`.
  La laptop y la Pi siguen con docker-compose.
- Servicio `web`: arranca con `railway/init-app.sh` (migrate --force y cachés; va en el arranque porque el pre-deploy de
  Railway corre en otro contenedor y no guarda archivos) y FrankenPHP en `PORT`. Servicio `worker-cron`:
  `sh railway/run-worker-cron.sh` (ponerse-al-dia al arrancar, `queue:work` y `schedule:work` juntos; si uno cae, sale
  con error y Railway lo reinicia; con TERM se apaga limpio). Probado en local con la imagen y una copia restaurada.
- Candado de toda la página: ver "Abierta a internet" (abajo). En Railway: `TRUSTED_PROXIES=*` y sin Healthcheck Path
  (`/up` también pide clave).
- Sin `BACKUP_DIR` allí: `base:copia` falla y Telegram avisa una vez al día ("La copia de la base falló" y "No hay
  ninguna copia"). Mientras Railway esté activo, el scheduler y la cola de la laptop van detenidos (si no, los avisos
  de Telegram y las consultas a football-data.org salen dos veces). Al volver, se copia la base de Railway a la Pi.

### Abierta a internet: candado y proxy (2026-12-08, Tailscale Funnel)
- `ClaveDeAcceso` (middleware global, `config/acceso.php`): HTTP Basic Auth en todas las rutas, también `/up`, con
  `ACCESO_USUARIO` y `ACCESO_CLAVE` del `.env` (comparadas con `hash_equals`). Encendido por defecto: si falta uno de
  los dos, no entra nadie. Solo `ACCESO_ACTIVO=false` lo quita (phpunit.xml lo apaga; `ClaveDeAccesoTest` lo prueba
  encendido). Va antes del login de siempre. Los archivos de `public/build` (estilos) los sirve nginx sin pasar por él.
- Proxies de confianza (`bootstrap/app.php`): la red interna (127.0.0.1 y rangos privados: el nginx de Docker que
  recibe lo de Funnel), o `TRUSTED_PROXIES` si está puesto. Funnel manda `X-Forwarded-Proto: https`, `-Host` y `-For`
  (reemplaza lo que mande el visitante), así que los enlaces y estilos salen con https y se ve la IP real (límite de
  intentos por visitante).
- Mientras esté pública: `APP_ENV=production`, `APP_DEBUG=false` y `APP_URL` con la dirección de Funnel en el `.env`.
  Ninguna pantalla muestra el token ni los chats de Telegram ni claves; los avisos al log tapan el token
  (`ClienteTelegram::sinToken`); nginx solo sirve `public/` y niega los archivos que empiezan con punto.

### Modo prueba (temporal, 2026-12-08)
- `MODO_PRUEBA` en el `.env` (apagado por defecto, `config/prueba.php`). Encendido: en el login, "Entrar como Usuario 1"
  y "Entrar como Usuario 2" (POST con CSRF a `/entrar-prueba/{1|2}`, `EntrarComoPruebaController`, límite de 10 por
  minuto). Apagado: esas rutas dan 404 y los botones no salen. El formulario normal sigue.
- Solo entra como los dos de prueba: se buscan por la columna `users.prueba` (1 o 2; del navegador solo cuenta el
  número de la ruta) y nunca si alguno fuera administrador. Son usuarios normales: administración da 403.
- `prueba:usuarios` los crea (correos `prueba1@` y `prueba2@prueba.local`, verificados, contraseña aleatoria larga que no
  se muestra). `prueba:quitar` muestra cuántos registros borra (usuarios, apuestas, patas, condiciones, ajustes,
  sesiones), pide confirmación y borra solo eso (`ModoPruebaTest`).

### Pendientes para la Fase 7

- Copias de seguridad en la Pi: poner en `BACKUP_DIR` la carpeta del disco externo (en la laptop ya funcionan).
- ~~Configurar el proxy de confianza para Tailscale Funnel~~: hecho el 2026-12-08 (ver "Abierta a internet").
- Probar las imágenes Docker en ARM64 (solo se probaron en amd64).
- Configurar un servicio SMTP real (en desarrollo se usa Mailpit).
- Crear el administrador en la Pi con `php artisan admin:crear`.
- ~~Tras un corte de luz, `ponerse-al-dia --al-arrancar` falló porque PostgreSQL aún arrancaba~~: resuelto el
  2026-12-04 (espera a la base, ver "Arranque seguro").
