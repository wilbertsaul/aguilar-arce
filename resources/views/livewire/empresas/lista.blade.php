<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Empresas</h1>
                <p class="text-sm text-byt-grey">Cada empresa es un RUC que emite comprobantes con su certificado y su clave SOL.</p>
            </div>
            @if ($esDueno && ! $bloqueo && ! $mostrarFormulario)
                <button type="button" wire:click="abrir" class="btn-byt">Agregar empresa</button>
            @endif
        </div>
        @if ($bloqueo && $esDueno)
            <p class="mt-4 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">{{ $bloqueo }}
                <a href="{{ route('app.plan') }}" class="underline">Ver planes</a></p>
        @endif

        @if ($mostrarFormulario)
            <div class="mt-6 border-t border-byt-line pt-6 space-y-4 max-w-xl">
                <div>
                    <label class="byt-label" for="ruc">RUC</label>
                    <div class="flex gap-2">
                        <input id="ruc" wire:model.live.debounce.400ms="ruc" class="byt-input" inputmode="numeric" maxlength="11" placeholder="20xxxxxxxxx">
                        <button type="button" wire:click="consultar" wire:loading.attr="disabled" class="btn-byt-outline whitespace-nowrap">
                            <span wire:loading.remove wire:target="consultar">Consultar SUNAT</span>
                            <span wire:loading wire:target="consultar">Consultando…</span>
                        </button>
                    </div>
                    @error('ruc') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    <p class="text-xs text-byt-grey mt-1">La consulta usa 1 de tus consultas DNI/RUC del mes (gratis si el RUC ya fue consultado).</p>
                </div>

                @if ($mensaje)
                    <p class="text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">{{ $mensaje }}</p>
                @endif

                @if ($padron)
                    <div class="text-sm bg-byt-mist rounded-xl p-3 space-y-1">
                        <p><strong>Estado:</strong> {{ $padron['estado'] ?? '—' }} · <strong>Condición:</strong> {{ $padron['condicion'] ?? '—' }}</p>
                        <p><strong>Domicilio:</strong> {{ $padron['direccion'] ?? '—' }}</p>
                    </div>
                @endif

                <div>
                    <label class="byt-label" for="razon_social">Razón social</label>
                    <input id="razon_social" wire:model="razon_social" class="byt-input" maxlength="200">
                    @error('razon_social') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="byt-label" for="nombre_comercial">Nombre comercial <span class="font-normal text-byt-grey">(opcional)</span></label>
                    <input id="nombre_comercial" wire:model="nombre_comercial" class="byt-input" maxlength="150">
                </div>
                <div class="flex gap-2">
                    <button type="button" wire:click="crear" wire:loading.attr="disabled" class="btn-byt">Crear y configurar</button>
                    <button type="button" wire:click="$set('mostrarFormulario', false)" class="btn-byt-outline">Cancelar</button>
                </div>
            </div>
        @endif
    </div>

    @forelse ($empresas as $e)
        @php $pasos = $e->pasos(); $hechos = count(array_filter($pasos)); @endphp
        <a wire:key="empresa-{{ $e->id }}" href="{{ route('app.empresas.configurar', $e) }}"
           class="block bg-white rounded-2xl border border-byt-line p-5 hover:border-byt-navy transition-colors">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-semibold text-byt-navy">{{ $e->razon_social }}</p>
                    <p class="text-sm text-byt-grey">RUC {{ $e->ruc }}@if ($e->nombre_comercial) · {{ $e->nombre_comercial }}@endif</p>
                </div>
                <div class="flex items-center gap-2 text-xs font-semibold">
                    <span class="px-2.5 py-1 rounded-full {{ $e->produccion ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' }}">{{ $e->produccion ? 'Producción' : 'Beta' }}</span>
                    @if ($e->listaParaEmitir())
                        <span class="px-2.5 py-1 rounded-full bg-teal-100 text-teal-800">Lista para emitir</span>
                    @else
                        <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800">Configuración {{ $hechos }}/{{ count($pasos) }}</span>
                    @endif
                </div>
            </div>
        </a>
    @empty
        <p class="text-sm text-byt-grey">Aún no tienes empresas.</p>
    @endforelse
</div>
