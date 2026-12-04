@props(['nivel'])

{{-- Nivel de confianza --}}
<span {{ $attributes->class([
    'inline-block rounded-md px-2 py-1 text-xs font-bold uppercase tracking-wide whitespace-nowrap',
    'bg-emerald-700 text-white' => $nivel === \App\Futbol\Confianza\Nivel::Alta,
    'bg-emerald-200 text-emerald-900 ring-1 ring-emerald-400' => $nivel === \App\Futbol\Confianza\Nivel::MediaAlta,
    'bg-amber-100 text-amber-900 ring-1 ring-amber-300' => $nivel === \App\Futbol\Confianza\Nivel::Media,
    'bg-gray-100 text-gray-600' => $nivel === \App\Futbol\Confianza\Nivel::Baja,
]) }}>{{ $nivel->nombre() }}</span>
