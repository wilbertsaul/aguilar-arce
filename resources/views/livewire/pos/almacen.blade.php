<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Almacén</h1>
                <p class="text-sm text-byt-grey">Ingresa mercadería a mano o desde una compra descargada en <a href="{{ route('app.compras') }}" class="underline">Compras</a> («Ingresar a almacén»). El stock se suma con su costo.</p>
            </div>
            <div class="flex gap-2">
                @if ($empresas->count() > 1 && ! $formulario)
                    <select wire:model.live="empresa" class="byt-input !py-1.5 text-sm max-w-xs" aria-label="Empresa">
                        @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
                    </select>
                @endif
                @unless ($formulario)<button type="button" wire:click="nuevo" class="btn-byt !py-1.5 text-sm">Nuevo ingreso manual</button>@endunless
            </div>
        </div>
    </div>

    @if ($mensaje)
        <div role="status" class="rounded-xl px-4 py-3 text-sm {{ $error ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800' }}">{{ $mensaje }}</div>
    @endif

    @if ($formulario)
        <form wire:submit="guardar" class="bg-white rounded-2xl border border-byt-line p-6 space-y-5">
            <h2 class="font-byt font-bold text-lg text-byt-navy">{{ $compra ? 'Ingresar la compra '.$documento : 'Ingreso manual' }}</h2>

            @if ($avisoSsco)
                <div class="rounded-xl px-4 py-3 text-sm bg-amber-50 border border-amber-200 text-amber-900">⚠ {{ $avisoSsco }}</div>
            @endif

            <div class="grid sm:grid-cols-4 gap-3">
                <div><label class="text-xs text-byt-grey" for="prov-ruc">RUC del proveedor</label>
                    <input id="prov-ruc" wire:model.live.debounce.500ms="proveedor.ruc" maxlength="11" inputmode="numeric" class="byt-input w-full" @disabled($compra)></div>
                <div class="sm:col-span-2"><label class="text-xs text-byt-grey" for="prov-rs">Razón social</label>
                    <input id="prov-rs" wire:model="proveedor.razon_social" maxlength="250" class="byt-input w-full" @disabled($compra)></div>
                <div><label class="text-xs text-byt-grey" for="ing-fecha">Fecha</label>
                    <input id="ing-fecha" type="date" wire:model="fecha" max="{{ today()->toDateString() }}" class="byt-input w-full" @disabled($compra)></div>
                <div><label class="text-xs text-byt-grey" for="ing-doc">Documento</label>
                    <input id="ing-doc" wire:model="documento" maxlength="40" placeholder="Guía, factura…" class="byt-input w-full" @disabled($compra)></div>
                <div class="sm:col-span-3"><label class="text-xs text-byt-grey" for="ing-obs">Observación</label>
                    <input id="ing-obs" wire:model="observacion" maxlength="500" class="byt-input w-full"></div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[900px]">
                    <thead class="text-left text-xs uppercase tracking-wide text-byt-grey border-b border-byt-line">
                        <tr><th class="py-2 pr-3">Del proveedor</th><th class="pr-3">Producto propio</th><th class="pr-3">Presentación</th><th class="pr-3 w-28">Cantidad</th><th class="pr-3 w-32">Costo unit. sin IGV</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($lineas as $i => $l)
                            @php $prod = $productos[(int) $l['producto_id']] ?? null; @endphp
                            <tr wire:key="l-{{ $i }}" class="border-b border-byt-line/60 align-top">
                                <td class="py-2 pr-3">
                                    @if ($compra)
                                        <p class="font-semibold">{{ $l['descripcion_proveedor'] }}</p>
                                        <p class="text-xs text-byt-grey">{{ $l['codigo_proveedor'] }} · {{ $l['unidad_proveedor'] }}</p>
                                    @else
                                        <input wire:model="lineas.{{ $i }}.descripcion_proveedor" maxlength="500" class="byt-input !py-1 w-full text-sm" placeholder="Descripción (opcional)" aria-label="Descripción">
                                    @endif
                                </td>
                                <td class="py-2 pr-3">
                                    <select wire:model.live="lineas.{{ $i }}.producto_id" class="byt-input !py-1 w-full text-sm" aria-label="Producto propio">
                                        <option value="">{{ $compra ? '— No ingresar esta línea —' : '— Elige —' }}</option>
                                        @foreach ($productos as $p)
                                            <option value="{{ $p->id }}">{{ $p->descripcion }}{{ $p->marca ? ' · '.$p->marca : '' }}{{ $p->medida ? ' · '.$p->medida : '' }}</option>
                                        @endforeach
                                    </select>
                                    @if (! $prod)
                                        <button type="button" wire:click="crearProducto({{ $i }})" class="text-xs underline text-byt-navy mt-1">Crear producto con esta descripción</button>
                                    @else
                                        <p class="text-xs text-byt-grey mt-1">Stock actual: {{ $formato($prod->stock) }}</p>
                                    @endif
                                </td>
                                <td class="py-2 pr-3">
                                    @if ($prod && $prod->presentaciones->isNotEmpty())
                                        <select wire:model="lineas.{{ $i }}.presentacion_id" class="byt-input !py-1 w-full text-sm" aria-label="Presentación">
                                            <option value="">{{ \App\Models\ComprobanteItem::UNIDADES[$prod->unidad] ?? $prod->unidad }}</option>
                                            @foreach ($prod->presentaciones as $pr)<option value="{{ $pr->id }}">{{ $pr->nombre }} (× {{ $formato($pr->factor) }})</option>@endforeach
                                        </select>
                                    @else
                                        <span class="text-xs text-byt-grey">{{ $prod ? (\App\Models\ComprobanteItem::UNIDADES[$prod->unidad] ?? $prod->unidad) : '' }}</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-3"><input type="number" step="0.0001" min="0" wire:model="lineas.{{ $i }}.cantidad" class="byt-input !py-1 w-full text-sm text-right" aria-label="Cantidad"></td>
                                <td class="py-2 pr-3"><input type="number" step="0.0001" min="0" wire:model="lineas.{{ $i }}.costo_unitario" class="byt-input !py-1 w-full text-sm text-right" aria-label="Costo unitario"></td>
                                <td class="py-2 text-right">@unless ($compra)<button type="button" wire:click="quitarLinea({{ $i }})" class="text-red-700 text-xs" aria-label="Quitar línea">✕</button>@endunless</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($compra)
                <p class="text-xs text-byt-grey">El costo es el valor unitario sin IGV de la factura y corresponde a la presentación elegida. La relación proveedor–producto se recuerda para la próxima compra.</p>
            @else
                <button type="button" wire:click="agregarLinea" class="text-sm underline text-byt-navy">+ Agregar línea</button>
            @endif

            <div class="flex gap-2 justify-end">
                <button type="button" wire:click="cancelar" class="btn-byt-outline">Cancelar</button>
                <button class="btn-byt" wire:loading.attr="disabled">Registrar ingreso</button>
            </div>
        </form>
    @endif

    @if ($ingresos->isEmpty())
        <p class="text-sm text-byt-grey px-2">Aún no hay ingresos.</p>
    @else
        <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
            <table class="w-full text-sm min-w-[760px]">
                <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                    <tr><th class="py-3 px-4">Fecha</th><th class="pr-3">Proveedor</th><th class="pr-3">Documento</th><th class="pr-3">Productos</th><th class="pr-4 text-right">Costo sin IGV</th></tr>
                </thead>
                <tbody>
                    @foreach ($ingresos as $g)
                        <tr wire:key="g-{{ $g->id }}" class="border-b border-byt-line/60 align-top">
                            <td class="py-3 px-4 whitespace-nowrap">{{ $g->fecha->format('d/m/Y') }}<p class="text-xs text-byt-grey">{{ $g->user->name }}</p></td>
                            <td class="py-3 pr-3">{{ $g->proveedor?->razon_social ?? '—' }}@if ($g->proveedor)<p class="text-xs text-byt-grey">{{ $g->proveedor->ruc }}</p>@endif</td>
                            <td class="py-3 pr-3">{{ $g->documento ?? '—' }}@if ($g->lote_item_id)<p class="text-xs text-byt-grey">Desde Compras</p>@endif</td>
                            <td class="py-3 pr-3 text-xs">@foreach ($g->items as $it)<p>{{ $formato($it->cantidad * $it->factor) }} × {{ $it->producto->descripcion }}</p>@endforeach</td>
                            <td class="py-3 pr-4 text-right">S/ {{ number_format($g->total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $ingresos->links() }}
    @endif
</div>
