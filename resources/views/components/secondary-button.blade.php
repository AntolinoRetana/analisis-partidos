{{-- Botón secundario: borde turquesa --}}
<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center justify-center gap-2 min-h-boton px-5 rounded-fila border border-acento/60 text-acento font-semibold text-sm hover:bg-acento/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-acento disabled:opacity-40 transition']) }}>
    {{ $slot }}
</button>
