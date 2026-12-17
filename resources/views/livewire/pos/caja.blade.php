@php $sym = 'S/'; @endphp
<div class="space-y-6 max-w-3xl">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.pos', ['empresa' => $empresaActual?->id]) }}" class="text-sm text-byt-navy underline">← Volver al punto de venta</a>
        <div class="flex flex-wrap items-center justify-between gap-3 mt-2">
            <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Caja</h1>
            @if ($empresas->count() > 1)
                <select wire:model.live="empresa" class="byt-input !py-1.5 text-sm max-w-xs">
                    @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
                </select>
            @endif
        </div>
        @if ($mensaje)<p class="mt-3 text-sm rounded-xl p-3 border bg-green-50 border-green-200 text-green-800" role="status">{{ $mensaje }}</p>@endif
        @error('caja')<p class="mt-3 text-sm rounded-xl p-3 border bg-red-50 border-red-200 text-red-700">{{ $message }}</p>@enderror
    </div>

    @if ($resumenCierre)
        <div class="bg-white rounded-2xl border border-byt-line p-6">
            <h2 class="font-semibold text-byt-navy">Cierre de {{ $resumenCierre->caja->nombre }} · {{ $resumenCierre->cerrado_at->format('d/m/Y H:i') }}</h2>
            <table class="w-full text-sm mt-3">
                <thead class="text-left text-xs uppercase text-byt-grey"><tr><th class="py-1">Medio</th><th class="text-right">Esperado</th><th class="text-right">Contado</th><th class="text-right">Diferencia</th></tr></thead>
                <tbody>
                    @foreach ($medios as $m => $n)
                        @php $es = (float) ($resumenCierre->esperado[$m] ?? 0); $co = (float) ($resumenCierre->contado[$m] ?? 0); @endphp
                        @if ($es != 0 || $co != 0)
                            <tr class="border-t border-byt-line/60"><td class="py-1">{{ $n }}</td><td class="text-right">{{ number_format($es, 2) }}</td><td class="text-right">{{ number_format($co, 2) }}</td>
                                <td class="text-right {{ round($co - $es, 2) < 0 ? 'text-red-700' : (round($co - $es, 2) > 0 ? 'text-amber-800' : '') }}">{{ number_format($co - $es, 2) }}</td></tr>
                        @endif
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-byt-line font-semibold"><td class="py-1">Total</td><td></td><td></td><td class="text-right">{{ number_format($resumenCierre->diferencia, 2) }}</td></tr></tfoot>
            </table>
        </div>
    @endif

    @if (! $empresaActual)
        <p class="text-sm text-byt-grey">Ninguna de tus empresas tiene punto de venta.</p>
    @elseif (! $turno)
        <div class="bg-white rounded-2xl border border-byt-line p-6">
            <h2 class="font-semibold text-byt-navy">Abrir caja</h2>
            <div class="grid sm:grid-cols-[1fr_180px_auto] gap-3 mt-3 items-end">
                <div><label class="byt-label" for="caja">Caja</label>
                    <select id="caja" wire:model="caja" class="byt-input">
                        @foreach ($cajas as $c)
                            <option value="{{ $c->id }}" @disabled($c->turnoAbierto)>{{ $c->nombre }}@if ($c->turnoAbierto) — abierta por {{ $c->turnoAbierto->user->name }}@endif</option>
                        @endforeach
                    </select></div>
                <div><label class="byt-label" for="inicial">Monto inicial (efectivo)</label>
                    <input id="inicial" type="number" min="0" step="0.01" wire:model="montoInicial" class="byt-input" placeholder="0.00"></div>
                <button type="button" wire:click="abrir" wire:loading.attr="disabled" class="btn-byt">Abrir caja</button>
            </div>
            @error('monto')<p class="text-xs text-red-700 mt-1">{{ $message }}</p>@enderror
        </div>
    @else
        <div class="bg-white rounded-2xl border border-byt-line p-6">
            <h2 class="font-semibold text-byt-navy">{{ $turno->caja->nombre }} · abierta desde {{ $turno->abierto_at->format('d/m/Y H:i') }}</h2>
            <p class="text-sm text-byt-grey mt-1">Monto inicial {{ $sym }} {{ number_format($turno->monto_inicial, 2) }} · {{ (int) ($ventas->n ?? 0) }} ventas por {{ $sym }} {{ number_format((float) ($ventas->total ?? 0), 2) }}</p>

            <h3 class="text-sm font-semibold text-byt-navy mt-5">Ingreso o egreso de efectivo</h3>
            <div class="grid sm:grid-cols-[130px_130px_1fr_auto] gap-2 mt-2 items-start">
                <select wire:model="movTipo" class="byt-input" aria-label="Tipo"><option value="egreso">Egreso</option><option value="ingreso">Ingreso</option></select>
                <input type="number" min="0" step="0.01" wire:model="movMonto" class="byt-input" placeholder="Monto" aria-label="Monto">
                <input wire:model="movMotivo" maxlength="200" class="byt-input" placeholder="Motivo (p. ej. pago de movilidad)" aria-label="Motivo">
                <button type="button" wire:click="registrarMovimiento" class="btn-byt-outline">Registrar</button>
            </div>
            @error('monto')<p class="text-xs text-red-700 mt-1">{{ $message }}</p>@enderror
            @error('motivo')<p class="text-xs text-red-700 mt-1">{{ $message }}</p>@enderror
            @if ($movimientos->isNotEmpty())
                <ul class="text-sm mt-3 divide-y divide-byt-line/60">
                    @foreach ($movimientos as $m)
                        <li class="py-1.5 flex justify-between gap-3"><span>{{ $m->created_at->format('H:i') }} · {{ $m->motivo }}</span>
                            <span class="{{ $m->tipo === 'egreso' ? 'text-red-700' : 'text-green-800' }}">{{ $m->tipo === 'egreso' ? '−' : '+' }}{{ number_format($m->monto, 2) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-byt-line p-6">
            <h2 class="font-semibold text-byt-navy">Cerrar caja</h2>
            <p class="text-sm text-byt-grey mt-1">Cuenta lo que hay por cada medio. Si dejas un medio vacío, se toma lo esperado.</p>
            <table class="w-full text-sm mt-3">
                <thead class="text-left text-xs uppercase text-byt-grey"><tr><th class="py-1">Medio</th><th class="text-right">Esperado</th><th class="text-right w-40">Contado</th></tr></thead>
                <tbody>
                    @foreach ($medios as $m => $n)
                        <tr class="border-t border-byt-line/60">
                            <td class="py-2">{{ $n }}</td>
                            <td class="text-right">{{ number_format($esperado[$m] ?? 0, 2) }}</td>
                            <td class="text-right"><input type="number" min="0" step="0.01" wire:model="contado.{{ $m }}" class="byt-input !py-1 text-right" placeholder="{{ number_format($esperado[$m] ?? 0, 2, '.', '') }}" aria-label="Contado en {{ $n }}">
                                @error('contado.'.$m)<p class="text-xs text-red-700">{{ $message }}</p>@enderror</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <textarea wire:model="observacion" maxlength="500" rows="2" class="byt-input mt-3" placeholder="Observación (opcional)"></textarea>
            <button type="button" wire:click="cerrar" wire:confirm="¿Cerrar la caja? Un turno cerrado no se puede modificar." class="btn-byt mt-3">Cerrar caja</button>
        </div>
    @endif
</div>
