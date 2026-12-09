@php
    $colores = ['aceptado' => 'bg-green-100 text-green-800', 'observado' => 'bg-teal-100 text-teal-800', 'pendiente' => 'bg-slate-100 text-slate-700',
        'enviado' => 'bg-blue-100 text-blue-800', 'rechazado' => 'bg-red-100 text-red-700', 'error' => 'bg-amber-100 text-amber-800', 'anulado' => 'bg-slate-200 text-slate-600'];
@endphp
<div class="space-y-6" @if ($enCurso) wire:poll.5s @endif>
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Ventas</h1>
                <p class="text-sm text-byt-grey">Comprobantes emitidos y su estado en SUNAT.</p>
            </div>
            @if ($puedeEmitir)
                <a href="{{ route('app.ventas.nueva', array_filter(['empresa' => $empresa])) }}" class="btn-byt">Emitir comprobante</a>
            @endif
        </div>

        @if ($mensaje)<p class="mt-4 text-sm bg-slate-50 border border-slate-200 text-slate-700 rounded-xl p-3">{{ $mensaje }}</p>@endif

        <div class="grid sm:grid-cols-4 gap-3 mt-5">
            <select wire:model.live="empresa" class="byt-input">
                <option value="">Todas las empresas</option>
                @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
            </select>
            <select wire:model.live="tipo" class="byt-input">
                <option value="">Todos los tipos</option>
                @foreach (\App\Models\Comprobante::TIPOS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
            <select wire:model.live="estado" class="byt-input">
                <option value="">Todos los estados</option>
                @foreach (\App\Models\Comprobante::ESTADOS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
            <input wire:model.live.debounce.400ms="buscar" class="byt-input" placeholder="Serie-número, RUC/DNI o cliente">
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
        <table class="w-full text-sm min-w-[720px]">
            <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                <tr><th class="py-3 px-4">Fecha</th><th class="pr-3">Comprobante</th><th class="pr-3">Cliente</th><th class="pr-3 text-right">Total</th><th class="pr-3">SUNAT</th><th class="pr-4 text-right">Archivos</th></tr>
            </thead>
            <tbody>
                @forelse ($comprobantes as $c)
                    <tr wire:key="cpe-{{ $c->id }}" class="border-b border-byt-line/60 align-top">
                        <td class="py-3 px-4 whitespace-nowrap">{{ $c->fecha_emision->format('d/m/Y') }}
                            @if ($c->ambiente === 'beta')<span class="block text-[10px] uppercase text-byt-grey">beta</span>@endif</td>
                        <td class="py-3 pr-3"><p class="font-semibold text-byt-navy">{{ $c->tipoNombre() }} {{ $c->numeroCompleto() }}</p>
                            <p class="text-xs text-byt-grey">{{ $c->empresa?->razon_social }}</p></td>
                        <td class="py-3 pr-3"><p>{{ $c->cli_nombre }}</p><p class="text-xs text-byt-grey">{{ $c->cli_tipo_doc === '0' ? 'Sin documento' : $c->cli_num_doc }}</p></td>
                        <td class="py-3 pr-3 text-right whitespace-nowrap">{{ $c->simboloMoneda() }} {{ number_format($c->total, 2) }}</td>
                        <td class="py-3 pr-3 max-w-[260px]">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $colores[$c->estado] ?? '' }}">{{ $c->estadoNombre() }}</span>
                            @if ($c->sunat_descripcion && ! in_array($c->estado, ['aceptado'], true))
                                <p class="text-xs text-byt-grey mt-1 break-words">{{ $c->sunat_codigo ? $c->sunat_codigo.': ' : '' }}{{ \Illuminate\Support\Str::limit($c->sunat_descripcion, 160) }}</p>
                            @endif
                            @if ($c->sunat_notas)<p class="text-xs text-teal-700 mt-1 break-words">{{ \Illuminate\Support\Str::limit($c->sunat_notas, 160) }}</p>@endif
                            @if ($c->whatsapp_estado === 'enviado')
                                <p class="text-xs text-green-700 mt-1 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">done_all</span>
                                    WhatsApp {{ \App\Services\WhatsApp\Telefono::mostrar($c->whatsapp_numero) }} · {{ $c->whatsapp_enviado_at?->format('d/m H:i') }}</p>
                            @elseif ($c->whatsapp_estado === 'error')
                                <p class="text-xs text-red-700 mt-1 break-words">WhatsApp no enviado: {{ \Illuminate\Support\Str::limit($c->whatsapp_error, 120) }}</p>
                            @endif
                        </td>
                        <td class="py-3 pr-4 text-right whitespace-nowrap space-x-2">
                            @if ($c->xml_path)
                                <a href="{{ route('app.ventas.archivo', [$c->id, 'pdf']) }}" target="_blank" class="text-byt-navy font-semibold">PDF</a>
                                <a href="{{ route('app.ventas.archivo', [$c->id, 'xml']) }}" class="text-byt-navy font-semibold">XML</a>
                            @endif
                            @if ($c->cdr_path)<a href="{{ route('app.ventas.archivo', [$c->id, 'cdr']) }}" class="text-byt-navy font-semibold">CDR</a>@endif
                            @if ($puedeEmitir && $c->esValido() && $c->tipo_doc !== '07')
                                <a href="{{ route('app.ventas.nueva', ['empresa' => $c->empresa_id, 'afecta' => $c->id]) }}" class="text-byt-grey hover:text-byt-navy">Nota de crédito</a>
                            @endif
                            @if ($puedeEmitir && $whatsappPlan && $c->esValido() && $c->xml_path && $c->empresa?->whatsappVinculado())
                                <button type="button" wire:click="abrirWhatsapp({{ $c->id }})" class="text-green-700 font-semibold">WhatsApp</button>
                            @endif
                            @if ($puedeEmitir && in_array($c->estado, ['error'], true))
                                <button type="button" wire:click="reenviar({{ $c->id }})" class="text-amber-700 font-semibold">Reenviar</button>
                            @endif
                        </td>
                    </tr>
                    @if ($whatsappId === $c->id)
                        <tr wire:key="cpe-wa-{{ $c->id }}" class="bg-green-50/60 border-b border-byt-line/60">
                            <td colspan="6" class="px-4 py-3">
                                <div class="flex flex-wrap items-end gap-3">
                                    <div>
                                        <label class="byt-label">Enviar {{ $c->numeroCompleto() }} por WhatsApp al celular</label>
                                        <input wire:model="whatsappTelefono" wire:keydown.enter="enviarWhatsapp" type="tel" inputmode="tel" class="byt-input w-64" placeholder="987 654 321" autofocus>
                                    </div>
                                    <button type="button" wire:click="enviarWhatsapp" wire:loading.attr="disabled" class="btn-byt">
                                        <span wire:loading.remove wire:target="enviarWhatsapp">Enviar PDF</span>
                                        <span wire:loading wire:target="enviarWhatsapp">Enviando…</span>
                                    </button>
                                    <button type="button" wire:click="cerrarWhatsapp" class="text-sm text-byt-grey hover:text-byt-navy">Cancelar</button>
                                </div>
                                @if ($whatsappError)<p class="text-sm text-red-700 mt-2">{{ $whatsappError }}</p>@endif
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="6" class="py-14 text-center">
                        <span class="material-symbols-outlined text-5xl text-byt-grey/40">receipt_long</span>
                        @if ($tipo !== '' || $estado !== '' || trim($buscar) !== '' || $empresa)
                            <p class="mt-2 font-semibold text-byt-navy">Ningún comprobante coincide con los filtros.</p>
                            <button type="button" wire:click="$set('tipo', ''); $set('estado', ''); $set('buscar', ''); $set('empresa', null)" class="mt-3 text-sm text-byt-blue font-semibold">Quitar filtros</button>
                        @else
                            <p class="mt-2 font-semibold text-byt-navy">Aún no has emitido comprobantes.</p>
                            <p class="text-sm text-byt-grey">Cuando emitas una boleta o factura aparecerá aquí con su estado en SUNAT.</p>
                            @if ($puedeEmitir)<a href="{{ route('app.ventas.nueva') }}" class="btn-byt mt-4 inline-flex">Emitir comprobante</a>@endif
                        @endif
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $comprobantes->links() }}
</div>
