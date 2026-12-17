@php $sym = 'S/'; @endphp
<div class="space-y-4"
     x-data
     x-on:keydown.window.f9.prevent="$wire.abrirCobro()"
     x-on:keydown.window.f4.prevent="$wire.ponerEnEspera()"
     x-on:venta-cobrada.window="window.open($event.detail.url, 'ticket', 'width=420,height=700')">
    @if ($empresas->isEmpty())
        <div class="bg-white rounded-2xl border border-byt-line p-6">
            <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Punto de venta</h1>
            <p class="text-sm text-byt-grey mt-2">Ninguna de tus empresas tiene punto de venta, o tu usuario no puede vender en ellas.
                El tipo de punto de venta se elige al crear la empresa.</p>
        </div>
    @else
        <div class="bg-white rounded-2xl border border-byt-line p-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <h1 class="font-byt font-extrabold text-xl text-byt-navy">Punto de venta</h1>
                @if ($empresas->count() > 1)
                    <select wire:model.live="empresa" class="byt-input !py-1.5 text-sm max-w-xs">
                        @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
                    </select>
                @endif
                @if (! $empresaActual?->produccion)<span class="text-[11px] font-semibold rounded-full px-2 py-0.5 bg-amber-100 text-amber-900">BETA · sin validez</span>@endif
            </div>
            <div class="flex items-center gap-3 text-sm">
                @if ($turno)
                    <span class="inline-flex items-center gap-1 text-green-800"><span class="material-symbols-outlined text-base" aria-hidden="true">point_of_sale</span>{{ $turno->caja->nombre }} · abierta</span>
                @endif
                <a href="{{ route('app.pos.caja', ['empresa' => $empresaActual?->id]) }}" class="btn-byt-outline !py-1.5 text-sm">{{ $turno ? 'Caja' : 'Abrir caja' }}</a>
                <a href="{{ route('app.pos.ventas', ['empresa' => $empresaActual?->id]) }}" class="btn-byt-outline !py-1.5 text-sm">Ventas</a>
                <a href="{{ route('app.pos.cotizaciones', ['empresa' => $empresaActual?->id]) }}" class="btn-byt-outline !py-1.5 text-sm">Cotizaciones</a>
                <a href="{{ route('app.pos.creditos', ['empresa' => $empresaActual?->id]) }}" class="btn-byt-outline !py-1.5 text-sm">Créditos</a>
            </div>
        </div>

        @if ($mensaje)
            <p class="text-sm rounded-xl p-3 border {{ $error ? 'bg-red-50 border-red-200 text-red-700' : 'bg-green-50 border-green-200 text-green-800' }}" role="status">
                {{ $mensaje }}
                @if (! $error && $ultima)
                    <a href="{{ route('app.pos.ticket', $ultima) }}" target="ticket" class="underline font-semibold ml-2">Imprimir ticket</a>
                @endif
                @if (! $error && $cotizacionGuardada)
                    <a href="{{ route('app.pos.cotizacion.pdf', $cotizacionGuardada) }}" target="_blank" class="underline font-semibold ml-2">Ver PDF</a>
                    <a href="{{ route('app.pos.cotizaciones', ['empresa' => $empresaActual?->id]) }}" class="underline ml-2">Cotizaciones</a>
                @endif
            </p>
        @endif

        @if ($resumen['cotizacion'])
            <div class="bg-blue-50 border border-blue-200 text-blue-900 rounded-2xl p-4 text-sm flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p><strong>Vendiendo la cotización {{ $resumen['cotizacion']->numeroInterno() }}</strong> (vence el {{ $resumen['cotizacion']->vence->format('d/m/Y') }}). Se cobra lo cotizado; se vuelve a revisar el stock.</p>
                    @foreach ($avisosCotizacion as $a)<p class="text-amber-800 mt-1">⚠ {{ $a }}</p>@endforeach
                </div>
                <button type="button" wire:click="salirDeCotizacion" class="underline font-semibold">Salir de la cotización</button>
            </div>
        @endif

        @if (! $turno)
            <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-2xl p-5 text-sm">
                Para vender abre tu caja con el monto inicial.
                <a href="{{ route('app.pos.caja', ['empresa' => $empresaActual?->id]) }}" class="underline font-semibold">Abrir caja</a>
            </div>
        @else
            <div class="grid lg:grid-cols-[1fr_380px] gap-4 items-start">
                {{-- Izquierda: búsqueda, botones rápidos y resultados --}}
                <div class="space-y-4">
                    <div class="bg-white rounded-2xl border border-byt-line p-4">
                        <label for="pos-buscar" class="sr-only">Buscar o escanear</label>
                        {{-- El texto vive en el navegador: así, aunque el lector escanee muy rápido, ningún código se pierde ni se pisa. --}}
                        <div wire:ignore x-data="{ q: '' }">
                            <input id="pos-buscar" type="text" autocomplete="off" x-model="q"
                                   x-on:input.debounce.300ms="$wire.set('buscar', q)"
                                   x-on:keydown.enter.prevent="const v = q.trim(); q = ''; if (v !== '') $wire.escanear(v)"
                                   x-on:pos-limpiar-buscar.window="q = ''"
                                   x-init="$el.focus(); Livewire.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(() => { const a = document.activeElement; if (!a || a === document.body) $el.focus() })))"
                                   class="byt-input text-lg" placeholder="Buscar o escanear código de barras…">
                        </div>

                        @if ($rapidos->isNotEmpty())
                            <div class="flex flex-wrap gap-2 mt-3">
                                @foreach ($rapidos as $r)
                                    <button type="button" wire:click="agregar({{ $r->id }})" class="px-3 py-2 rounded-xl border border-byt-line bg-byt-mist text-sm font-semibold text-byt-navy hover:border-byt-navy">{{ $r->descripcion }}</button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @if ($resultados->isNotEmpty())
                        <div class="bg-white rounded-2xl border border-byt-line divide-y divide-byt-line/60">
                            @foreach ($resultados as $r)
                                <div wire:key="r-{{ $r->id }}">
                                    <button type="button" wire:click="agregar({{ $r->id }})" class="w-full flex items-center justify-between gap-3 px-4 py-3 text-left hover:bg-byt-mist">
                                        <span><span class="font-semibold text-byt-navy">{{ $r->descripcion }}</span>
                                            <span class="block text-xs text-byt-grey">{{ collect([$r->codigo_barras ?: $r->codigo, $r->marca, $r->modelo, $r->medida, $r->ubicacion ? 'Ubic. '.$r->ubicacion : null])->filter()->join(' · ') }}
                                                @if ($r->controla_stock) · Stock {{ \App\Services\Pos\StockService::formato($r->stock) }}@endif</span></span>
                                        <span class="font-semibold whitespace-nowrap">{{ $sym }} {{ number_format($r->precio, 2) }}</span>
                                    </button>
                                    @if ($r->presentaciones->isNotEmpty())
                                        <div class="flex flex-wrap gap-2 px-4 pb-3 -mt-1">
                                            @foreach ($r->presentaciones as $pr)
                                                <button type="button" wire:click="agregar({{ $r->id }}, true, {{ $pr->id }})" class="text-xs rounded-lg border border-byt-line px-2 py-1 hover:border-byt-navy">{{ $pr->nombre }} · {{ $sym }} {{ number_format($pr->precio, 2) }}</button>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @elseif (mb_strlen(trim($buscar)) >= 2)
                        <p class="text-sm text-byt-grey px-2">Ningún producto coincide.</p>
                    @endif

                    @if ($espera)
                        <div class="bg-white rounded-2xl border border-byt-line p-4">
                            <p class="text-xs font-semibold text-byt-grey uppercase tracking-wide mb-2">En espera ({{ count($espera) }})</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($espera as $i => $e)
                                    <button type="button" wire:click="retomar({{ $i }})" class="btn-byt-outline !py-1.5 text-sm">{{ $e['hora'] }} · {{ count($e['carrito']) }} producto{{ count($e['carrito']) === 1 ? '' : 's' }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Derecha: carrito, cliente, documento y cobro --}}
                <div class="bg-white rounded-2xl border border-byt-line p-4 space-y-4 lg:sticky lg:top-4">
                    <div>
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold text-byt-grey uppercase tracking-wide">Cliente</p>
                            @if ($cliente['tipo_doc'] !== '0')<button type="button" wire:click="clienteVarios" class="text-xs underline">Clientes varios</button>@endif
                        </div>
                        <div class="flex gap-2 mt-1">
                            <input wire:model="cliente.num_doc" wire:keydown.enter.prevent="buscarCliente" inputmode="numeric" maxlength="11" class="byt-input !py-1.5 text-sm" placeholder="DNI o RUC (vacío: varios)">
                            <button type="button" wire:click="buscarCliente" class="btn-byt-outline !py-1.5 text-sm">Buscar</button>
                        </div>
                        @if ($cliente['tipo_doc'] !== '0')
                            <input wire:model.blur="cliente.nombre" class="byt-input !py-1.5 text-sm mt-2" placeholder="Nombre o razón social">
                        @else
                            <p class="text-sm text-byt-navy mt-1">Clientes varios</p>
                        @endif
                        @error('cliente')<p class="text-xs text-red-700 mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div class="border-t border-byt-line pt-3 space-y-2 max-h-[45vh] overflow-y-auto">
                        @forelse ($carrito as $i => $l)
                            @php $ln = $resumen['lineas'][$i] ?? null; @endphp
                            @if ($ln)
                                <div wire:key="c-{{ $l['producto_id'] }}" class="text-sm">
                                    <div class="flex justify-between gap-2">
                                        <p class="font-semibold text-byt-navy">{{ $ln['producto']->descripcion }}@if ($ln['presentacion']) <span class="font-normal text-byt-grey">({{ $ln['presentacion']->nombre }})</span>@endif
                                            @if ($ln['mayor'])<span class="ml-1 text-[10px] font-semibold rounded-full px-1.5 py-0.5 bg-green-100 text-green-800">Precio por mayor</span>@endif</p>
                                        @unless ($cotizacion)<button type="button" wire:click="quitar({{ $i }})" class="text-byt-grey hover:text-red-700" aria-label="Quitar {{ $ln['producto']->descripcion }}"><span class="material-symbols-outlined text-base" aria-hidden="true">close</span></button>@endunless
                                    </div>
                                    <div class="flex items-center gap-2 mt-1">
                                        <input type="number" wire:model.live.debounce.400ms="carrito.{{ $i }}.cantidad" min="0" step="{{ $ln['decimales'] ? '0.0001' : '1' }}"
                                               class="byt-input !py-1 w-24 text-sm" aria-label="Cantidad" @disabled($cotizacion)>
                                        <span class="text-xs text-byt-grey">{{ $ln['decimales'] ? mb_strtolower(\App\Models\ComprobanteItem::UNIDADES[$ln['presentacion']?->unidad ?? $ln['producto']->unidad] ?? '') : '' }} × {{ number_format($ln['precio'], 2) }}</span>
                                        <span class="ml-auto font-semibold">{{ number_format($ln['importe'] - $ln['descuento'], 2) }}</span>
                                    </div>
                                    @if ($ln['producto']->presentaciones->isNotEmpty() && ! $cotizacion)
                                        <select wire:model.live="carrito.{{ $i }}.presentacion_id" class="byt-input !py-1 text-xs mt-1" aria-label="Presentación">
                                            <option value="">{{ \App\Models\ComprobanteItem::UNIDADES[$ln['producto']->unidad] ?? 'Unidad' }} · {{ number_format($ln['producto']->precio, 2) }}</option>
                                            @foreach ($ln['producto']->presentaciones as $pr)<option value="{{ $pr->id }}">{{ $pr->nombre }} · {{ number_format($pr->precio, 2) }}</option>@endforeach
                                        </select>
                                    @endif
                                    @unless ($cotizacion)
                                    <details class="mt-1"><summary class="text-xs text-byt-grey cursor-pointer">Descuento</summary>
                                        <input type="number" wire:model.live.debounce.400ms="carrito.{{ $i }}.descuento" min="0" step="0.01" class="byt-input !py-1 w-28 text-sm mt-1" placeholder="0.00" aria-label="Descuento de la línea">
                                    </details>
                                    @endunless
                                </div>
                            @endif
                        @empty
                            <p class="text-sm text-byt-grey">Escanea o busca un producto.</p>
                        @endforelse
                    </div>

                    <div class="border-t border-byt-line pt-3 text-sm space-y-1">
                        <div class="flex justify-between"><span>Subtotal</span><span>{{ number_format($resumen['subtotal'], 2) }}</span></div>
                        <div class="flex justify-between items-center gap-2"><span>Descuento total</span>
                            <input type="number" wire:model.live.debounce.400ms="descuento" min="0" step="0.01" class="byt-input !py-1 w-24 text-sm text-right" placeholder="0.00" aria-label="Descuento total"></div>
                        @if ($descuentoMax !== null)<p class="text-[11px] text-byt-grey">Puedes descontar hasta {{ rtrim(rtrim(number_format($descuentoMax, 2), '0'), '.') }}% del total.</p>@endif
                        <div class="flex justify-between text-lg font-extrabold text-byt-navy pt-1"><span>TOTAL</span><span>{{ $sym }} {{ number_format($resumen['total'], 2) }}</span></div>
                    </div>

                    <div class="flex gap-2" role="radiogroup" aria-label="Documento">
                        @foreach ($documentos as $k => $n)
                            <label class="flex-1 text-center cursor-pointer rounded-xl border px-2 py-2 text-sm font-semibold {{ $documento === $k ? 'border-byt-navy bg-byt-mist text-byt-navy' : 'border-byt-line text-byt-grey' }}">
                                <input type="radio" wire:model.live="documento" value="{{ $k }}" class="sr-only">{{ $n }}</label>
                        @endforeach
                    </div>
                    @if ($documento === 'NV')<p class="text-[11px] text-byt-grey">La nota de venta no es comprobante de pago. No reemplaza a la boleta cuando corresponde emitirla.</p>@endif

                    @if (! $cotizacion)
                        <details class="text-sm">
                            <summary class="cursor-pointer text-byt-navy font-semibold">Guardar como cotización</summary>
                            <div class="flex items-center gap-2 mt-2">
                                <label for="dias-cot" class="text-xs text-byt-grey">Vigencia (días)</label>
                                <input id="dias-cot" type="number" min="1" max="90" wire:model="diasCotizacion" class="byt-input !py-1 w-20 text-sm">
                                <button type="button" wire:click="guardarCotizacion" @disabled(! $carrito) class="btn-byt-outline !py-1.5 text-sm ml-auto">Cotizar</button>
                            </div>
                            <p class="text-[11px] text-byt-grey mt-1">No descuenta stock ni emite comprobante.</p>
                        </details>
                    @endif

                    <div class="flex gap-2">
                        <button type="button" wire:click="ponerEnEspera" @disabled(! $carrito || $cotizacion) class="btn-byt-outline flex-1 text-sm">En espera (F4)</button>
                        <button type="button" wire:click="abrirCobro" @disabled(! $carrito) class="btn-byt flex-[2] text-base">COBRAR (F9)</button>
                    </div>
                </div>
            </div>
        @endif

        @if ($cobrando)
            <div class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" x-on:keydown.escape.window="$wire.set('cobrando', false)">
                <div class="bg-white rounded-2xl w-full max-w-md p-6 space-y-4" role="dialog" aria-modal="true" aria-labelledby="cobro-titulo">
                    <h2 id="cobro-titulo" class="font-byt font-extrabold text-xl text-byt-navy">Cobrar {{ $sym }} {{ number_format($resumen['total'], 2) }}</h2>
                    @if ($documento === '01')
                        <div class="flex gap-2 text-sm" role="radiogroup" aria-label="Forma de pago">
                            @foreach (['contado' => 'Contado', 'credito' => 'Crédito (cuotas)'] as $k => $n)
                                <label class="flex-1 text-center cursor-pointer rounded-xl border px-2 py-1.5 font-semibold {{ $formaPago === $k ? 'border-byt-navy bg-byt-mist text-byt-navy' : 'border-byt-line text-byt-grey' }}">
                                    <input type="radio" wire:model.live="formaPago" value="{{ $k }}" class="sr-only">{{ $n }}</label>
                            @endforeach
                        </div>
                    @endif
                    @if ($documento === '01' && $formaPago === 'credito')
                        <div class="space-y-2 text-sm">
                            <div class="flex items-center gap-2">
                                <label for="num-cuotas">Cuotas</label>
                                <input id="num-cuotas" type="number" min="1" max="24" wire:model="numCuotas" class="byt-input !py-1 w-20">
                                <button type="button" wire:click="repartirCuotas" class="underline text-xs">Repartir en cuotas mensuales</button>
                            </div>
                            @foreach ($cuotas as $k => $q)
                                <div class="grid grid-cols-[30px_1fr_1fr] gap-2 items-center" wire:key="cuota-{{ $k }}">
                                    <span class="text-xs text-byt-grey">{{ $k + 1 }}</span>
                                    <input type="number" min="0" step="0.01" wire:model.live.debounce.400ms="cuotas.{{ $k }}.monto" class="byt-input !py-1 text-right" aria-label="Monto de la cuota {{ $k + 1 }}">
                                    <input type="date" wire:model="cuotas.{{ $k }}.fecha_pago" class="byt-input !py-1" aria-label="Vencimiento de la cuota {{ $k + 1 }}">
                                </div>
                            @endforeach
                            @php $sumaCuotas = round(collect($cuotas)->sum(fn ($q) => (float) $q['monto']), 2); @endphp
                            <p class="text-xs {{ abs($sumaCuotas - $resumen['total']) > 0.001 ? 'text-red-700' : 'text-byt-grey' }}">Suma de cuotas: {{ number_format($sumaCuotas, 2) }} de {{ number_format($resumen['total'], 2) }}. Los abonos se registran en «Créditos».</p>
                        </div>
                    @else
                    <div class="space-y-2">
                        @foreach ($medios as $m => $n)
                            <div class="grid grid-cols-[110px_1fr_auto] gap-2 items-center">
                                <label for="pago-{{ $m }}" class="text-sm font-semibold">{{ $n }}</label>
                                <input id="pago-{{ $m }}" type="number" min="0" step="0.01" wire:model.live.debounce.300ms="pagos.{{ $m }}.monto" class="byt-input !py-1.5 text-right" placeholder="0.00"
                                       @if ($m === 'efectivo') x-init="$el.focus()" @endif>
                                <button type="button" wire:click="exacto('{{ $m }}')" class="text-xs underline">Exacto</button>
                                @if ($m !== 'efectivo' && (float) ($pagos[$m]['monto'] ?: 0) > 0)
                                    <span></span><input wire:model="pagos.{{ $m }}.operacion" maxlength="40" class="byt-input !py-1 text-xs" placeholder="N.º de operación (opcional)"><span></span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @endif
                    @unless ($documento === '01' && $formaPago === 'credito')
                    <div class="text-sm space-y-1 border-t border-byt-line pt-3">
                        <div class="flex justify-between"><span>Recibido</span><span>{{ number_format($resumen['pagado'], 2) }}</span></div>
                        @if ($resumen['falta'] > 0)
                            <div class="flex justify-between text-red-700 font-semibold"><span>Falta</span><span>{{ number_format($resumen['falta'], 2) }}</span></div>
                        @else
                            <div class="flex justify-between text-lg font-extrabold text-green-800"><span>Vuelto</span><span>{{ $sym }} {{ number_format($resumen['vuelto'], 2) }}</span></div>
                        @endif
                    </div>
                    @endunless
                    <div class="flex gap-2">
                        <button type="button" wire:click="$set('cobrando', false)" class="btn-byt-outline flex-1">Volver</button>
                        <button type="button" wire:click="cobrar" wire:loading.attr="disabled" wire:target="cobrar" @disabled($resumen['falta'] > 0 && ! ($documento === '01' && $formaPago === 'credito')) class="btn-byt flex-[2]">
                            <span wire:loading.remove wire:target="cobrar">Cobrar e imprimir</span><span wire:loading wire:target="cobrar">Cobrando…</span></button>
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>
