<?php

// Candado de toda la página (HTTP Basic Auth), por encima del login. Se usa al publicarla (Railway): sin estas dos
// variables no hace nada (la laptop y las pruebas siguen igual). Los valores van solo en las variables de entorno.
return [
    'usuario' => (string) env('ACCESO_USUARIO', ''),
    'clave' => (string) env('ACCESO_CLAVE', ''),
];
