<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Punto de venta</h1>
        <p class="text-sm text-byt-grey mt-1">Elige la empresa con la que vas a vender. Las ventas, la caja y el stock son de esa empresa.</p>
        @if ($hayCarrito)
            <p class="mt-3 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">Si eliges otra empresa, se vacía la venta en curso.</p>
        @endif
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach ($empresas as $e)
            <button type="button" wire:click="elegir({{ $e->id }})"
                    class="text-left bg-white rounded-2xl border p-5 hover:border-byt-navy focus:outline-none focus:ring-2 focus:ring-byt-navy {{ $empresaActual?->id === $e->id ? 'border-byt-navy' : 'border-byt-line' }}">
                <p class="font-byt font-bold text-byt-navy">{{ $e->razon_social }}</p>
                @if ($e->nombre_comercial)<p class="text-sm text-byt-grey">{{ $e->nombre_comercial }}</p>@endif
                <p class="text-sm text-byt-grey">RUC {{ $e->ruc }}</p>
                <div class="flex flex-wrap gap-1.5 mt-3">
                    <span class="text-[11px] font-semibold rounded-full px-2 py-0.5 bg-byt-mist text-byt-navy">{{ $e->posNombre() }}</span>
                    @if ($e->produccion)
                        <span class="text-[11px] font-semibold rounded-full px-2 py-0.5 bg-green-100 text-green-800">Producción</span>
                    @else
                        <span class="text-[11px] font-semibold rounded-full px-2 py-0.5 bg-amber-100 text-amber-900">BETA · sin validez</span>
                    @endif
                    @if (in_array($e->id, $turnos, true))
                        <span class="text-[11px] font-semibold rounded-full px-2 py-0.5 bg-green-100 text-green-800">Tu caja está abierta</span>
                    @endif
                </div>
            </button>
        @endforeach
    </div>

    <div class="flex flex-wrap items-center gap-4 text-sm text-byt-grey px-1">
        @if ($empresaActual && ! $hayCarrito)
            <button type="button" wire:click="$set('elegirEmpresa', false)" class="text-byt-navy underline">Seguir con {{ $empresaActual->razon_social }}</button>
        @elseif ($empresaActual)
            <button type="button" wire:click="$set('elegirEmpresa', false)" class="text-byt-navy underline">Volver a la venta en curso</button>
        @endif
        @if ($sinPos > 0)
            <p>{{ $sinPos === 1 ? 'Una empresa más no tiene' : $sinPos.' empresas más no tienen' }} punto de venta (rubro «Ninguno»).
                Se activa en <a href="{{ route('app.empresas') }}" class="underline">Empresas</a> → «Punto de venta e IGV».</p>
        @endif
    </div>
</div>
