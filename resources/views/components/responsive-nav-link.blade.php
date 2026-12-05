@props(['active'])

<a {{ $attributes->class(['flex items-center w-full min-h-boton px-4 text-base font-medium', 'bg-fila text-acento' => $active ?? false, 'text-secundario hover:bg-fila hover:text-texto' => ! ($active ?? false)]) }}>
    {{ $slot }}
</a>
