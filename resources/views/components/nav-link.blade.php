@props(['active'])

<a {{ $attributes->class(['inline-flex items-center min-h-boton px-3 rounded-fila text-sm font-semibold', 'bg-fila text-acento' => $active ?? false, 'text-secundario hover:text-texto' => ! ($active ?? false)]) }}>
    {{ $slot }}
</a>
