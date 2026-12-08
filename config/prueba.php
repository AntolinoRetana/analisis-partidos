<?php

// Modo prueba (temporal): botones "Entrar como Usuario 1 / 2" en el login, sin contraseña. Apagado por defecto.
// Con MODO_PRUEBA=false las rutas dan 404 y los botones no salen. Los usuarios se crean con prueba:usuarios.
return [
    'activo' => (bool) env('MODO_PRUEBA', false),

    // Lista fija: el navegador solo manda el número (1 o 2); el usuario se busca por la columna users.prueba
    'usuarios' => [
        1 => ['nombre' => 'Usuario 1', 'correo' => 'prueba1@prueba.local'],
        2 => ['nombre' => 'Usuario 2', 'correo' => 'prueba2@prueba.local'],
    ],
];
