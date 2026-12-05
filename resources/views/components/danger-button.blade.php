{{-- Botón para borrar: rojo claro sobre fondo oscuro --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-2 min-h-boton px-5 rounded-fila border border-peligro/60 text-peligro font-semibold text-sm hover:bg-peligro/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-peligro transition']) }}>
    {{ $slot }}
</button>
