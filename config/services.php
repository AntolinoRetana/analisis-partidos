<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'football_data_org' => [
        'key' => env('FOOTBALL_DATA_ORG_KEY'),
        'base_url' => env('FOOTBALL_DATA_ORG_BASE_URL', 'https://api.football-data.org/v4'),
        // El plan gratis pide máximo 10 por minuto y no dice un tope por día: este es un freno propio
        // (datos:actualizar usa 14 al día; resultados:recientes, unas pocas)
        'daily_limit' => (int) env('FOOTBALL_DATA_ORG_DAILY_LIMIT', 200),
    ],

    // Avisos por Telegram (Fase 6A): solo se envían mensajes. El token y el chat van solo en .env; sin ellos no se manda
    // nada y todo sigue igual.
    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        // Canal de solo lectura (opcional): solo recibe el resumen del día. Vacío = no hay canal.
        'canal_id' => env('TELEGRAM_CANAL_ID'),
        'base_url' => env('TELEGRAM_BASE_URL', 'https://api.telegram.org'),
        // Un interruptor por tipo de aviso
        'avisos' => [
            'dia' => (bool) env('TELEGRAM_AVISO_DIA', true),
            'resultados' => (bool) env('TELEGRAM_AVISO_RESULTADOS', true),
            'fallos' => (bool) env('TELEGRAM_AVISO_FALLOS', true),
        ],
        // Cada envío: 10 s como máximo y 2 reintentos (3 intentos), con esta espera entre uno y otro
        'timeout' => 10,
        'intentos' => 3,
        'espera_ms' => 1000,
        // Resultados: solo apuestas liquidadas en estos últimos días (las de antes no se avisan)
        'resultados_dias' => 3,
        // Copia de la base: aviso si la última tiene más de estas horas
        'copia_horas' => 36,
    ],

    'api_football' => [
        'key' => env('API_FOOTBALL_KEY'),
        'base_url' => env('API_FOOTBALL_BASE_URL', 'https://v3.football.api-sports.io'),
        'daily_limit' => (int) env('API_FOOTBALL_DAILY_LIMIT', 100),
        // Límite por minuto del plan (gratis 10, Pro 300)
        'per_minute' => (int) env('API_FOOTBALL_PER_MINUTE', 10),
        'plan' => env('API_FOOTBALL_PLAN', 'free'),
    ],

];
