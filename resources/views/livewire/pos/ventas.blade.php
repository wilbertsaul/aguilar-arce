<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.pos', ['empresa' => $empresaActual?->id]) }}" class="text-sm text-byt-navy underline">← Volver al punto de venta</a>
        <div class="flex flex-wrap items-end justify-between gap-3 mt-2">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Ventas del punto de venta</h1>
                <div class="my-1">@include('livewire.pos._empresa')</div>
                <p class="text-sm text-byt-grey">Total del día, sin lo devuelto: <strong class="text-byt-navy">S/ {{ number_format($total, 2) }}</strong></p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($admin)
                    <a href="{{ route('app.pos.reportes', ['empresa' => $empresaActual?->id]) }}" class="btn-byt-outline !py-1.5 text-sm">Reportes</a>
                @endif
                <input type="date" wire:model.live="fecha" value="{{ $fechaElegida }}" max="{{ today()->toDateString() }}" class="byt-input !py-1.5 text-sm" aria-label="Fecha">
            </div>
        </div>
    </div>

    @if ($mensaje)
        <div role="status" class="rounded-xl px-4 py-3 text-sm {{ $error ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800' }}">{{ $mensaje }}</div>
    @endif

    @if ($devolver)
        @php $credito = $devolver->forma_pago === 'credito'; @endphp
        <div class="bg-white rounded-2xl border-2 border-byt-navy p-6 space-y-4" wire:key="devolver-{{ $devolver->id }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-byt font-bold text-lg text-byt-navy">Anular o devolver {{ $devolver->numeroInterno() }}</h2>
                    <p class="text-sm text-byt-grey">{{ $devolver->documentoNombre() }} @if ($devolver->comprobante) {{ $devolver->comprobante->numeroCompleto() }} @endif · {{ $devolver->cli_nombre }} ·
                        S/ {{ number_format($devolver->total, 2) }}@if ($devolver->devuelto > 0) · ya devuelto S/ {{ number_format($devolver->devuelto, 2) }}@endif
                        @if ($credito) · al crédito, saldo S/ {{ number_format($devolver->saldo, 2) }}@endif</p>
                </div>
                <button type="button" wire:click="cerrarDevolucion" class="text-sm text-byt-grey underline">Cancelar</button>
            </div>

            <div class="flex flex-wrap gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="radio" wire:model.live="tipoDev" value="devolucion"> Devolución (el cliente trae productos)</label>
                <label class="flex items-center gap-2"><input type="radio" wire:model.live="tipoDev" value="anulacion"> Anular toda la venta (error al vender)</label>
            </div>

            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase text-byt-grey border-b border-byt-line">
                    <tr><th class="py-2">Producto</th><th class="text-right">Vendido</th><th class="text-right">Ya devuelto</th><th class="text-right pr-2">Precio</th><th class="w-32">Devolver</th></tr>
                </thead>
                <tbody>
                    @foreach ($devolver->items as $i)
                        @php $ya = $i->devoluciones->sum('cantidad'); $pend = round($i->cantidad - $ya, 4); @endphp
                        <tr class="border-b border-byt-line/60" wire:key="dl-{{ $i->id }}">
                            <td class="py-2">{{ $i->descripcion }} <span class="text-xs text-byt-grey">{{ \App\Models\ComprobanteItem::UNIDADES[$i->unidad] ?? $i->unidad }}</span></td>
                            <td class="text-right">{{ \App\Services\Pos\StockService::formato($i->cantidad) }}</td>
                            <td class="text-right">{{ $ya > 0 ? \App\Services\Pos\StockService::formato($ya) : '—' }}</td>
                            <td class="text-right pr-2">S/ {{ number_format($i->precio_unitario, 2) }}</td>
                            <td class="py-1">
                                @if ($tipoDev === 'anulacion')
                                    <span class="text-byt-grey">{{ \App\Services\Pos\StockService::formato($pend) }}</span>
                                @elseif ($pend > 0)
                                    <input type="number" step="any" min="0" max="{{ $pend }}" wire:model.live.debounce.400ms="cantidades.{{ $i->id }}" class="byt-input !py-1 text-sm" aria-label="Cantidad a devolver de {{ $i->descripcion }}" placeholder="0">
                                @else
                                    <span class="text-byt-grey">Devuelto</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($tipoDev === 'devolucion')
                <button type="button" wire:click="devolverTodo" class="text-sm text-byt-navy underline">Devolver todo lo pendiente</button>
            @endif
            @error('lineas')<p class="text-sm text-red-700">{{ $message }}</p>@enderror

            <div class="grid sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2"><label class="byt-label" for="dev-motivo">Motivo</label>
                    <input id="dev-motivo" wire:model="motivoDev" maxlength="200" class="byt-input" placeholder="{{ $tipoDev === 'anulacion' ? 'Ej.: se cobró el producto equivocado' : 'Ej.: producto fallado' }}">
                    @error('motivo')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label" for="dev-medio">Devolver el dinero en</label>
                    <select id="dev-medio" wire:model="medioDev" class="byt-input" @disabled(($previa['reembolso'] ?? 0) <= 0)>
                        @foreach ($medios as $k => $m)<option value="{{ $k }}">{{ $m }}</option>@endforeach
                    </select>
                    @error('medio')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="reponer"> Volver los productos al stock <span class="text-byt-grey">(desmárcalo si están dañados)</span></label>

            <div class="bg-byt-mist rounded-xl p-4 text-sm space-y-1">
                <p>Se devuelve: <strong>S/ {{ number_format($previa['monto'] ?? 0, 2) }}</strong></p>
                @if (($previa['a_saldo'] ?? 0) > 0)<p>Se rebaja del saldo por cobrar: S/ {{ number_format($previa['a_saldo'], 2) }}</p>@endif
                <p>Dinero que sale de tu caja: <strong>S/ {{ number_format($previa['reembolso'] ?? 0, 2) }}</strong>@if (($previa['reembolso'] ?? 0) > 0) <span class="text-byt-grey">(necesitas tu caja abierta)</span>@endif</p>
                @if ($necesitaNota)
                    <p class="text-byt-grey">Se emite una nota de crédito electrónica de la {{ mb_strtolower($devolver->comprobante->tipoNombre()) }} {{ $devolver->comprobante->numeroCompleto() }} y se envía a SUNAT. Usa un comprobante de tu plan.</p>
                @elseif ($devolver->comprobante)
                    <p class="text-byt-grey">El comprobante no tiene validez en SUNAT ({{ mb_strtolower($devolver->comprobante->estadoNombre()) }}): no se emite nota de crédito.</p>
                @endif
            </div>
            @error('devolucion')<p class="text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $message }}</p>@enderror

            <div class="flex gap-3">
                <button type="button" wire:click="confirmarDevolucion" wire:loading.attr="disabled" wire:target="confirmarDevolucion"
                        wire:confirm="¿Confirmas? No se puede deshacer." class="btn-byt">{{ $tipoDev === 'anulacion' ? 'Anular la venta' : 'Registrar devolución' }}</button>
                <button type="button" wire:click="cerrarDevolucion" class="btn-byt-outline">Cancelar</button>
            </div>
        </div>
    @endif

    @if ($ventas->isEmpty())
        <p class="text-sm text-byt-grey px-2">No hay ventas en esa fecha.</p>
    @else
        <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
            <table class="w-full text-sm min-w-[760px]">
                <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                    <tr><th class="py-3 px-4">Hora</th><th class="pr-3">Venta</th><th class="pr-3">Cliente</th><th class="pr-3">Pago</th><th class="pr-3 text-right">Total</th><th class="pr-3">Estado</th><th class="pr-4 text-right">Acciones</th></tr>
                </thead>
                <tbody>
                    @foreach ($ventas as $v)
                        <tr wire:key="v-{{ $v->id }}" class="border-b border-byt-line/60 align-top">
                            <td class="py-3 px-4 whitespace-nowrap">{{ $v->created_at->format('H:i') }}<p class="text-xs text-byt-grey">{{ $v->user->name }}</p></td>
                            <td class="py-3 pr-3"><p class="font-semibold text-byt-navy">{{ $v->numeroInterno() }}</p>
                                <p class="text-xs text-byt-grey">{{ $v->documentoNombre() }} @if ($v->comprobante) {{ $v->comprobante->numeroCompleto() }} @endif</p></td>
                            <td class="py-3 pr-3">{{ $v->cli_nombre }}</td>
                            <td class="py-3 pr-3 text-xs">{{ $v->pagos->map(fn ($p) => $p->medioNombre())->unique()->join(', ') }}</td>
                            <td class="py-3 pr-3 text-right whitespace-nowrap">S/ {{ number_format($v->total, 2) }}
                                @if ($v->devuelto > 0)<p class="text-xs text-red-700">− S/ {{ number_format($v->devuelto, 2) }}</p>@endif</td>
                            <td class="py-3 pr-3"><span class="text-xs font-semibold rounded-full px-2 py-0.5 {{ $v->comprobante?->estado === 'rechazado' ? 'bg-red-100 text-red-700' : ($v->estado === 'anulada' ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-700') }}">{{ $v->estadoNombre() }}</span>
                                @foreach ($v->devoluciones as $d)
                                    <p class="text-xs text-byt-grey mt-1">{{ $d->tipoNombre() }} {{ $d->created_at->format('d/m H:i') }}@if ($d->comprobante) · NC {{ $d->comprobante->numeroCompleto() }} ({{ mb_strtolower($d->comprobante->estadoNombre()) }})@endif</p>
                                @endforeach</td>
                            <td class="py-3 pr-4 text-right whitespace-nowrap">
                                <a href="{{ route('app.pos.ticket', $v) }}" target="ticket" class="text-xs font-semibold text-byt-navy hover:underline">Reimprimir</a>
                                @if ($admin && $v->estado !== 'anulada')
                                    <button type="button" wire:click="abrirDevolucion({{ $v->id }})" class="block ml-auto mt-1 text-xs font-semibold text-red-700 hover:underline">Anular o devolver</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $ventas->links() }}
    @endif
</div>
