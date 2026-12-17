<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.compras') }}" class="text-sm text-byt-navy underline">← Volver a Compras</a>
        <h1 class="font-byt font-extrabold text-2xl text-byt-navy mt-2">Lista SSCO de SUNAT</h1>
        <p class="text-sm text-byt-grey mt-1 max-w-3xl">
            SUNAT publica a los contribuyentes que considera <strong>sujetos sin capacidad operativa</strong> (SSCO): emiten comprobantes
            sin contar con los medios para realizar esas operaciones. Comprar a uno de ellos puede afectar el crédito fiscal o el sustento
            del gasto. Si un proveedor tuyo figura aquí, revísalo con tu contador.
        </p>
        <p class="text-xs mt-3 {{ $estado['desactualizada'] ? 'text-amber-800' : 'text-byt-grey' }}">{{ $estado['texto'] }}
            @if ($total) {{ number_format($total) }} contribuyentes en la lista. @endif</p>
        <p class="text-xs text-byt-grey mt-1">Fuente oficial:
            @foreach ($paginas as $l => $url)
                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="underline">{{ $listas[$l] }}</a>@if (! $loop->last) · @endif
            @endforeach
            (D. Leg. 1532).</p>

        <div class="grid sm:grid-cols-[1fr_320px] gap-3 mt-5">
            <input wire:model.live.debounce.400ms="buscar" class="byt-input" placeholder="RUC o razón social (mínimo 3 caracteres)" maxlength="100">
            <select wire:model.live="lista" class="byt-input">
                <option value="">Las dos listas</option>
                @foreach ($listas as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
        </div>
    </div>

    @if ($sujetos === null)
        <p class="text-sm text-byt-grey px-2">Escribe un RUC o una razón social para buscar.</p>
    @elseif ($sujetos->isEmpty())
        <p class="text-sm text-byt-grey px-2">No figura en la lista que tenemos. Esto no garantiza nada por sí solo: la lista se actualiza cuando SUNAT la publica.</p>
    @else
        <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
            <table class="w-full text-sm min-w-[720px]">
                <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                    <tr><th class="py-3 px-4">Contribuyente</th><th class="pr-3">Lista</th><th class="pr-3">Resolución</th><th class="pr-4">Publicado</th></tr>
                </thead>
                <tbody>
                    @foreach ($sujetos as $s)
                        <tr wire:key="s-{{ $s->id }}" class="border-b border-byt-line/60 align-top">
                            <td class="py-3 px-4"><p class="font-semibold text-byt-navy">{{ $s->razon_social }}</p><p class="text-xs text-byt-grey">RUC {{ $s->ruc }}</p></td>
                            <td class="py-3 pr-3 text-xs">{{ $s->listaNombre() }}</td>
                            <td class="py-3 pr-3 text-xs">{{ $s->resolucion ?: '—' }}@if ($s->fecha_firme)<br><span class="text-byt-grey">Firme desde {{ $s->fecha_firme->format('d/m/Y') }}</span>@endif</td>
                            <td class="py-3 pr-4 text-xs whitespace-nowrap">{{ $s->fecha_publicacion?->format('d/m/Y') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $sujetos->links() }}
    @endif
</div>
