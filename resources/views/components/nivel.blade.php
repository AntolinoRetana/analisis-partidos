@props(['nivel'])

{{-- Nivel de confianza --}}
<span {{ $attributes->class([
    'inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide whitespace-nowrap',
    'bg-emerald-700 text-white' => $nivel === \App\Futbol\Confianza\Nivel::Alta,
    'bg-emerald-100 text-emerald-800' => $nivel === \App\Futbol\Confianza\Nivel::MediaAlta,
    'bg-amber-100 text-amber-800' => $nivel === \App\Futbol\Confianza\Nivel::Media,
    'bg-gray-100 text-gray-600' => $nivel === \App\Futbol\Confianza\Nivel::Baja,
]) }}>{{ $nivel->nombre() }}</span>
