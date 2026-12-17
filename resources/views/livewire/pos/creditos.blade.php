<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.pos', ['empresa' => $empresaActual?->id]) }}" class="text-sm text-byt-navy underline">← Volver al punto de venta</a>
        <div class="flex flex-wrap items-end justify-between gap-3 mt-2">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Ventas al crédito</h1>
                <p class="text-sm text-byt-grey">Por cobrar: <strong class="text-byt-navy">S/ {{ number_format($porCobrar, 2) }}</strong>. Los abonos entran a tu caja abierta.</p>
            </div>
            <div class="flex items-center gap-3">
                @if ($empresas->count() > 1)
                    <select wire:model.live="empresa" class="byt-input !py-1.5 text-sm max-w-xs" aria-label="Empresa">
                        @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
                    </select>
                @endif
                <label class="text-sm flex items-center gap-2"><input type="checkbox" wire:model.live="pendientes"> Solo con saldo</label>
            </div>
        </div>
    </div>

    @if ($mensaje)
        <div role="status" class="rounded-xl px-4 py-3 text-sm {{ $error ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800' }}">{{ $mensaje }}</div>
    @endif

    @if ($ventas->isEmpty())
        <p class="text-sm text-byt-grey px-2">No hay ventas al crédito {{ $pendientes ? 'con saldo' : '' }}.</p>
    @else
        <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
            <table class="w-full text-sm min-w-[820px]">
                <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                    <tr><th class="py-3 px-4">Venta</th><th class="pr-3">Cliente</th><th class="pr-3 text-right">Total</th><th class="pr-3 text-right">Abonado</th><th class="pr-3 text-right">Saldo</th><th class="pr-4 text-right"></th></tr>
                </thead>
                <tbody>
                    @foreach ($ventas as $v)
                        <tr wire:key="v-{{ $v->id }}" class="border-b border-byt-line/60 align-top">
                            <td class="py-3 px-4"><p class="font-semibold text-byt-navy">{{ $v->numeroInterno() }}</p>
                                <p class="text-xs text-byt-grey">{{ $v->created_at->format('d/m/Y') }} · {{ $v->comprobante?->numeroCompleto() }}</p>
                                @foreach ($v->abonos as $a)<p class="text-xs text-byt-grey">Abono {{ $a->created_at->format('d/m') }}: S/ {{ number_format($a->monto, 2) }} ({{ $a->medioNombre() }})</p>@endforeach</td>
                            <td class="py-3 pr-3">{{ $v->cli_nombre }}<p class="text-xs text-byt-grey">{{ $v->cli_num_doc }}</p></td>
                            <td class="py-3 pr-3 text-right">S/ {{ number_format($v->total, 2) }}</td>
                            <td class="py-3 pr-3 text-right">S/ {{ number_format($v->total - $v->saldo, 2) }}</td>
                            <td class="py-3 pr-3 text-right font-semibold {{ $v->saldo > 0 ? 'text-red-700' : 'text-green-800' }}">S/ {{ number_format($v->saldo, 2) }}</td>
                            <td class="py-3 pr-4 text-right">@if ($v->saldo > 0)<button type="button" wire:click="abrirAbono({{ $v->id }})" class="text-xs font-semibold text-byt-navy hover:underline">Registrar abono</button>@endif</td>
                        </tr>
                        @if ($abonando === $v->id)
                            <tr wire:key="ab-{{ $v->id }}" class="bg-byt-mist/50"><td colspan="6" class="px-4 py-3">
                                <form wire:submit="abonar" class="flex flex-wrap items-center gap-2">
                                    <select wire:model="medio" class="byt-input !py-1.5 text-sm" aria-label="Medio de pago">
                                        @foreach ($medios as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach
                                    </select>
                                    <input type="number" step="0.01" min="0.01" wire:model="monto" class="byt-input !py-1.5 text-sm w-32 text-right" aria-label="Monto">
                                    <input type="text" wire:model="operacion" maxlength="40" class="byt-input !py-1.5 text-sm w-40" placeholder="N.° de operación" aria-label="Número de operación">
                                    <button class="btn-byt !py-1.5 text-sm">Registrar</button>
                                    <button type="button" wire:click="$set('abonando', null)" class="text-sm underline">Cancelar</button>
                                </form>
                            </td></tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $ventas->links() }}
    @endif
</div>
