<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    {{-- Modo prueba (MODO_PRUEBA=true): entrar sin contraseña como uno de los dos usuarios de prueba --}}
    @if (config('prueba.activo'))
        <div class="mb-6 rounded-fila border border-ambar/40 bg-ambar/10 p-4" data-modo-prueba>
            <p class="text-sm font-semibold text-ambar">Modo prueba</p>
            <p class="mt-1 text-xs text-secundario">Entra sin contraseña con una cuenta de prueba (solo práctica, sin administración).</p>
            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                @foreach (config('prueba.usuarios') as $numero => $u)
                    <form method="POST" action="{{ route('prueba.entrar', $numero) }}">
                        @csrf
                        <x-secondary-button type="submit" class="w-full">Entrar como {{ $u['nombre'] }}</x-secondary-button>
                    </form>
                @endforeach
            </div>
        </div>
        <p class="mb-3 text-xs text-secundario">O con tu cuenta:</p>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center min-h-boton">
                <input id="remember_me" type="checkbox" class="rounded border-borde text-acento focus:ring-acento" name="remember">
                <span class="ms-2 text-sm text-secundario">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex items-center justify-end mt-4">
            @if (Route::has('password.request'))
                <a class="inline-flex items-center min-h-boton underline text-sm text-secundario hover:text-texto rounded-fila focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-acento" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="ms-3">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
