# Análisis de partidos

Sistema web que analiza partidos de fútbol antes de jugarse. Reglas y plan del proyecto: [CLAUDE.md](CLAUDE.md).

## Requisitos

Docker con Docker Compose. No hace falta instalar PHP, Composer ni Node.

## Primera vez

```bash
cp .env.example .env
```

En `.env`, completar `DB_PASSWORD` (cualquier contraseña larga) y `API_FOOTBALL_KEY`.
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
docker compose exec app php artisan csv:importar --todas  # no gasta consultas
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
| Recompilar estilos | `docker compose run --rm node npm run build` |
| Tras cambiar `.env` o código de colas | `docker compose restart app queue scheduler` |

El martes a las 4:00 (hora de El Salvador) se importan solos los CSV de la temporada actual,
si los contenedores están encendidos.
