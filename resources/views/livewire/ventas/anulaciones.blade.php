@php
    $colores = ['aceptado' => 'bg-green-100 text-green-800', 'observado' => 'bg-teal-100 text-teal-800', 'enviado' => 'bg-blue-100 text-blue-800',
        'pendiente' => 'bg-slate-100 text-slate-700', 'rechazado' => 'bg-red-100 text-red-700', 'error' => 'bg-amber-100 text-amber-800'];
@endphp
<div class="space-y-6" @if ($enCurso) wire:poll.10s @endif>
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.ventas') }}" class="text-sm text-byt-grey hover:text-byt-navy">← Ventas</a>
        <h1 class="font-byt font-extrabold text-2xl text-byt-navy mt-2">Anulaciones</h1>
        <p class="text-sm text-byt-grey">Comunicaciones de baja (facturas) y resúmenes diarios (boletas) enviados a SUNAT. Se anula desde cada comprobante en Ventas.</p>

        @if ($mensaje)<p class="mt-4 text-sm bg-slate-50 border border-slate-200 text-slate-700 rounded-xl p-3">{{ $mensaje }}</p>@endif

        <div class="grid sm:grid-cols-3 gap-3 mt-5">
            <select wire:model.live="empresa" class="byt-input">
                <option value="">Todas las empresas</option>
                @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
            </select>
            <select wire:model.live="estado" class="byt-input">
                <option value="">Todos los estados</option>
                @foreach (\App\Livewire\Ventas\Anulaciones::ESTADOS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
        <table class="w-full text-sm min-w-[760px]">
            <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                <tr><th class="py-3 px-4">Fecha</th><th class="pr-3">Operación</th><th class="pr-3">Comprobante anulado</th><th class="pr-3">SUNAT</th><th class="pr-4 text-right">Archivos</th></tr>
            </thead>
            <tbody>
                @forelse ($operaciones as $op)
                    @php $c = $op->comprobante; @endphp
                    <tr wire:key="op-{{ $op->id }}" class="border-b border-byt-line/60 align-top">
                        <td class="py-3 px-4 whitespace-nowrap">{{ $op->created_at->format('d/m/Y H:i') }}
                            @if ($op->ambiente === 'beta')<span class="block text-[10px] uppercase text-byt-grey">beta</span>@endif</td>
                        <td class="py-3 pr-3"><p class="font-semibold text-byt-navy">{{ $op->referencia }}</p>
                            <p class="text-xs text-byt-grey">{{ $op->tipoNombre() }}</p>
                            <p class="text-xs text-byt-grey">{{ $op->empresa?->razon_social }}</p></td>
                        <td class="py-3 pr-3">
                            @if ($c)
                                <p>{{ $tipos[$c->tipo_doc] ?? $c->tipo_doc }} {{ $c->serie }}-{{ $c->numero }}</p>
                                <p class="text-xs text-byt-grey">{{ $c->cli_nombre }} · {{ $c->moneda === 'USD' ? 'US$' : 'S/' }} {{ number_format($c->total, 2) }}</p>
                            @endif
                            @if ($op->motivo)<p class="text-xs text-byt-grey mt-1">Motivo: {{ $op->motivo }}</p>@endif
                            @if ($op->usuario)<p class="text-xs text-byt-grey">Por {{ $op->usuario->name }}</p>@endif
                        </td>
                        <td class="py-3 pr-3 max-w-[240px]">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $colores[$op->estado] ?? '' }}">{{ \App\Livewire\Ventas\Anulaciones::ESTADOS[$op->estado] ?? $op->estado }}</span>
                            @if ($op->ticket)<p class="text-xs text-byt-grey mt-1">Ticket {{ $op->ticket }}</p>@endif
                            @if ($op->sunat_descripcion && $op->estado !== 'aceptado')
                                <p class="text-xs text-byt-grey mt-1 break-words">{{ $op->sunat_codigo ? $op->sunat_codigo.': ' : '' }}{{ \Illuminate\Support\Str::limit($op->sunat_descripcion, 160) }}</p>
                            @endif
                            @if (in_array($op->empresa_id, $idsEmitir, true) && $op->estado === 'enviado')
                                <button type="button" wire:click="consultar({{ $op->id }})" class="text-xs underline font-semibold text-byt-navy mt-1">Consultar ticket</button>
                            @endif
                        </td>
                        <td class="py-3 pr-4 text-right whitespace-nowrap space-x-2">
                            @if ($op->xml_path)<a href="{{ route('app.ventas.anulaciones.archivo', [$op->id, 'xml']) }}" class="text-byt-navy font-semibold">XML</a>@endif
                            @if ($op->cdr_path)<a href="{{ route('app.ventas.anulaciones.archivo', [$op->id, 'cdr']) }}" class="text-byt-navy font-semibold">CDR</a>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-10 text-center text-byt-grey">Aún no hay anulaciones.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $operaciones->links() }}
</div>
