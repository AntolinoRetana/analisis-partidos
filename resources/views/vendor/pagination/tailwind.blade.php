{{-- Paginación con el estilo oscuro: anterior, página actual y siguiente (botones de 44 px) --}}
@if ($paginator->hasPages())
    @php($boton = 'inline-flex items-center justify-center min-h-boton min-w-[44px] px-4 rounded-fila border text-sm font-semibold')
    <nav role="navigation" aria-label="Paginación" class="flex items-center justify-between gap-2">
        @if ($paginator->onFirstPage())
            <span class="{{ $boton }} border-borde text-apagado" aria-disabled="true">← Anteriores</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $boton }} border-borde text-texto hover:border-acento/50">← Anteriores</a>
        @endif

        <span class="text-sm text-secundario tabular-nums">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $boton }} border-borde text-texto hover:border-acento/50">Siguientes →</a>
        @else
            <span class="{{ $boton }} border-borde text-apagado" aria-disabled="true">Siguientes →</span>
        @endif
    </nav>
@endif
