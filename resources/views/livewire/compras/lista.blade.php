@php
    $colores = ['ok' => 'bg-green-100 text-green-800', 'pendiente' => 'bg-blue-100 text-blue-800', 'listado' => 'bg-slate-100 text-slate-700',
        'error' => 'bg-red-100 text-red-700', 'sin_credito' => 'bg-amber-100 text-amber-800'];
    $descargados = (int) ($conteo['ok'] ?? 0);
    $porDescargar = collect(\App\Models\LoteItem::DESCARGABLES)->sum(fn ($e) => (int) ($conteo[$e] ?? 0));
@endphp
<div class="space-y-6" @if ($listando || $enCola) wire:poll.5s @endif>
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Compras</h1>
                <p class="text-sm text-byt-grey">Comprobantes que te emitieron tus proveedores, según la propuesta del Registro de Compras (SIRE) de SUNAT.</p>
                <a href="{{ route('app.compras.ssco') }}" class="text-sm text-byt-navy underline">Buscar en la lista SSCO</a>
            </div>
            @if ($empresas->isNotEmpty())
                <p class="text-sm text-byt-grey text-right">Descargas disponibles este mes<br><span class="font-semibold text-byt-navy text-lg">{{ number_format($cupo) }}</span></p>
            @endif
        </div>

        @if ($mensaje)
            <p class="mt-4 text-sm rounded-xl p-3 border {{ $error ? 'bg-red-50 border-red-200 text-red-700' : 'bg-slate-50 border-slate-200 text-slate-700' }}">{{ $mensaje }}</p>
        @endif

        @if ($empresas->isEmpty())
            <p class="mt-4 text-sm text-byt-grey">@if (auth()->user()->limitadoPorEmpresa()) No tienes empresas asignadas. @else Primero registra una empresa en <a href="{{ route('app.empresas') }}" class="underline text-byt-navy">Empresas</a>. @endif</p>
        @else
            <div class="grid sm:grid-cols-[1fr_200px_auto] gap-3 mt-5 items-end">
                <div><label class="byt-label">Empresa</label>
                    <select wire:model.live="empresa" class="byt-input" @if ($empresas->count() === 1) disabled @endif>
                        @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }} · {{ $e->ruc }}</option>@endforeach
                    </select></div>
                <div><label class="byt-label">Periodo</label>
                    <input type="month" wire:model.live="periodo" min="2023-01" max="{{ now()->format('Y-m') }}" class="byt-input"></div>
                @if ($puedeEditar)
                    <button type="button" wire:click="listar" wire:loading.attr="disabled" @disabled($listando || $noDisponible || ! $nombrePeriodo) class="btn-byt whitespace-nowrap">
                        <span wire:loading.remove wire:target="listar">{{ $lote ? 'Actualizar desde SIRE' : 'Consultar SIRE' }}</span>
                        <span wire:loading wire:target="listar">Enviando…</span>
                    </button>
                @endif
            </div>

            @if ($noDisponible)
                <p class="mt-4 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">{{ $noDisponible }}
                    @if ($empresaActual && $puedeConfigurar) <a href="{{ route('app.empresas.configurar', $empresaActual) }}" class="underline font-semibold">Configurar empresa</a>@endif</p>
            @elseif (! $nombrePeriodo)
                <p class="mt-4 text-sm text-red-600">Elige un periodo entre enero de 2023 y el mes actual.</p>
            @endif
        @endif
    </div>

    @if ($empresas->isNotEmpty() && $nombrePeriodo)
        <div class="bg-white rounded-2xl border border-byt-line p-6">
            @if ($listando)
                <p class="text-sm text-byt-navy flex items-center gap-2"><span class="material-symbols-outlined animate-spin text-base">progress_activity</span>
                    Consultando {{ $nombrePeriodo }} en SIRE…</p>
            @elseif (! $lote)
                <p class="text-sm text-byt-grey">Aún no consultaste {{ $nombrePeriodo }}. Consultar SIRE es gratis: solo se descuenta de tu plan cada comprobante que descargues.</p>
            @elseif ($lote->estado === 'error')
                <p class="text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">No se pudo consultar SIRE: {{ $lote->error }}</p>
            @endif

            @if ($lote && $lote->total_items > 0)
                <div class="flex flex-wrap items-center justify-between gap-3 @if ($listando || $lote->estado === 'error') mt-4 @endif">
                    <p class="text-sm text-byt-grey">
                        <span class="font-semibold text-byt-navy">{{ $nombrePeriodo }}</span> ·
                        {{ $lote->total_items }} comprobante{{ $lote->total_items === 1 ? '' : 's' }} ·
                        {{ $descargados }} descargado{{ $descargados === 1 ? '' : 's' }}
                        @if ($enCola) · <span class="text-blue-700">{{ $enCola }} en cola</span>@endif
                        @if ($lote->finalizado_at) · <span class="text-xs">SIRE consultado {{ $lote->finalizado_at->format('d/m/Y H:i') }}</span>@endif
                    </p>
                    <div class="flex flex-wrap gap-2">
                        @if ($puedeEditar && $porDescargar > 0 && ! $noDisponible)
                            @if ($permiteLote)
                                <button type="button" wire:click="descargarTodo" wire:loading.attr="disabled" class="btn-byt-outline text-sm"
                                    wire:confirm="Se descargarán {{ $porDescargar }} comprobantes. Cada uno que se traiga de SUNAT usa una descarga de tu plan.">
                                    Descargar todo ({{ $porDescargar }})</button>
                            @elseif (! auth()->user()->limitadoPorEmpresa())
                                <a href="{{ route('app.plan') }}" class="text-xs text-byt-grey underline self-center">Descargar todo el periodo: desde el plan Intermedio</a>
                            @endif
                        @endif
                        @if ($descargados > 0)
                            <a href="{{ route('app.compras.zip', $lote) }}" class="btn-byt-outline text-sm">ZIP ({{ $descargados }})</a>
                        @endif
                        <a href="{{ route('app.compras.excel', $lote) }}" class="btn-byt-outline text-sm">Excel</a>
                    </div>
                </div>

                @if ($sscoEnPeriodo > 0)
                    <p class="mt-4 text-sm bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3">
                        {{ $sscoEnPeriodo }} {{ $sscoEnPeriodo === 1 ? 'comprobante es de un proveedor que figura' : 'comprobantes son de proveedores que figuran' }} en la lista de sujetos sin capacidad operativa (SSCO) de SUNAT.
                        Revísalo con tu contador antes de usarlos como crédito fiscal o gasto.
                        <a href="{{ route('app.compras.ssco') }}" class="underline font-semibold">Qué es la lista SSCO</a></p>
                @endif
                @if ($sscoEstado['desactualizada'])
                    <p class="mt-3 text-xs text-byt-grey">{{ $sscoEstado['texto'] }}</p>
                @endif

                <div class="grid sm:grid-cols-[1fr_1fr_auto] gap-3 mt-4 items-center">
                    <input wire:model.live.debounce.400ms="buscar" class="byt-input" placeholder="Buscar por RUC, proveedor o número">
                    <select wire:model.live="estado" class="byt-input">
                        <option value="">Todos los estados</option>
                        @foreach (\App\Livewire\Compras\Lista::ESTADOS as $k => $l)<option value="{{ $k }}">{{ $l }} ({{ (int) ($conteo[$k] ?? 0) }})</option>@endforeach
                    </select>
                    <label class="flex items-center gap-2 text-sm text-byt-navy whitespace-nowrap"><input type="checkbox" wire:model.live="soloSsco" class="h-4 w-4 accent-byt-navy">Solo SSCO</label>
                </div>

                @if ($puedeEditar && $fallidos > 0 && $permiteLote && ! $noDisponible)
                    <div class="mt-3 text-sm flex flex-wrap items-center gap-3">
                        <span class="text-red-700">{{ $fallidos }} con error.</span>
                        <button type="button" wire:click="reintentarFallidos" wire:loading.attr="disabled" class="underline font-semibold text-byt-navy">Reintentar los fallidos</button>
                    </div>
                @endif

                @if ($elegidos > 0)
                    <div class="mt-4 rounded-xl border border-byt-navy/30 bg-byt-mist p-3 text-sm flex flex-wrap items-center justify-between gap-3">
                        <p><strong class="text-byt-navy">{{ $elegidos }} {{ $elegidos === 1 ? 'elegido' : 'elegidos' }}</strong>
                            @if (! $todoElFiltro && $totalFiltro > $elegidos)
                                · <button type="button" wire:click="elegirTodoElFiltro" class="underline">Elegir los {{ $totalFiltro }} del filtro</button>
                            @endif
                            · <button type="button" wire:click="limpiarSeleccion" class="underline">Quitar selección</button></p>
                        <div class="flex flex-wrap gap-2">
                            @if ($puedeEditar && $permiteLote && ! $noDisponible)
                                <button type="button" wire:click="prepararDescarga" class="btn-byt !py-2 text-sm">Descargar seleccionados</button>
                            @endif
                            <button type="button" wire:click="zipSeleccion" class="btn-byt-outline !py-2 text-sm">ZIP de los seleccionados</button>
                        </div>
                    </div>
                    @if (! $permiteLote && $puedeEditar)
                        <p class="text-xs text-byt-grey mt-2">Descargar varios a la vez está disponible desde el plan Intermedio. Con tu plan, descárgalos uno por uno.</p>
                    @endif
                @endif

                @if ($resumen)
                    @php $alcanza = $resumen['cupo'] >= $resumen['pedir']; @endphp
                    <div class="mt-3 rounded-xl border p-4 text-sm {{ $alcanza ? 'border-byt-line bg-white' : 'border-amber-200 bg-amber-50 text-amber-900' }}">
                        <p>Se pedirán a SUNAT <strong>{{ $resumen['pedir'] }}</strong> comprobante{{ $resumen['pedir'] === 1 ? '' : 's' }}.
                            @if ($resumen['listos']) {{ $resumen['listos'] }} ya {{ $resumen['listos'] === 1 ? 'está descargado o en cola' : 'están descargados o en cola' }} y no se vuelven a pedir. @endif
                            Usarán hasta {{ $resumen['pedir'] }} de tus {{ number_format($resumen['cupo']) }} descargas disponibles (los que ya se habían descargado antes no gastan).</p>
                        @unless ($alcanza)
                            <p class="mt-1 font-semibold">Tus descargas no alcanzan para todos.</p>
                        @endunless
                        <div class="flex flex-wrap gap-2 mt-3">
                            @if ($alcanza)
                                <button type="button" wire:click="confirmarDescarga" wire:loading.attr="disabled" class="btn-byt !py-2 text-sm">Descargar {{ $resumen['pedir'] }}</button>
                            @elseif ($resumen['cupo'] > 0)
                                <button type="button" wire:click="confirmarDescarga({{ $resumen['cupo'] }})" wire:loading.attr="disabled" class="btn-byt !py-2 text-sm">Descargar solo {{ $resumen['cupo'] }}</button>
                            @endif
                            <button type="button" wire:click="$set('resumen', null)" class="btn-byt-outline !py-2 text-sm">Cancelar</button>
                        </div>
                    </div>
                @endif
            @elseif ($lote && $lote->estado === 'listado')
                <p class="text-sm text-byt-grey">SIRE no tiene comprobantes de compra para {{ $nombrePeriodo }}.</p>
            @endif
        </div>

        @if ($items && $items->count())
            <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
                <table class="w-full text-sm min-w-[820px]">
                    <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                        <tr><th class="py-3 pl-4 w-8"><input type="checkbox" wire:click="alternarPagina" @checked($items->count() && $items->every(fn ($i) => in_array((string) $i->id, $seleccion, true)) || $todoElFiltro) aria-label="Elegir los de esta página" class="h-4 w-4 accent-byt-navy"></th><th class="py-3 px-4">Fecha</th><th class="pr-3">Proveedor</th><th class="pr-3">Comprobante</th><th class="pr-3 text-right">Total</th><th class="pr-3">Estado</th><th class="pr-4 text-right">Archivos</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $it)
                            <tr wire:key="it-{{ $it->id }}" class="border-b border-byt-line/60 align-top">
                                <td class="py-3 pl-4"><input type="checkbox" wire:model.live="seleccion" value="{{ $it->id }}" @if ($todoElFiltro) checked disabled @endif aria-label="Elegir {{ $it->numero() }}" class="h-4 w-4 accent-byt-navy"></td>
                                <td class="py-3 px-4 whitespace-nowrap">{{ $it->fecha_emision?->format('d/m/Y') }}</td>
                                <td class="py-3 pr-3"><p class="font-semibold text-byt-navy">{{ $it->razon_social_emisor ?: '—' }}</p>
                                    <p class="text-xs text-byt-grey">RUC {{ $it->ruc_emisor }}</p>
                                    @if ($ssco->has($it->ruc_emisor))<p class="mt-1 inline-flex items-center gap-1 text-[11px] font-semibold rounded-full px-2 py-0.5 bg-amber-100 text-amber-900" title="Revísalo con tu contador"><span class="material-symbols-outlined text-[14px]" aria-hidden="true">warning</span>Figura en la lista SSCO</p>@endif</td>
                                <td class="py-3 pr-3 whitespace-nowrap"><p>{{ $it->numero() }}</p><p class="text-xs text-byt-grey">{{ $tipos[$it->tipo_comprobante] ?? 'Tipo '.$it->tipo_comprobante }}</p></td>
                                <td class="py-3 pr-3 text-right whitespace-nowrap">@if ($it->total !== null){{ $it->moneda && $it->moneda !== 'PEN' ? $it->moneda.' ' : 'S/ ' }}{{ number_format((float) $it->total, 2) }}@endif</td>
                                <td class="py-3 pr-3">
                                    <span class="inline-block text-xs font-semibold rounded-full px-2 py-0.5 {{ $colores[$it->estado] ?? 'bg-slate-100 text-slate-700' }}">{{ \App\Livewire\Compras\Lista::ESTADOS[$it->estado] ?? $it->estado }}</span>
                                    @if ($it->estado === 'ok' && $it->origen === 'cache')<p class="text-[11px] text-byt-grey mt-1">Sin costo (ya descargado antes)</p>@endif
                                    @if (in_array($it->estado, ['error', 'sin_credito'], true) && $it->error)<p class="text-xs text-red-700 mt-1 max-w-xs">{{ $it->error }}</p>@endif
                                </td>
                                <td class="py-3 pr-4 text-right whitespace-nowrap">
                                    @if ($it->estado === 'ok')
                                        <div class="flex justify-end gap-3 text-xs font-semibold">
                                            @if (\Illuminate\Support\Facades\Storage::disk('local')->exists($it->archivo('pdf')))
                                                <a href="{{ route('app.compras.archivo', [$it, 'pdf']) }}" class="text-byt-navy hover:underline" target="_blank">PDF</a>
                                            @else
                                                <span class="text-byt-grey font-normal">PDF no disponible</span>
                                            @endif
                                            <a href="{{ route('app.compras.archivo', [$it, 'xml']) }}" class="text-byt-navy hover:underline">XML</a>
                                            <a href="{{ route('app.compras.archivo', [$it, 'cdr']) }}" class="text-byt-navy hover:underline">CDR</a>
                                        </div>
                                        @if ($puedeIngresar && in_array($it->tipo_comprobante, ['01', '03'], true))
                                            <p class="mt-1 text-xs">
                                                @if ($ingresadas->has($it->id))<span class="text-green-800">✓ Ingresada al almacén</span>
                                                @else<a href="{{ route('app.almacen', ['empresa' => $empresaActual->id, 'compra' => $it->id]) }}" class="font-semibold text-byt-navy hover:underline">Ingresar a almacén</a>@endif
                                            </p>
                                        @endif
                                    @elseif ($puedeEditar && in_array($it->estado, \App\Models\LoteItem::DESCARGABLES, true) && ! $noDisponible)
                                        <button type="button" wire:click="descargar({{ $it->id }})" wire:loading.attr="disabled" class="text-xs font-semibold text-byt-navy hover:underline">
                                            {{ $it->estado === 'listado' ? 'Descargar' : 'Reintentar' }}</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $items->links() }}
        @elseif ($items && ($buscar !== '' || $estado !== ''))
            <p class="text-sm text-byt-grey px-2">Ningún comprobante coincide con el filtro.</p>
        @endif
    @endif
</div>
