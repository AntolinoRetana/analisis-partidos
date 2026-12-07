---
name: diseno-ui
description: Reglas de diseño de la página de análisis de partidos. Úsalo siempre antes de crear o cambiar vistas Blade, componentes Alpine o clases Tailwind (partidos, historial, apuestas, mi fold, tarjetas, cuadros y formularios).
---

# Diseño de la interfaz

Antes de tocar cualquier pantalla, sigue estas reglas. Si una regla choca con lo que pide el usuario, pregunta primero.

## 1. Lo que nunca cambia

- Un cambio visual no toca el modelo, las probabilidades, los niveles ni los cálculos. Si hace falta tocarlos, detente y avisa.
- Las cuotas de la casa siempre van aparte, en su cuadro punteado de "Cuotas de referencia", con el texto "Solo para medir después". Nunca se mezclan con el análisis ni influyen en el orden, el color o el nivel.
- Sin nombres personales en el código ni en los textos.
- Comentarios del código: cortos y en español sencillo.

## 2. Estilo general

- Tema oscuro: fondo casi negro y tarjetas un poco más claras con borde sutil y esquinas redondeadas.
- Color de acento: turquesa para botones principales, enlaces y números "a favor".
- Títulos de tarjeta en mayúsculas pequeñas y gris claro (por ejemplo, "EN RESUMEN" o "LO DESTACADO").
- Respeta los componentes y clases que ya existen. Reutiliza antes de crear uno nuevo.

## 3. Chips de nivel (siempre iguales en toda la página)

| Nivel | Estilo |
|---|---|
| Alta | turquesa relleno |
| Media-alta | borde turquesa, sin relleno |
| Media | ámbar |
| Baja | no lleva chip; va dentro de "Ver también las de nivel Baja" |

- Avisos y advertencias en ámbar (por ejemplo, "Sin datos de bajas", "Ligas distintas" o "Baja clave").
- "Sin nivel" en texto pequeño gris debajo de la línea.

## 4. Distribución

- Escritorio (1280 px o más): 3 columnas. No dejes huecos grandes vacíos. Si una columna queda corta (por ejemplo, en copa, donde casi todo es Baja), reacomoda tarjetas para llenarla.
- Celular (390 px): una sola columna, en este orden: cabecera, en resumen, bajas, lo destacado, confianza por mercado, el resto.
- Las páginas de liga y de copa deben verse igual de llenas y ordenadas.
- Si varias tarjetas solo dirían "Sin datos.", júntalas en una sola línea que explique por qué y a dónde mirar.

## 5. Textos

- Español sencillo, frases cortas.
- Los textos de ayuda van al pie de cada tarjeta, en letra pequeña y gris, con 3 líneas como máximo.
- Los números se escriben con unidad clara ("%", "por partido", "partidos con ese dato").
- Lo que es solo información debe decirlo: "Solo información: no cambia el nivel."
- Si un dato no existe, muestra "—", nunca un error ni un 0 inventado.

## 6. Interacción

- Formularios y buscadores con Alpine, como el buscador de jugadores de bajas.
- Toda acción que borra (por ejemplo, "Quitar") pide confirmación y vuelve al mismo lugar de la página (ancla).
- Los desplegables ("Ver todos", "Ver todas las líneas", "Ver también las de nivel Baja") empiezan cerrados.

## 7. Revisión obligatoria antes de terminar

1. Corre toda la suite de pruebas. Si el cambio afecta qué se muestra, agrega pruebas.
2. Revisa con Playwright a 390, 1280 y 1600 px.
3. Si el cambio es de copa, revisa también una página de liga para confirmar que no cambió, y al revés.
4. Muestra las capturas al usuario y explica en 3 a 5 líneas qué cambió.
5. Haz commit con un mensaje claro en español.
