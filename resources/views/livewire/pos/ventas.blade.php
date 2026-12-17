<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.pos', ['empresa' => $empresaActual?->id]) }}" class="text-sm text-byt-navy underline">← Volver al punto de venta</a>
        <div class="flex flex-wrap items-end justify-between gap-3 mt-2">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Ventas del punto de venta</h1>
                <p class="text-sm text-byt-grey">Total del día: <strong class="text-byt-navy">S/ {{ number_format($total, 2) }}</strong></p>
            </div>
            <div class="flex gap-2">
                @if ($empresas->count() > 1)
                    <select wire:model.live="empresa" class="byt-input !py-1.5 text-sm max-w-xs">
                        @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
                    </select>
                @endif
                <input type="date" wire:model.live="fecha" value="{{ $fechaElegida }}" max="{{ today()->toDateString() }}" class="byt-input !py-1.5 text-sm" aria-label="Fecha">
            </div>
        </div>
    </div>

    @if ($ventas->isEmpty())
        <p class="text-sm text-byt-grey px-2">No hay ventas en esa fecha.</p>
    @else
        <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
            <table class="w-full text-sm min-w-[760px]">
                <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                    <tr><th class="py-3 px-4">Hora</th><th class="pr-3">Venta</th><th class="pr-3">Cliente</th><th class="pr-3">Pago</th><th class="pr-3 text-right">Total</th><th class="pr-3">Estado</th><th class="pr-4 text-right">Ticket</th></tr>
                </thead>
                <tbody>
                    @foreach ($ventas as $v)
                        <tr wire:key="v-{{ $v->id }}" class="border-b border-byt-line/60 align-top">
                            <td class="py-3 px-4 whitespace-nowrap">{{ $v->created_at->format('H:i') }}<p class="text-xs text-byt-grey">{{ $v->user->name }}</p></td>
                            <td class="py-3 pr-3"><p class="font-semibold text-byt-navy">{{ $v->numeroInterno() }}</p>
                                <p class="text-xs text-byt-grey">{{ $v->documentoNombre() }} @if ($v->comprobante) {{ $v->comprobante->numeroCompleto() }} @endif</p></td>
                            <td class="py-3 pr-3">{{ $v->cli_nombre }}</td>
                            <td class="py-3 pr-3 text-xs">{{ $v->pagos->map(fn ($p) => $p->medioNombre())->unique()->join(', ') }}</td>
                            <td class="py-3 pr-3 text-right whitespace-nowrap">S/ {{ number_format($v->total, 2) }}</td>
                            <td class="py-3 pr-3"><span class="text-xs font-semibold rounded-full px-2 py-0.5 {{ $v->comprobante?->estado === 'rechazado' ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-700' }}">{{ $v->estadoNombre() }}</span></td>
                            <td class="py-3 pr-4 text-right"><a href="{{ route('app.pos.ticket', $v) }}" target="ticket" class="text-xs font-semibold text-byt-navy hover:underline">Reimprimir</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $ventas->links() }}
    @endif
</div>
