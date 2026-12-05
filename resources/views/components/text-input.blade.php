@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'min-h-boton bg-fila border-borde text-texto placeholder-apagado rounded-fila focus:border-acento focus:ring-acento']) }}>
