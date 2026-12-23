<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Clientes</h1>
                <p class="text-sm text-byt-grey">Se guardan solos al emitir; aquí puedes agregarlos o corregirlos.</p>
            </div>
            @if ($puedeEditar && $empresas->isNotEmpty() && $editando === null)
                <button type="button" wire:click="nuevo" class="btn-byt">Nuevo cliente</button>
            @endif
        </div>

        @if ($mensaje)<p class="mt-4 text-sm bg-slate-50 border border-slate-200 text-slate-700 rounded-xl p-3">{{ $mensaje }}</p>@endif

        @if ($empresas->isEmpty())
            <p class="mt-4 text-sm text-byt-grey">@if (auth()->user()->limitadoPorEmpresa()) No tienes empresas asignadas. @else Primero registra una empresa en <a href="{{ route('app.empresas') }}" class="underline text-byt-navy">Empresas</a>. @endif</p>
        @else
            <div class="grid sm:grid-cols-3 gap-3 mt-5">
                <select wire:model.live="empresa" class="byt-input" @if ($empresas->count() === 1) disabled @endif>
                    @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
                </select>
                <input wire:model.live.debounce.400ms="buscar" class="byt-input sm:col-span-2" placeholder="Buscar por RUC/DNI o nombre">
            </div>
        @endif
    </div>

    @if ($editando !== null)
        <form wire:submit="guardar" class="bg-white rounded-2xl border border-byt-line p-6 space-y-4">
            <h2 class="font-semibold text-byt-navy">{{ $editando ? 'Editar cliente' : 'Nuevo cliente' }}</h2>
            <div class="grid sm:grid-cols-[180px_1fr] gap-4">
                <div><label class="byt-label">Documento</label>
                    <select wire:model.live="form.tipo_doc" class="byt-input">
                        @foreach (\App\Models\Cliente::TIPOS_DOC as $k => $l)@if ((string) $k !== '0')<option value="{{ $k }}">{{ $l }}</option>@endif @endforeach
                    </select></div>
                <div><label class="byt-label">Número</label>
                    <div class="flex gap-2">
                        <input wire:model="form.num_doc" class="byt-input" maxlength="15" autocomplete="off">
                        @if (in_array($form['tipo_doc'] ?? '', ['1', '6'], true))
                            <button type="button" wire:click="buscarDocumento" wire:loading.attr="disabled" class="btn-byt-outline whitespace-nowrap">
                                <span wire:loading.remove wire:target="buscarDocumento">Buscar</span><span wire:loading wire:target="buscarDocumento">Buscando…</span></button>
                        @endif
                    </div>
                    @error('form.num_doc')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </div>
            <div><label class="byt-label">Nombre o razón social</label><input wire:model="form.nombre" class="byt-input" maxlength="250">
                @error('form.nombre')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            <div><label class="byt-label">Dirección (opcional)</label><input wire:model="form.direccion" class="byt-input" maxlength="250">
                @error('form.direccion')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="byt-label">Correo (opcional)</label><input wire:model="form.email" type="email" class="byt-input" maxlength="150">
                    @error('form.email')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label">Celular (opcional)</label><input wire:model="form.telefono" type="tel" inputmode="tel" class="byt-input" maxlength="20" placeholder="987 654 321">
                    @error('form.telefono')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </div>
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
                    <tr><th class="py-3 px-4">Cliente</th><th class="pr-3">Documento</th><th class="pr-3">Contacto</th><th class="pr-3 text-right">Comprobantes</th><th class="pr-4"></th></tr>
                </thead>
                <tbody>
                    @forelse ($clientes as $c)
                        <tr wire:key="cli-{{ $c->id }}" class="border-b border-byt-line/60 align-top">
                            <td class="py-3 px-4"><p class="font-semibold text-byt-navy">{{ $c->nombre }}</p>
                                @if ($c->direccion)<p class="text-xs text-byt-grey">{{ $c->direccion }}</p>@endif</td>
                            <td class="py-3 pr-3 whitespace-nowrap">{{ \App\Models\Cliente::TIPOS_DOC[$c->tipo_doc] ?? $c->tipo_doc }} {{ $c->num_doc }}</td>
                            <td class="py-3 pr-3 text-xs text-byt-grey">
                                @if ($c->email)<p>{{ $c->email }}</p>@endif
                                @if ($c->telefono)<p>{{ \App\Services\WhatsApp\Telefono::mostrar($c->telefono) }}</p>@endif
                            </td>
                            <td class="py-3 pr-3 text-right">{{ $c->comprobantes_count }}</td>
                            <td class="py-3 pr-4 text-right whitespace-nowrap space-x-2">
                                @if ($puedeEditar)
                                    <button type="button" wire:click="editar({{ $c->id }})" class="text-byt-navy font-semibold">Editar</button>
                                    <button type="button" wire:click="eliminar({{ $c->id }})" wire:confirm="¿Eliminar a {{ $c->nombre }}? Sus comprobantes no cambian." class="text-red-700">Eliminar</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-byt-grey">
                            {{ trim($buscar) !== '' ? 'Ningún cliente coincide con la búsqueda.' : 'Aún no hay clientes. Se agregan solos al emitir comprobantes.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $clientes->links() }}
    @endif
</div>
