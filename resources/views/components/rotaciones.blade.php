{{-- Chip ámbar "posibles rotaciones" (Calendario). Con aviso, debajo y chiquito, que se confirman con las alineaciones --}}
@props(['aviso' => false])
@php($texto = 'Aviso por calendario: las rotaciones se confirman con las alineaciones (1 hora antes)')
<div {{ $attributes->merge(['class' => 'min-w-0']) }}>
    <span class="inline-flex items-center rounded-full bg-ambar/15 px-2 py-0.5 text-[11px] font-semibold text-ambar whitespace-nowrap" @unless ($aviso) title="{{ $texto }}" @endunless>posibles rotaciones</span>
    @if ($aviso)
        <p class="mt-0.5 text-[11px] leading-snug text-secundario">{{ $texto }}</p>
    @endif
</div>
