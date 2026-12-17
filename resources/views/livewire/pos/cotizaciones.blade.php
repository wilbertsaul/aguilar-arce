<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.pos', ['empresa' => $empresaActual?->id]) }}" class="text-sm text-byt-navy underline">← Volver al punto de venta</a>
        <div class="flex flex-wrap items-end justify-between gap-3 mt-2">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Cotizaciones</h1>
                <p class="text-sm text-byt-grey">Se crean desde el punto de venta con «Guardar como cotización». No reservan stock.</p>
            </div>
            <div class="flex gap-2">
                @if ($empresas->count() > 1)
                    <select wire:model.live="empresa" class="byt-input !py-1.5 text-sm max-w-xs" aria-label="Empresa">
                        @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
                    </select>
                @endif
                <input type="search" wire:model.live.debounce.400ms="buscar" placeholder="Cliente, documento o número" class="byt-input !py-1.5 text-sm" aria-label="Buscar">
            </div>
        </div>
    </div>

    @if ($mensaje)
        <div role="status" class="rounded-xl px-4 py-3 text-sm {{ $error ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800' }}">{{ $mensaje }}</div>
    @endif

    @if ($cotizaciones->isEmpty())
        <p class="text-sm text-byt-grey px-2">Aún no hay cotizaciones.</p>
    @else
        <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
            <table class="w-full text-sm min-w-[820px]">
                <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                    <tr><th class="py-3 px-4">Número</th><th class="pr-3">Cliente</th><th class="pr-3">Vence</th><th class="pr-3 text-right">Total</th><th class="pr-3">Estado</th><th class="pr-4 text-right">Acciones</th></tr>
                </thead>
                <tbody>
                    @foreach ($cotizaciones as $c)
                        <tr wire:key="c-{{ $c->id }}" class="border-b border-byt-line/60 align-top">
                            <td class="py-3 px-4"><p class="font-semibold text-byt-navy">{{ $c->numeroInterno() }}</p>
                                <p class="text-xs text-byt-grey">{{ $c->created_at->format('d/m/Y H:i') }} · {{ $c->user->name }} · {{ $c->items->count() }} línea(s)</p></td>
                            <td class="py-3 pr-3">{{ $c->cli_nombre }}@if ($c->cli_tipo_doc !== '0')<p class="text-xs text-byt-grey">{{ $c->cli_num_doc }}</p>@endif</td>
                            <td class="py-3 pr-3 whitespace-nowrap">{{ $c->vence->format('d/m/Y') }}</td>
                            <td class="py-3 pr-3 text-right whitespace-nowrap">S/ {{ number_format($c->total, 2) }}</td>
                            <td class="py-3 pr-3"><span class="text-xs font-semibold rounded-full px-2 py-0.5 {{ match ($c->estadoNombre()) { 'Vigente' => 'bg-green-100 text-green-800', 'Vendida' => 'bg-blue-100 text-blue-800', default => 'bg-slate-100 text-slate-700' } }}">{{ $c->estadoNombre() }}</span></td>
                            <td class="py-3 pr-4 text-right space-x-2 whitespace-nowrap">
                                <a href="{{ route('app.pos.cotizacion.pdf', $c) }}" target="_blank" class="text-xs font-semibold text-byt-navy hover:underline">PDF</a>
                                @if ($puedeWhatsapp && $c->estado !== 'anulada')
                                    <button type="button" wire:click="abrirEnvio({{ $c->id }})" class="text-xs font-semibold text-byt-navy hover:underline">WhatsApp</button>
                                @endif
                                @if ($c->convertible())
                                    <a href="{{ route('app.pos', ['empresa' => $empresaActual->id, 'cotizacion' => $c->id]) }}" class="text-xs font-semibold text-green-800 hover:underline">Vender</a>
                                    <button type="button" wire:click="anular({{ $c->id }})" wire:confirm="¿Anular la cotización {{ $c->numeroInterno() }}?" class="text-xs font-semibold text-red-700 hover:underline">Anular</button>
                                @endif
                            </td>
                        </tr>
                        @if ($enviando === $c->id)
                            <tr wire:key="env-{{ $c->id }}" class="bg-byt-mist/50"><td colspan="6" class="px-4 py-3">
                                <form wire:submit="enviar" class="flex flex-wrap items-center gap-2">
                                    <label for="tel-{{ $c->id }}" class="text-sm">Celular</label>
                                    <input id="tel-{{ $c->id }}" type="tel" wire:model="telefono" class="byt-input !py-1.5 text-sm w-44" placeholder="9XXXXXXXX">
                                    <button class="btn-byt !py-1.5 text-sm">Enviar PDF</button>
                                    <button type="button" wire:click="$set('enviando', null)" class="text-sm underline">Cancelar</button>
                                </form>
                            </td></tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $cotizaciones->links() }}
    @endif
</div>
