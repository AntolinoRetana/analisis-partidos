# Análisis de partidos

Sistema web que analiza partidos de fútbol antes de jugarse. Reglas y plan del proyecto: [CLAUDE.md](CLAUDE.md).

## Requisitos

Docker con Docker Compose. No hace falta instalar PHP, Composer ni Node.

## Primera vez

```bash
cp .env.example .env
```

En `.env`, completar `DB_PASSWORD` (cualquier contraseña larga), `API_FOOTBALL_KEY` y `FOOTBALL_DATA_ORG_KEY`
(cuenta gratis en https://www.football-data.org/client/register).
Las claves van solo en `.env`, nunca en `.env.example`.

```bash
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate --force
docker compose run --rm node sh -c "npm install && npm run build"
docker compose up -d
```

Cargar datos y crear el administrador:

```bash
docker compose exec app php artisan ligas:cargar          # 1 consulta a la API
docker compose exec app php artisan csv:importar --todas  # no gasta consultas (unos 20 minutos)
docker compose exec app php artisan datos:actualizar      # Champions y Brasileirão (football-data.org)
docker compose exec app php artisan copas:descargar       # solo cuenta; con --confirmar gasta 36 consultas una vez
docker compose exec app php artisan equipos:equivalencias # une nombres de distintas fuentes
docker compose exec app php artisan admin:crear CORREO
```

## Uso diario

| Qué | Cómo |
|---|---|
| Levantar / apagar | `docker compose up -d` / `docker compose stop` |
| Web | http://localhost:8080 |
| Correos de prueba (Mailpit) | http://localhost:8025 |
| Pruebas | `docker compose exec app php artisan test` |
| Plan y consumo de la API | `docker compose exec app php artisan api:estado` |
| Calcular un partido de liga | `docker compose exec app php artisan modelo:partido "Real Madrid" Alaves --fecha=2026-11-28` |
| Ver los próximos partidos | `docker compose exec app php artisan partidos:proximos --dias=3` (`--todas` incluye las ligas extra) |
| Bajar ya los próximos partidos de los CSV | `docker compose exec app php artisan csv:proximos` |
| Guardar ya los pronósticos de los próximos días | `docker compose exec app php artisan pronosticos:generar --dias=3` |
| Calcular un partido de copa o entre ligas | `docker compose exec app php artisan modelo:copa "Club Brugge" "Aston Villa" "UEFA Champions League" --fecha=2025-03-04` |
| Ingresar un partido a mano | `docker compose exec app php artisan partido:ingresar "UEFA Europa League" Betis Celtic "2026-12-10 14:00"` (con `--marcador=2-1` cuando termine) |
| Tabla de posiciones (también en una fecha pasada) | `docker compose exec app php artisan tabla:ver "La Liga" --temporada=2023 --fecha=2024-05-01` |
| Ver si las probabilidades se cumplen (solo temporadas de estudio, ~2 min) | `docker compose exec app php artisan modelo:control-calibracion` |
| Recalibrar parámetros (solo temporadas de estudio, ~10 min) | `docker compose exec app php artisan modelo:calibrar` |
| Recalibrar el modelo cruzado (solo copas de estudio, ~1 min) | `docker compose exec app php artisan modelo:calibrar-cruzado` |
| Unir dos equipos que son el mismo club | `docker compose exec app php artisan equipos:unir <id que queda> <id que sobra>` |
| Pasar lo ya descargado a las tablas | `docker compose exec app php artisan datos:reaplicar` |
| Importar solo algunas ligas del CSV | `docker compose exec app php artisan csv:importar --todas --liga=SP2 --liga=new/MEX` |
| Aplicar nombres nuevos de `config/equipos.php` | `docker compose exec app php artisan equipos:equivalencias` |
| Corregir nombres de equipos | http://localhost:8080/admin/equipos |
| Ver partidos y reportes | http://localhost:8080 (tras iniciar sesión) |
| Ingresar un partido desde la web (administrador) | http://localhost:8080/admin/partidos/nuevo |
| Recompilar estilos | `docker compose run --rm node npm run build` |
| Tras cambiar `.env` o código que usen las colas o las tareas | `docker compose restart app queue scheduler` |

Si los contenedores están encendidos, se ejecutan solos (hora de El Salvador): los CSV los martes a las 4:00,
`csv:proximos` todos los días a las 5:30, `datos:actualizar` a las 6:00 y `pronosticos:generar` a las 6:30.

Qué cubre cada fuente: ver "Fuentes de datos por competición" en [CLAUDE.md](CLAUDE.md).
