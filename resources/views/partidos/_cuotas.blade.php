{{-- Cuotas Bet365 guardadas: solo se muestran, nunca entran en ningún cálculo del modelo ni se comparan con él --}}
<section class="rounded-tarjeta border-2 border-dashed border-apagado/60 p-4">
    <h3 class="font-titulo text-sm font-semibold uppercase tracking-wide text-secundario">Cuotas de referencia</h3>
    <p class="mt-1 mb-3 text-xs text-apagado">Bet365. Solo para medir después. El modelo no las usa.</p>
    @forelse ($cuotas as $cuota)
        <div class="flex justify-between gap-3 py-1.5 text-sm">
            <span class="text-secundario">{{ $cuota['nombre'] }}</span>
            <span class="font-semibold tabular-nums text-texto">{{ number_format($cuota['cuota'], 2) }}</span>
        </div>
    @empty
        <p class="text-sm text-secundario">Sin cuota guardada para este partido.</p>
    @endforelse
</section>
