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
        <div class="min-h-screen">
            @include('layouts.navigation')

            @isset($header)
                <header class="max-w-6xl mx-auto px-4 pt-5">
                    {{ $header }}
                </header>
            @endisset

            {{-- En el celular el menú va abajo: se deja espacio para que no tape el final de la página --}}
            <main class="pb-24 md:pb-10">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
