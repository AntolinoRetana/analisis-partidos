@php
    use App\Apuestas\AjustesDeApuestas;
    use Illuminate\Support\Carbon;

    $dinero = fn (?float $x) => $x === null ? '—' : '$'.number_format($x, 2);
    $unidades = fn (float $x) => rtrim(rtrim(number_format($x, 2), '0'), '.');
    $nombres = [
        'bankroll' => 'Banca de práctica', 'real_bankroll' => 'Banca real', 'stake_percent' => 'Porcentaje',
        'daily_limit' => 'Límite del día', 'weekly_limit' => 'Límite de la semana', 'fold_max' => 'Máximo del fold',
    ];
    $texto = fn (string $c, $v) => match ($c) {
        'bankroll', 'real_bankroll' => $dinero($v === null ? null : (float) $v),
        'stake_percent' => $unidades((float) $v).' %',
        'daily_limit', 'weekly_limit' => '−'.$unidades((float) $v).' u',
        'fold_max' => $v.' selecciones',
    };
@endphp

<x-app-layout>
    <div class="max-w-3xl mx-auto px-4 py-5 space-y-4">
        @include('apuestas._menu')
        <h1 class="text-2xl font-bold text-texto">Ajustes de apuestas</h1>

        @if (session('aviso'))
            <p class="p-3 rounded-fila bg-acento/[.14] border border-acento/50 text-acento text-sm">{{ session('aviso') }}</p>
        @endif

        <x-input-error :messages="$errors->all()" />

        @if ($actual)
            @php($u = AjustesDeApuestas::unidad($actual))
            <x-tarjeta titulo="Lo que vale hoy">
                <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                    <dt class="text-secundario">1 unidad de práctica</dt>
                    <dd class="font-semibold text-texto">{{ $dinero($u) }} <span class="font-normal text-secundario">({{ $unidades($actual->stake_percent) }} % de {{ $dinero($actual->bankroll) }})</span></dd>
                    <dt class="text-secundario">1 unidad real</dt>
                    <dd class="font-semibold text-texto">{{ $actual->real_bankroll === null ? 'Sin banca real' : $dinero(AjustesDeApuestas::unidad($actual, true)) }}</dd>
                    <dt class="text-secundario">Límite del día</dt>
                    <dd class="font-semibold text-texto">−{{ $unidades($actual->daily_limit) }} u <span class="font-normal text-secundario">({{ $dinero($u * $actual->daily_limit) }})</span></dd>
                    <dt class="text-secundario">Límite de la semana</dt>
                    <dd class="font-semibold text-texto">−{{ $unidades($actual->weekly_limit) }} u <span class="font-normal text-secundario">({{ $dinero($u * $actual->weekly_limit) }})</span></dd>
                    <dt class="text-secundario">Fold de práctica</dt>
                    <dd class="font-semibold text-texto">hasta {{ $actual->fold_max }} selecciones</dd>
                </dl>
            </x-tarjeta>

            @if ($pendiente)
                <section class="rounded-tarjeta p-4 bg-ambar/10 text-ambar text-sm">
                    <p class="font-semibold">Desde el lunes {{ Carbon::parse($pendiente->valid_from)->format('d/m') }}</p>
                    <ul class="mt-1 list-disc ps-5">
                        @foreach (AjustesDeApuestas::CAMPOS as $c)
                            @if ((string) $pendiente->$c !== (string) $actual->$c)
                                <li>{{ $nombres[$c] }}: {{ $texto($c, $actual->$c) }} → {{ $texto($c, $pendiente->$c) }}</li>
                            @endif
                        @endforeach
                    </ul>
                    <p class="mt-1 text-xs">Sube el riesgo: espera al lunes. Si vuelves a poner los valores de hoy, se cancela.</p>
                </section>
            @endif
        @else
            <p class="text-sm text-secundario">Antes de anotar apuestas, pon tu banca de práctica. Es dinero de mentira: solo sirve para medir.</p>
        @endif

        <form method="POST" action="{{ route('apuestas.ajustes.update') }}" x-data="{ fold: {{ (int) $valores['fold_max'] }} }"
              class="bg-tarjeta border border-borde rounded-tarjeta p-4 space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <x-input-label for="bankroll" value="Banca de práctica ($)" />
                    <x-text-input id="bankroll" name="bankroll" type="number" step="0.01" min="{{ $rangos['bankroll'][0] }}" inputmode="decimal"
                                  :value="old('bankroll', $valores['bankroll'])" required class="mt-1 w-full" />
                </div>
                <div>
                    <x-input-label for="real_bankroll" value="Banca real ($, opcional)" />
                    <x-text-input id="real_bankroll" name="real_bankroll" type="number" step="0.01" min="{{ $rangos['bankroll'][0] }}" inputmode="decimal"
                                  :value="old('real_bankroll', $valores['real_bankroll'])" class="mt-1 w-full" />
                </div>
            </div>
            <p class="-mt-2 text-xs text-secundario">La banca real solo sirve para avisarte cuando una apuesta real pasa tu unidad.</p>

            <div>
                <x-input-label for="stake_percent" value="Porcentaje de la banca por apuesta (1 unidad)" />
                <select id="stake_percent" name="stake_percent" class="mt-1 w-full border-borde rounded-fila">
                    @foreach ([0.5, 1, 1.5, 2] as $p)
                        <option value="{{ $p }}" @selected((float) old('stake_percent', $valores['stake_percent']) === (float) $p)>{{ $unidades($p) }} %</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-secundario">Cada apuesta de práctica es 1 unidad (o media). No hay forma de apostar más para recuperar.</p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <x-input-label for="daily_limit" value="Límite del día (unidades)" />
                    <x-text-input id="daily_limit" name="daily_limit" type="number" step="0.5" min="{{ $rangos['daily_limit'][0] }}" max="{{ $rangos['daily_limit'][1] }}"
                                  inputmode="decimal" :value="old('daily_limit', $valores['daily_limit'])" required class="mt-1 w-full" />
                </div>
                <div>
                    <x-input-label for="weekly_limit" value="Límite de la semana (unidades)" />
                    <x-text-input id="weekly_limit" name="weekly_limit" type="number" step="0.5" min="{{ $rangos['weekly_limit'][0] }}" max="{{ $rangos['weekly_limit'][1] }}"
                                  inputmode="decimal" :value="old('weekly_limit', $valores['weekly_limit'])" required class="mt-1 w-full" />
                </div>
            </div>
            <p class="-mt-2 text-xs text-secundario">Cuenta lo perdido más lo que está en juego. Semana de lunes a domingo (hora de El Salvador). En práctica, al llegar no deja anotar más; en real solo avisa y marca la apuesta.</p>

            <div>
                <x-input-label for="fold_max" value="Máximo de selecciones en un fold de práctica" />
                <select id="fold_max" name="fold_max" x-model.number="fold" class="mt-1 w-full border-borde rounded-fila">
                    @foreach (range($rangos['fold_max'][0], $rangos['fold_max'][1]) as $n)
                        <option value="{{ $n }}" @selected((int) old('fold_max', $valores['fold_max']) === $n)>{{ $n === 1 ? '1 (sin folds)' : $n }}</option>
                    @endforeach
                </select>
                <p x-show="fold > {{ $sinAviso }}" style="display: none" class="mt-2 p-2 rounded-fila bg-ambar/10 text-ambar text-xs">
                    Más de {{ $sinAviso }}: en los exámenes las combinadas acertaron menos de lo que dice el producto
                    (de 5 ganaron ~13 % cuando decía 16.5 %).
                </p>
            </div>

            <div class="p-3 rounded-fila bg-fila text-xs text-secundario space-y-1">
                <p><span class="font-semibold">Cuándo vale cada cambio:</span> lo que baja el riesgo (unidad más chica, límites más bajos, fold más corto), desde hoy. Lo que lo sube, desde el lunes siguiente.</p>
                <p>Si el mes va en pérdida, la unidad de práctica no puede subir hasta el mes que viene. La banca real vale desde hoy.</p>
                @if ($mesEnPerdida)
                    <p class="text-ambar font-semibold">Este mes vas en pérdida: no puedes subir la unidad.</p>
                @endif
            </div>

            <x-primary-button>Guardar</x-primary-button>
        </form>
    </div>
</x-app-layout>
