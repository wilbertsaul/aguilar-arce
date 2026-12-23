@php $sim = $moneda === 'USD' ? 'US$' : 'S/'; $esNota = $tipo_doc === '07'; @endphp
<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.ventas') }}" class="text-sm text-byt-grey hover:text-byt-navy">← Ventas</a>
        <div class="flex flex-wrap items-center justify-between gap-3 mt-2">
            <h1 class="font-byt font-extrabold text-2xl text-byt-navy">{{ $esNota ? 'Nota de crédito' : 'Emitir comprobante' }}</h1>
            <span class="text-sm text-byt-grey">Te quedan <strong class="text-byt-navy">{{ number_format($disponibles) }}</strong> comprobantes este mes</span>
        </div>

        @if ($aviso)<p class="mt-4 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">{{ $aviso }}</p>@endif
        @foreach (['empresa', 'cupo', 'serie', 'afectado_id', 'items', 'cuotas'] as $k)
            @error($k)<p class="mt-3 text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $message }}</p>@enderror
        @endforeach

        @if (! $puedeEmitir)
            <p class="mt-4 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">Tu usuario es de solo lectura: no puede emitir.</p>
        @elseif ($empresas->isEmpty())
            <p class="mt-4 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">
                {{ $hayEmpresas ? 'Ninguna de tus empresas está lista para emitir.' : 'Aún no tienes empresas.' }}
                @if ($verEmpresas || ! $hayEmpresas)<a href="{{ route('app.empresas') }}" class="underline">Ir a Empresas</a>@endif</p>
        @endif
    </div>

    @if ($puedeEmitir && $empresas->isNotEmpty())
    <div class="bg-white rounded-2xl border border-byt-line p-6 space-y-5">
        <div class="grid sm:grid-cols-4 gap-4">
            <div class="sm:col-span-2">
                <label class="byt-label">Empresa</label>
                <select wire:model.live="empresaId" class="byt-input" @disabled($esNota)>
                    @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }} ({{ $e->produccion ? 'producción' : 'beta' }})</option>@endforeach
                </select>
            </div>
            <div>
                <label class="byt-label">Comprobante</label>
                @if ($esNota)
                    <input class="byt-input" value="Nota de crédito" disabled>
                @else
                    <select wire:model.live="tipo_doc" class="byt-input">
                        <option value="03">Boleta</option>
                        <option value="01">Factura</option>
                    </select>
                @endif
            </div>
            <div>
                <label class="byt-label">Serie</label>
                <select wire:model="serie" class="byt-input">
                    @forelse ($series as $s)<option value="{{ $s }}">{{ $s }}</option>@empty<option value="">Sin series</option>@endforelse
                </select>
            </div>
        </div>
        @if ($empresa && ! $empresa->produccion)
            <p class="text-xs bg-slate-50 border border-slate-200 text-slate-700 rounded-xl p-2">Ambiente beta: el comprobante va a los servidores de prueba de SUNAT y no tiene validez tributaria.</p>
        @endif

        @if ($esNota && $afectado)
            <div class="grid sm:grid-cols-3 gap-4 bg-byt-mist rounded-xl p-4">
                <div class="text-sm"><p class="text-byt-grey">Modifica</p><p class="font-semibold text-byt-navy">{{ $afectado->tipoNombre() }} {{ $afectado->numeroCompleto() }}</p>
                    <p class="text-byt-grey">{{ $afectado->simboloMoneda() }} {{ number_format($afectado->total, 2) }}</p></div>
                <div>
                    <label class="byt-label">Motivo</label>
                    <select wire:model.live="motivo_codigo" class="byt-input">
                        @foreach (\App\Models\Comprobante::MOTIVOS_NC as $k => $m)<option value="{{ $k }}">{{ $k }} · {{ $m }}</option>@endforeach
                    </select>
                    @error('motivo_codigo')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="byt-label">Sustento (opcional)</label>
                    <input wire:model="motivo_descripcion" class="byt-input" maxlength="250" placeholder="{{ \App\Models\Comprobante::MOTIVOS_NC[$motivo_codigo] ?? '' }}">
                </div>
            </div>
        @endif

        {{-- Cliente --}}
        <fieldset class="space-y-3" @disabled($esNota)>
            <legend class="font-semibold text-byt-navy text-sm">Cliente</legend>
            <div class="grid sm:grid-cols-[170px_1fr] gap-4">
                <div>
                    <label class="byt-label">Documento</label>
                    <select wire:model.live="cliente.tipo_doc" class="byt-input">
                        @foreach (\App\Models\Cliente::TIPOS_DOC as $k => $l)
                            @if ($tipo_doc !== '01' || (string) $k === '6')<option value="{{ $k }}">{{ $l }}</option>@endif
                        @endforeach
                    </select>
                </div>
                @if ($cliente['tipo_doc'] !== '0')
                    <div>
                        <label class="byt-label">Número</label>
                        <div class="flex gap-2">
                            <input wire:model="cliente.num_doc" class="byt-input" maxlength="15">
                            @if (in_array($cliente['tipo_doc'], ['1', '6'], true) && ! $esNota)
                                <button type="button" wire:click="buscarCliente" wire:loading.attr="disabled" class="btn-byt-outline whitespace-nowrap">Buscar</button>
                            @endif
                        </div>
                        @error('cliente.num_doc')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                @else
                    <p class="text-sm text-byt-grey self-end pb-2">Boleta sin identificar al cliente (solo hasta S/ 700).</p>
                    @error('cliente.num_doc')<p class="text-xs text-red-600 mt-1 sm:col-span-2">{{ $message }}</p>@enderror
                @endif
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="byt-label">{{ $cliente['tipo_doc'] === '6' ? 'Razón social' : 'Nombre' }}</label>
                    <input wire:model="cliente.nombre" class="byt-input" placeholder="{{ $cliente['tipo_doc'] === '0' ? 'CLIENTES VARIOS' : '' }}">
                    @error('cliente.nombre')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label">Correo (opcional)</label><input wire:model="cliente.email" type="email" class="byt-input">
                    @error('cliente.email')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <p class="text-xs text-byt-grey mt-1">Le enviaremos el PDF y el XML cuando SUNAT acepte el comprobante.</p></div>
                <div><label class="byt-label">Dirección (opcional)</label><input wire:model="cliente.direccion" class="byt-input"></div>
                <div><label class="byt-label">Celular (opcional, para WhatsApp)</label>
                    <input wire:model="cliente.telefono" type="tel" inputmode="tel" class="byt-input" maxlength="20" placeholder="987 654 321">
                    @error('cliente.telefono')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    @if ($whatsappAuto)<p class="text-xs text-byt-grey mt-1">Le enviaremos el PDF por WhatsApp cuando SUNAT acepte el comprobante.</p>@endif
                </div>
            </div>
        </fieldset>

        {{-- Ítems --}}
        @php $itemsFijos = $esNota && in_array($motivo_codigo, \App\Models\Comprobante::MOTIVOS_TOTALES, true); @endphp
        <fieldset class="space-y-2" @disabled($itemsFijos)>
            <legend class="font-semibold text-byt-navy text-sm">Detalle @if ($itemsFijos)<span class="font-normal text-byt-grey">(este motivo repite todo el comprobante)</span>@endif</legend>
            <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[720px] table-fixed">
                    <thead class="text-left text-xs uppercase tracking-wide text-byt-grey border-b border-byt-line">
                        <tr><th class="py-2 pr-2 min-w-[220px]">Descripción</th><th class="pr-2 w-32">Unidad</th><th class="pr-2 w-20">Cant.</th><th class="pr-2 w-28">Precio c/IGV</th><th class="pr-2 w-32">Afectación</th><th class="pr-2 w-24 text-right">Importe</th><th class="w-8"></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $i => $item)
                            <tr wire:key="item-{{ $i }}" class="border-b border-byt-line/60 align-top">
                                <td class="py-2 pr-2"><input wire:model.live.debounce.500ms="items.{{ $i }}.descripcion" class="byt-input !py-1.5" maxlength="500"
                                        @if ($productos->isNotEmpty()) list="productos-catalogo" placeholder="Escribe o elige un producto" @endif autocomplete="off">
                                    @if (filled($item['codigo'] ?? ''))<p class="text-[11px] text-byt-grey mt-0.5">Código {{ $item['codigo'] }}</p>@endif
                                    @error('items.'.$i.'.descripcion')<p class="text-xs text-red-600">{{ $message }}</p>@enderror</td>
                                <td class="pr-2 py-2"><select wire:model="items.{{ $i }}.unidad" class="byt-input !py-1.5">
                                    @foreach (\App\Models\ComprobanteItem::UNIDADES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></td>
                                <td class="pr-2 py-2"><input wire:model.live.debounce.400ms="items.{{ $i }}.cantidad" type="number" step="any" min="0" class="byt-input !py-1.5">
                                    @error('items.'.$i.'.cantidad')<p class="text-xs text-red-600">{{ $message }}</p>@enderror</td>
                                <td class="pr-2 py-2"><input wire:model.live.debounce.400ms="items.{{ $i }}.precio_unitario" type="number" step="any" min="0" class="byt-input !py-1.5">
                                    @error('items.'.$i.'.precio_unitario')<p class="text-xs text-red-600">{{ $message }}</p>@enderror</td>
                                <td class="pr-2 py-2"><select wire:model.live="items.{{ $i }}.afectacion" class="byt-input !py-1.5">
                                    @foreach (\App\Models\ComprobanteItem::AFECTACIONES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></td>
                                <td class="pr-2 py-3 text-right whitespace-nowrap">{{ $sim }} {{ number_format($totales['lineas'][$i]['total'] ?? 0, 2) }}</td>
                                <td class="py-2">@if (count($items) > 1 && ! $itemsFijos)<button type="button" wire:click="quitarItem({{ $i }})" class="text-byt-grey hover:text-red-600" title="Quitar"><span class="material-symbols-outlined">close</span></button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($productos->isNotEmpty())
                <datalist id="productos-catalogo">
                    @foreach ($productos as $p)
                        <option value="{{ \App\Livewire\Ventas\Emitir::etiquetaProducto($p) }}">{{ $p->simboloMoneda() }} {{ number_format($p->precio, 2) }}</option>
                    @endforeach
                </datalist>
            @endif
            <div class="flex flex-wrap items-center gap-4">
                @unless ($itemsFijos)<button type="button" wire:click="agregarItem" class="text-sm text-byt-navy font-semibold">+ Agregar ítem</button>@endunless
                @if ($empresa && $productos->isEmpty() && ! $esNota)
                    <a href="{{ route('app.productos', ['empresa' => $empresa->id]) }}" class="text-sm text-byt-grey hover:text-byt-navy">Arma tu catálogo de productos para no escribirlos cada vez</a>
                @endif
            </div>
        </fieldset>

        <div class="grid sm:grid-cols-2 gap-6">
            <div class="space-y-4">
                @unless ($esNota)
                    <div class="grid grid-cols-2 gap-4">
                        <div><label class="byt-label">Moneda</label>
                            <select wire:model.live="moneda" class="byt-input"><option value="PEN">Soles (PEN)</option><option value="USD">Dólares (USD)</option></select></div>
                        @if ($tipo_doc === '01')
                            <div><label class="byt-label">Forma de pago</label>
                                <select wire:model.live="forma_pago" class="byt-input"><option value="contado">Contado</option><option value="credito">Crédito</option></select></div>
                        @endif
                    </div>
                    @if ($forma_pago === 'credito')
                        <div class="space-y-2">
                            <p class="text-sm font-semibold text-byt-navy">Cuotas (deben sumar el total)</p>
                            @foreach ($cuotas as $q => $cuota)
                                <div wire:key="cuota-{{ $q }}" class="flex gap-2 items-center">
                                    <span class="text-xs text-byt-grey w-6">{{ $q + 1 }}</span>
                                    <input wire:model="cuotas.{{ $q }}.monto" type="number" step="0.01" min="0" class="byt-input !py-1.5" placeholder="Monto">
                                    <input wire:model="cuotas.{{ $q }}.fecha_pago" type="date" class="byt-input !py-1.5">
                                    @if (count($cuotas) > 1)<button type="button" wire:click="quitarCuota({{ $q }})" class="text-byt-grey hover:text-red-600"><span class="material-symbols-outlined">close</span></button>@endif
                                </div>
                                @error('cuotas.'.$q.'.monto')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                                @error('cuotas.'.$q.'.fecha_pago')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                            @endforeach
                            <button type="button" wire:click="agregarCuota" class="text-sm text-byt-navy font-semibold">+ Agregar cuota</button>
                        </div>
                    @endif
                @endunless
                <div><label class="byt-label">Observación (opcional)</label><input wire:model="observacion" class="byt-input" maxlength="500"></div>
            </div>

            <div class="bg-byt-mist rounded-xl p-4 text-sm space-y-1 self-start">
                @foreach (['op_gravadas' => 'Op. gravadas', 'op_exoneradas' => 'Op. exoneradas', 'op_inafectas' => 'Op. inafectas', 'igv' => 'IGV ('.(float) $tasa.'%)'] as $k => $l)
                    @if ($totales[$k] > 0 || $k === 'igv')
                        <div class="flex justify-between"><span class="text-byt-grey">{{ $l }}</span><span>{{ $sim }} {{ number_format($totales[$k], 2) }}</span></div>
                    @endif
                @endforeach
                <div class="flex justify-between font-byt font-bold text-lg text-byt-navy border-t border-byt-line pt-2 mt-2"><span>Total</span><span>{{ $sim }} {{ number_format($totales['total'], 2) }}</span></div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 border-t border-byt-line pt-5">
            <button type="button" wire:click="emitir" wire:loading.attr="disabled" class="btn-byt">
                <span wire:loading.remove wire:target="emitir">Emitir {{ $esNota ? 'nota de crédito' : ($tipo_doc === '01' ? 'factura' : 'boleta') }}</span>
                <span wire:loading wire:target="emitir">Emitiendo…</span>
            </button>
            <span class="text-xs text-byt-grey">Se usa 1 comprobante de tu plan, aunque SUNAT lo rechace.</span>
        </div>
    </div>
    @endif
</div>
