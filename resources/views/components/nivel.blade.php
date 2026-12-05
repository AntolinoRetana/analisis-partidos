@props(['nivel'])

{{-- Nivel de confianza: mayúsculas, 11px, negrita, ancho mínimo 78px --}}
<span {{ $attributes->class([
    'inline-flex items-center justify-center min-w-nivel rounded-md px-2 py-1 text-[11px] leading-none font-bold uppercase tracking-wide whitespace-nowrap',
    'bg-acento text-fondo' => $nivel === \App\Futbol\Confianza\Nivel::Alta,
    'bg-acento/[.14] border border-acento/50 text-acento' => $nivel === \App\Futbol\Confianza\Nivel::MediaAlta,
    'bg-nivel-media-fondo text-nivel-media-texto' => $nivel === \App\Futbol\Confianza\Nivel::Media,
    'bg-nivel-baja-fondo text-secundario' => $nivel === \App\Futbol\Confianza\Nivel::Baja,
]) }}>{{ $nivel->nombre() }}</span>
