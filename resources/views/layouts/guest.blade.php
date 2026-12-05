<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-fondo">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        @include('layouts._fuentes')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-fondo text-texto">
        <div class="min-h-screen flex flex-col justify-center items-center px-4 py-8">
            <a href="/" class="font-titulo font-bold text-2xl text-texto">
                <span class="text-acento">●</span> {{ config('app.name') }}
            </a>

            <div class="w-full max-w-md mt-6 p-6 bg-tarjeta border border-borde rounded-tarjeta">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
