@php $s = 'S/'; $f = fn ($n) => number_format((float) $n, 2); @endphp
<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.pos.ventas', ['empresa' => $empresaActual?->id]) }}" class="text-sm text-byt-navy underline">← Ventas del punto de venta</a>
        <div class="flex flex-wrap items-end justify-between gap-3 mt-2">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Reportes de ventas</h1>
                <div class="my-1">@include('livewire.pos._empresa')</div>
                <p class="text-sm text-byt-grey">Por la fecha de la venta y sin lo devuelto. Hasta {{ \App\Livewire\Pos\Reportes::MAX_DIAS }} días.</p>
            </div>
            @if ($d)
                <div class="flex flex-wrap items-end gap-2">
                    <div><label class="byt-label" for="r-desde">Desde</label><input id="r-desde" type="date" wire:model.live="desde" max="{{ today()->toDateString() }}" class="byt-input !py-1.5 text-sm"></div>
                    <div><label class="byt-label" for="r-hasta">Hasta</label><input id="r-hasta" type="date" wire:model.live="hasta" max="{{ today()->toDateString() }}" class="byt-input !py-1.5 text-sm"></div>
                </div>
            @endif
        </div>
    </div>

    @if (! $d)
        <p class="text-sm text-byt-grey px-2">Los reportes son para el dueño o el administrador de una empresa con punto de venta.</p>
    @else
        @php $r = $d['resumen']; @endphp
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-2xl border border-byt-line p-4"><p class="text-xs uppercase text-byt-grey">Venta neta</p>
                <p class="font-byt font-extrabold text-2xl text-byt-navy">{{ $s }} {{ $f($r['neto']) }}</p>
                <p class="text-xs text-byt-grey">Vendido {{ $s }} {{ $f($r['bruto']) }} · devuelto {{ $s }} {{ $f($r['devuelto']) }}</p></div>
            <div class="bg-white rounded-2xl border border-byt-line p-4"><p class="text-xs uppercase text-byt-grey">Ganancia</p>
                <p class="font-byt font-extrabold text-2xl {{ $r['ganancia'] < 0 ? 'text-red-700' : 'text-byt-navy' }}">{{ $s }} {{ $f($r['ganancia']) }}</p>
                <p class="text-xs text-byt-grey">Costo {{ $s }} {{ $f($r['costo']) }}@if ($r['margen'] !== null) · margen {{ $r['margen'] }} %@endif</p></div>
            <div class="bg-white rounded-2xl border border-byt-line p-4"><p class="text-xs uppercase text-byt-grey">Ventas</p>
                <p class="font-byt font-extrabold text-2xl text-byt-navy">{{ $r['n'] }}</p>
                <p class="text-xs text-byt-grey">Ticket promedio {{ $s }} {{ $f($r['ticket']) }}@if ($r['anuladas']) · {{ $r['anuladas'] }} anuladas @endif</p></div>
            <div class="bg-white rounded-2xl border border-byt-line p-4"><p class="text-xs uppercase text-byt-grey">Por cobrar (al crédito)</p>
                <p class="font-byt font-extrabold text-2xl text-byt-navy">{{ $s }} {{ $f($r['por_cobrar']) }}</p>
                <p class="text-xs text-byt-grey">Saldo de hoy, de todas las fechas</p></div>
        </div>
        <p class="text-xs text-byt-grey px-1">La ganancia usa el costo promedio de cada producto al momento de la venta. Si un producto no tiene costo cargado, su ganancia sale igual a la venta.</p>

        <div class="bg-white rounded-2xl border border-byt-line p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold text-byt-navy">Por producto <span class="text-xs font-normal text-byt-grey">(los 100 que más venden)</span></h2>
                <button type="button" wire:click="descargar('productos')" class="btn-byt-outline !py-1 text-sm">Descargar para Excel</button>
            </div>
            @if ($d['productos']->isEmpty())
                <p class="text-sm text-byt-grey mt-3">Sin ventas en estas fechas.</p>
            @else
                <div class="overflow-x-auto mt-3">
                    <table class="w-full text-sm min-w-[620px]">
                        <thead class="text-left text-xs uppercase text-byt-grey border-b border-byt-line"><tr><th class="py-2">Producto</th><th class="text-right">Cantidad</th><th class="text-right">Venta neta</th><th class="text-right">Costo</th><th class="text-right">Ganancia</th></tr></thead>
                        <tbody>
                            @foreach ($d['productos'] as $p)
                                <tr class="border-b border-byt-line/60"><td class="py-2">{{ $p->descripcion }} <span class="text-xs text-byt-grey">{{ \App\Models\ComprobanteItem::UNIDADES[$p->unidad] ?? $p->unidad }}</span></td>
                                    <td class="text-right">{{ \App\Services\Pos\StockService::formato($p->cantidad) }}</td><td class="text-right">{{ $f($p->neto) }}</td>
                                    <td class="text-right">{{ $f($p->costo) }}</td><td class="text-right {{ $p->ganancia < 0 ? 'text-red-700' : '' }}">{{ $f($p->ganancia) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="grid lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-byt-line p-6">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-semibold text-byt-navy">Por día</h2>
                    <button type="button" wire:click="descargar('dias')" class="btn-byt-outline !py-1 text-sm">Descargar para Excel</button>
                </div>
                <table class="w-full text-sm mt-3">
                    <thead class="text-left text-xs uppercase text-byt-grey border-b border-byt-line"><tr><th class="py-2">Fecha</th><th class="text-right">Ventas</th><th class="text-right">Devuelto</th><th class="text-right">Neto</th></tr></thead>
                    <tbody>
                        @forelse ($d['dias'] as $x)
                            <tr class="border-b border-byt-line/60"><td class="py-2">{{ \Carbon\Carbon::parse($x->dia)->format('d/m/Y') }}</td><td class="text-right">{{ $x->n }}</td>
                                <td class="text-right">{{ $x->devuelto > 0 ? $f($x->devuelto) : '—' }}</td><td class="text-right font-semibold">{{ $f($x->neto) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="py-3 text-byt-grey">Sin ventas en estas fechas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="space-y-6">
                <div class="bg-white rounded-2xl border border-byt-line p-6">
                    <h2 class="font-semibold text-byt-navy">Por vendedor</h2>
                    <table class="w-full text-sm mt-3">
                        <thead class="text-left text-xs uppercase text-byt-grey border-b border-byt-line"><tr><th class="py-2">Vendedor</th><th class="text-right">Ventas</th><th class="text-right">Neto</th></tr></thead>
                        <tbody>
                            @forelse ($d['vendedores'] as $x)
                                <tr class="border-b border-byt-line/60"><td class="py-2">{{ $x->name }}</td><td class="text-right">{{ $x->n }}</td><td class="text-right">{{ $f($x->neto) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="py-3 text-byt-grey">Sin ventas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="bg-white rounded-2xl border border-byt-line p-6">
                    <h2 class="font-semibold text-byt-navy">Por documento</h2>
                    <table class="w-full text-sm mt-3">
                        <tbody>
                            @forelse ($d['documentos'] as $x)
                                <tr class="border-b border-byt-line/60"><td class="py-2">{{ \App\Models\Venta::DOCUMENTOS[$x->documento] ?? $x->documento }}</td><td class="text-right">{{ $x->n }}</td><td class="text-right">{{ $f($x->neto) }}</td></tr>
                            @empty
                                <tr><td class="py-3 text-byt-grey">Sin ventas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="bg-white rounded-2xl border border-byt-line p-6">
                    <h2 class="font-semibold text-byt-navy">Cobrado por medio de pago</h2>
                    <p class="text-xs text-byt-grey">Pagos y abonos recibidos, menos reembolsos, por la fecha en que ocurrieron.</p>
                    <table class="w-full text-sm mt-3">
                        <thead class="text-left text-xs uppercase text-byt-grey border-b border-byt-line"><tr><th class="py-2">Medio</th><th class="text-right">Cobrado</th><th class="text-right">Reembolsado</th><th class="text-right">Neto</th></tr></thead>
                        <tbody>
                            @forelse ($d['medios'] as $x)
                                <tr class="border-b border-byt-line/60"><td class="py-2">{{ $x->nombre }}</td><td class="text-right">{{ $f($x->cobrado) }}</td>
                                    <td class="text-right">{{ $x->reembolsado > 0 ? $f($x->reembolsado) : '—' }}</td><td class="text-right font-semibold">{{ $f($x->neto) }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="py-3 text-byt-grey">Sin cobros.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
