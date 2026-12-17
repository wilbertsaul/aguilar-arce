<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Productos</h1>
                <p class="text-sm text-byt-grey">Productos y servicios que vendes. Al emitir, los eliges y se llenan el precio y el IGV.</p>
            </div>
            @if ($puedeEditar && $empresas->isNotEmpty() && $editando === null)
                <button type="button" wire:click="nuevo" class="btn-byt">Nuevo producto</button>
            @endif
        </div>

        @if ($mensaje)<p class="mt-4 text-sm bg-slate-50 border border-slate-200 text-slate-700 rounded-xl p-3">{{ $mensaje }}</p>@endif

        @if ($empresas->isEmpty())
            <p class="mt-4 text-sm text-byt-grey">@if (auth()->user()->limitadoPorEmpresa()) No tienes empresas asignadas. @else Primero registra una empresa en <a href="{{ route('app.empresas') }}" class="underline text-byt-navy">Empresas</a>. @endif</p>
        @else
            <div class="grid sm:grid-cols-4 gap-3 mt-5 items-center">
                <select wire:model.live="empresa" class="byt-input" @if ($empresas->count() === 1) disabled @endif>
                    @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
                </select>
                <input wire:model.live.debounce.400ms="buscar" class="byt-input sm:col-span-2" placeholder="Buscar por código o descripción">
                <label class="flex items-center gap-2 text-sm text-byt-navy"><input type="checkbox" wire:model.live="inactivos" class="h-4 w-4 accent-byt-navy">Ver desactivados</label>
            </div>
        @endif
    </div>

    @if ($editando !== null)
        <form wire:submit="guardar" class="bg-white rounded-2xl border border-byt-line p-6 space-y-4">
            <h2 class="font-semibold text-byt-navy">{{ $editando ? 'Editar producto' : 'Nuevo producto' }}</h2>
            <div class="grid sm:grid-cols-[180px_1fr] gap-4">
                <div><label class="byt-label">Código (opcional)</label><input wire:model="form.codigo" class="byt-input" maxlength="30" autocomplete="off">
                    @error('form.codigo')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label">Descripción</label><input wire:model="form.descripcion" class="byt-input" maxlength="500">
                    @error('form.descripcion')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </div>
            <div class="grid sm:grid-cols-4 gap-4">
                <div><label class="byt-label">Unidad</label>
                    <select wire:model="form.unidad" class="byt-input">
                        @foreach (\App\Models\ComprobanteItem::UNIDADES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select></div>
                <div><label class="byt-label">Moneda</label>
                    <select wire:model="form.moneda" class="byt-input"><option value="PEN">Soles</option><option value="USD">Dólares</option></select></div>
                <div><label class="byt-label">Precio con IGV</label><input wire:model="form.precio" type="number" step="0.0001" min="0" class="byt-input">
                    @error('form.precio')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label">Afectación</label>
                    <select wire:model="form.afectacion" class="byt-input">
                        @foreach (\App\Models\ComprobanteItem::AFECTACIONES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select></div>
            </div>
            <details class="rounded-xl border border-byt-line p-4" @if ($conPos) open @endif>
                <summary class="text-sm font-semibold text-byt-navy cursor-pointer">Punto de venta y stock</summary>
                <div class="grid sm:grid-cols-3 gap-4 mt-3">
                    <div><label class="byt-label">Código de barras</label><input wire:model="form.codigo_barras" class="byt-input" maxlength="30" autocomplete="off" inputmode="numeric">
                        @error('form.codigo_barras')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                    <div><label class="byt-label">Costo unitario (opcional)</label><input wire:model="form.costo" type="number" step="0.0001" min="0" class="byt-input">
                        @error('form.costo')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                    <label class="flex items-center gap-2 text-sm text-byt-navy self-end pb-2"><input type="checkbox" wire:model.live="form.controla_stock" class="h-4 w-4 accent-byt-navy">Controlar stock</label>
                    @if ($form['controla_stock'] ?? false)
                        @if (! $editando)
                            <div><label class="byt-label">Stock inicial</label><input wire:model="form.stock_inicial" type="number" step="0.001" min="0" class="byt-input">
                                @error('form.stock_inicial')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                        @endif
                        <div><label class="byt-label">Avisar cuando queden</label><input wire:model="form.stock_minimo" type="number" step="0.001" min="0" class="byt-input"></div>
                    @endif
                    <label class="flex items-center gap-2 text-sm text-byt-navy self-end pb-2"><input type="checkbox" wire:model="form.boton_rapido" class="h-4 w-4 accent-byt-navy">Botón rápido en el punto de venta</label>
                </div>
                <div class="grid sm:grid-cols-4 gap-4 mt-4">
                    <div><label class="byt-label">Marca</label><input wire:model="form.marca" class="byt-input" maxlength="60"></div>
                    <div><label class="byt-label">Modelo</label><input wire:model="form.modelo" class="byt-input" maxlength="60"></div>
                    <div><label class="byt-label">Medida</label><input wire:model="form.medida" class="byt-input" maxlength="40" placeholder='1/2", 3 m…'></div>
                    <div><label class="byt-label">Ubicación</label><input wire:model="form.ubicacion" class="byt-input" maxlength="40" placeholder="Pasillo 3, estante B"></div>
                </div>
                <p class="text-xs text-byt-grey mt-2">Kilogramo, litro, metro, galón y metro cuadrado se venden con decimales. El stock de un producto ya creado se cambia con "Ajustar stock" o con un ingreso en Almacén.</p>

                <div class="mt-4 space-y-2">
                    <p class="text-sm font-semibold text-byt-navy">Presentaciones <span class="font-normal text-byt-grey">(p. ej. caja × 100; el stock se lleva en la unidad base)</span></p>
                    @foreach ($form['presentaciones'] ?? [] as $i => $r)
                        <div class="grid grid-cols-2 sm:grid-cols-[1.4fr_1fr_.8fr_1.2fr_.9fr_auto] gap-2 items-start" wire:key="pres-{{ $i }}">
                            <input wire:model="form.presentaciones.{{ $i }}.nombre" class="byt-input !py-1.5 text-sm" maxlength="40" placeholder="Nombre (Caja x 100)" aria-label="Nombre de la presentación">
                            <select wire:model="form.presentaciones.{{ $i }}.unidad" class="byt-input !py-1.5 text-sm" aria-label="Unidad SUNAT">
                                @foreach (\App\Models\ComprobanteItem::UNIDADES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                            </select>
                            <input wire:model="form.presentaciones.{{ $i }}.factor" type="number" step="0.0001" min="0" class="byt-input !py-1.5 text-sm" placeholder="Contiene" aria-label="Unidades base que contiene">
                            <input wire:model="form.presentaciones.{{ $i }}.codigo_barras" class="byt-input !py-1.5 text-sm" maxlength="30" placeholder="Código de barras" aria-label="Código de barras de la presentación">
                            <input wire:model="form.presentaciones.{{ $i }}.precio" type="number" step="0.0001" min="0" class="byt-input !py-1.5 text-sm" placeholder="Precio" aria-label="Precio de la presentación">
                            <button type="button" wire:click="quitarFila('presentaciones', {{ $i }})" class="text-red-700 text-sm px-2 py-1.5" aria-label="Quitar presentación">✕</button>
                            @foreach (['nombre', 'factor', 'codigo_barras', 'precio'] as $c)@error("form.presentaciones.$i.$c")<p class="text-xs text-red-600 col-span-full">{{ $message }}</p>@enderror @endforeach
                        </div>
                    @endforeach
                    <button type="button" wire:click="agregarPresentacion" class="text-sm underline text-byt-navy">+ Agregar presentación</button>
                </div>

                <div class="mt-4 space-y-2">
                    <p class="text-sm font-semibold text-byt-navy">Precio por mayor <span class="font-normal text-byt-grey">(precio unitario desde cierta cantidad)</span></p>
                    @foreach ($form['mayor'] ?? [] as $i => $m)
                        <div class="flex flex-wrap gap-2 items-center" wire:key="may-{{ $i }}">
                            <span class="text-sm">Desde</span>
                            <input wire:model="form.mayor.{{ $i }}.desde" type="number" step="0.0001" min="0" class="byt-input !py-1.5 text-sm w-28" aria-label="Desde cantidad">
                            <span class="text-sm">a</span>
                            <input wire:model="form.mayor.{{ $i }}.precio" type="number" step="0.0001" min="0" class="byt-input !py-1.5 text-sm w-28" aria-label="Precio unitario por mayor">
                            <span class="text-sm">c/u</span>
                            <button type="button" wire:click="quitarFila('mayor', {{ $i }})" class="text-red-700 text-sm px-2" aria-label="Quitar precio por mayor">✕</button>
                            @foreach (['desde', 'precio'] as $c)@error("form.mayor.$i.$c")<p class="text-xs text-red-600 w-full">{{ $message }}</p>@enderror @endforeach
                        </div>
                    @endforeach
                    <button type="button" wire:click="agregarMayor" class="text-sm underline text-byt-navy">+ Agregar precio por mayor</button>
                </div>
            </details>
            <div class="flex gap-2">
                <button type="submit" class="btn-byt">Guardar</button>
                <button type="button" wire:click="cerrar" class="btn-byt-outline">Cancelar</button>
            </div>
        </form>
    @endif

    @if ($empresas->isNotEmpty())
        <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
            <table class="w-full text-sm min-w-[640px]">
                <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                    <tr><th class="py-3 px-4">Producto</th><th class="pr-3">Stock</th><th class="pr-3">Unidad</th><th class="pr-3">Afectación</th><th class="pr-3 text-right">Precio c/IGV</th><th class="pr-4"></th></tr>
                </thead>
                <tbody>
                    @forelse ($productos as $p)
                        <tr wire:key="prod-{{ $p->id }}" class="border-b border-byt-line/60 align-top">
                            <td class="py-3 px-4"><p class="font-semibold text-byt-navy">{{ $p->descripcion }}</p>
                                @if ($p->codigo || $p->codigo_barras)<p class="text-xs text-byt-grey">{{ collect([$p->codigo, $p->codigo_barras])->filter()->join(' · ') }}</p>@endif</td>
                            <td class="py-3 pr-3 whitespace-nowrap">
                                @if ($p->controla_stock)
                                    <span class="{{ $p->stockBajo() ? 'text-red-700 font-semibold' : '' }}">{{ \App\Services\Pos\StockService::formato($p->stock) }}</span>
                                    @if ($p->stockBajo())<p class="text-[11px] text-red-700">Stock bajo</p>@endif
                                    @if ($ajustando === $p->id)
                                        <div class="mt-2 space-y-1 min-w-[180px]">
                                            <input wire:model="ajuste.contado" type="number" step="0.001" min="0" class="byt-input !py-1 text-sm" placeholder="Stock contado">
                                            <input wire:model="ajuste.motivo" maxlength="150" class="byt-input !py-1 text-sm" placeholder="Motivo (inventario, merma…)">
                                            @error('ajuste.contado')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                                            @error('ajuste.motivo')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                                            <button type="button" wire:click="ajustar({{ $p->id }})" class="text-xs font-semibold text-byt-navy underline">Guardar ajuste</button>
                                            <button type="button" wire:click="$set('ajustando', null)" class="text-xs underline ml-2">Cancelar</button>
                                        </div>
                                    @elseif ($puedeEditar)
                                        <button type="button" wire:click="$set('ajustando', {{ $p->id }})" class="block text-xs underline text-byt-navy">Ajustar stock</button>
                                    @endif
                                @else
                                    <span class="text-byt-grey">—</span>
                                @endif
                            </td>
                            <td class="py-3 pr-3">{{ \App\Models\ComprobanteItem::UNIDADES[$p->unidad] ?? $p->unidad }}</td>
                            <td class="py-3 pr-3">{{ \App\Models\ComprobanteItem::AFECTACIONES[$p->afectacion] ?? $p->afectacion }}</td>
                            <td class="py-3 pr-3 text-right whitespace-nowrap">{{ $p->simboloMoneda() }} {{ number_format($p->precio, 2) }}</td>
                            <td class="py-3 pr-4 text-right whitespace-nowrap space-x-2">
                                @if ($puedeEditar)
                                    <button type="button" wire:click="editar({{ $p->id }})" class="text-byt-navy font-semibold">Editar</button>
                                    <button type="button" wire:click="alternar({{ $p->id }})" class="text-byt-grey hover:text-byt-navy">{{ $p->activo ? 'Desactivar' : 'Activar' }}</button>
                                    <button type="button" wire:click="eliminar({{ $p->id }})" wire:confirm="¿Eliminar {{ $p->descripcion }}?" class="text-red-700">Eliminar</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-byt-grey">
                            @if (trim($buscar) !== '') Ningún producto coincide con la búsqueda.
                            @elseif ($inactivos) No hay productos desactivados.
                            @else Aún no hay productos. @if ($puedeEditar)<button type="button" wire:click="nuevo" class="underline text-byt-navy">Agrega el primero</button>.@endif
                            @endif
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $productos->links() }}
    @endif
</div>
