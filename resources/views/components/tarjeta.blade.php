@props(['titulo' => null])

<section {{ $attributes->class('bg-tarjeta border border-borde rounded-tarjeta p-4') }}>
    @if ($titulo)
        <h3 class="font-titulo text-sm font-semibold uppercase tracking-wide text-secundario mb-3">{{ $titulo }}</h3>
    @endif
    {{ $slot }}
</section>
