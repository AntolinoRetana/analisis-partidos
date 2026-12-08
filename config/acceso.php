<?php

// Candado de toda la página (HTTP Basic Auth), por encima del login, para cuando está abierta a internet (Tailscale
// Funnel, Railway). Encendido por defecto: sin usuario y clave en el .env no entra nadie. Para quitarlo a propósito,
// ACCESO_ACTIVO=false. Los valores van solo en el .env o en las variables de entorno, nunca aquí.
return [
    'activo' => (bool) env('ACCESO_ACTIVO', true),
    'usuario' => (string) env('ACCESO_USUARIO', ''),
    'clave' => (string) env('ACCESO_CLAVE', ''),
];
