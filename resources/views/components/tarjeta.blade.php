@props(['titulo' => null])

<section {{ $attributes->class('bg-white rounded-xl shadow-sm p-4') }}>
    @if ($titulo)
        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">{{ $titulo }}</h3>
    @endif
    {{ $slot }}
</section>
