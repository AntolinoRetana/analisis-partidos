@props(['resultado'])

{{-- Partido jugado: ✓ turquesa si acertó, ✗ ámbar si falló --}}
@switch($resultado)
    @case('acierto')
        <span class="block text-sm font-bold text-acento" title="Acertó">✓ <span class="sr-only">acertó</span></span>
        @break
    @case('fallo')
        <span class="block text-sm font-bold text-ambar" title="Falló">✗ <span class="sr-only">falló</span></span>
        @break
    @case('anulada')
        <span class="block text-xs text-secundario">anulada</span>
        @break
@endswitch
