{{-- Menú: abajo fijo en el celular, arriba en una barra horizontal en la PC. El fold en armado vive en la sesión. --}}
@php
    $enFold = app(\App\Apuestas\FoldEnArmado::class)->cuantas();
    $secciones = [
        ['nombre' => 'Partidos', 'ruta' => 'dashboard', 'activa' => request()->routeIs('dashboard', 'partidos.*', 'apuestas.anotar'), 'icono' => 'partidos'],
        ['nombre' => 'Historial', 'ruta' => 'historial', 'activa' => request()->routeIs('historial'), 'icono' => 'historial'],
        ['nombre' => 'Apuestas', 'ruta' => 'apuestas.index', 'activa' => request()->routeIs('apuestas.*') && ! request()->routeIs('apuestas.fold*', 'apuestas.anotar'), 'icono' => 'apuestas'],
        ['nombre' => 'Mi fold', 'ruta' => 'apuestas.fold', 'activa' => request()->routeIs('apuestas.fold*'), 'icono' => 'fold', 'numero' => $enFold],
    ];
@endphp

{{-- Barra de arriba: en la PC lleva el menú; en el celular, solo el nombre y la cuenta --}}
<nav x-data="{ cuenta: false }" class="sticky top-0 z-40 bg-menu border-b border-borde">
    <div class="max-w-6xl mx-auto px-4 h-14 flex items-center justify-between gap-4">
        <a href="{{ route('dashboard') }}" class="font-titulo font-bold text-lg text-texto whitespace-nowrap">
            <span class="text-acento">●</span> {{ config('app.name') }}
        </a>

        <div class="hidden md:flex items-center gap-1 flex-1">
            @foreach ($secciones as $s)
                <a href="{{ route($s['ruta']) }}" @class([
                    'inline-flex items-center gap-2 min-h-boton px-3 rounded-fila text-sm font-semibold',
                    'bg-fila text-acento' => $s['activa'],
                    'text-secundario hover:text-texto' => ! $s['activa'],
                ]) @if ($s['activa']) aria-current="page" @endif>
                    <x-icono :nombre="$s['icono']" class="w-5 h-5" />
                    {{ $s['nombre'] }}@if (! empty($s['numero']))<span class="sr-only"> ({{ $s['numero'] }})</span>@endif
                    @if (! empty($s['numero']))
                        <span aria-hidden="true" class="min-w-[1.25rem] h-5 px-1 rounded-full bg-acento text-fondo text-xs font-bold inline-flex items-center justify-center">{{ $s['numero'] }}</span>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="relative" @click.outside="cuenta = false">
            <button type="button" @click="cuenta = ! cuenta" class="inline-flex items-center gap-2 min-h-boton px-3 rounded-fila text-sm font-semibold text-secundario hover:text-texto" aria-haspopup="true" :aria-expanded="cuenta">
                <x-icono nombre="cuenta" class="w-5 h-5" />
                <span class="hidden sm:inline max-w-[10rem] truncate">{{ Auth::user()->name }}</span>
            </button>
            <div x-show="cuenta" x-transition style="display: none" class="absolute right-0 mt-1 w-56 rounded-tarjeta bg-tarjeta border border-borde shadow-xl py-1">
                <p class="px-4 py-2 text-xs text-apagado truncate">{{ Auth::user()->email }}</p>
                @if (Auth::user()->esAdmin())
                    <a href="{{ route('admin.index') }}" class="flex items-center min-h-boton px-4 text-sm text-texto hover:bg-fila">Administración</a>
                @endif
                <a href="{{ route('profile.edit') }}" class="flex items-center min-h-boton px-4 text-sm text-texto hover:bg-fila">Mi perfil</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full text-left flex items-center min-h-boton px-4 text-sm text-texto hover:bg-fila">Cerrar sesión</button>
                </form>
            </div>
        </div>
    </div>
</nav>

{{-- Menú de abajo en el celular --}}
<nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-menu border-t border-borde pb-[env(safe-area-inset-bottom)]" aria-label="Menú principal">
    <div class="grid grid-cols-4">
        @foreach ($secciones as $s)
            <a href="{{ route($s['ruta']) }}" @class([
                'relative flex flex-col items-center justify-center gap-0.5 min-h-[56px] text-[11px] font-semibold',
                'text-acento' => $s['activa'],
                'text-secundario' => ! $s['activa'],
            ]) @if ($s['activa']) aria-current="page" @endif>
                <x-icono :nombre="$s['icono']" class="w-6 h-6" />
                <span>{{ $s['nombre'] }}@if (! empty($s['numero']))<span class="sr-only"> ({{ $s['numero'] }})</span>@endif</span>
                @if (! empty($s['numero']))
                    <span aria-hidden="true" class="absolute top-1.5 left-1/2 ml-2 min-w-[1.25rem] h-5 px-1 rounded-full bg-acento text-fondo text-xs font-bold inline-flex items-center justify-center">{{ $s['numero'] }}</span>
                @endif
            </a>
        @endforeach
    </div>
</nav>
