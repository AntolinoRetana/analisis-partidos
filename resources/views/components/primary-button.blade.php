{{-- Botón principal: turquesa sólido --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-2 min-h-boton px-5 rounded-fila bg-acento text-fondo font-semibold text-sm hover:brightness-110 focus:outline-none focus-visible:ring-2 focus-visible:ring-acento focus-visible:ring-offset-2 focus-visible:ring-offset-fondo disabled:opacity-40 transition']) }}>
    {{ $slot }}
</button>
