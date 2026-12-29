{{-- Empresa en la que se trabaja: siempre visible en las pantallas del punto de venta.
     $cambio: 'select' (lista para cambiar, por defecto), 'boton' (abre la elección de empresa) o 'no'. --}}
@php $cambio ??= 'select'; @endphp
@if ($empresaActual)
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm" data-empresa-pos="{{ $empresaActual->id }}">
        <span class="material-symbols-outlined text-base text-byt-grey" aria-hidden="true">storefront</span>
        @if ($cambio === 'select' && $empresas->count() > 1)
            <select wire:model.live="empresa" class="byt-input !py-1 text-sm max-w-xs font-semibold" aria-label="Empresa">
                @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->razon_social }}</option>@endforeach
            </select>
        @else
            <span class="font-semibold text-byt-navy">{{ $empresaActual->razon_social }}</span>
        @endif
        @if ($empresaActual->nombre_comercial)<span class="text-byt-grey">· {{ $empresaActual->nombre_comercial }}</span>@endif
        <span class="text-byt-grey">· RUC {{ $empresaActual->ruc }}</span>
        <span class="text-[11px] font-semibold rounded-full px-2 py-0.5 bg-byt-mist text-byt-navy">{{ $empresaActual->posNombre() }}</span>
        @if ($empresaActual->produccion)
            <span class="text-[11px] font-semibold rounded-full px-2 py-0.5 bg-green-100 text-green-800">Producción</span>
        @else
            <span class="text-[11px] font-semibold rounded-full px-2 py-0.5 bg-amber-100 text-amber-900">BETA · sin validez</span>
        @endif
        @if ($cambio === 'boton' && $empresas->count() > 1)
            <button type="button" wire:click="cambiarEmpresa" class="text-sm text-byt-navy underline ml-1">Cambiar de empresa</button>
        @endif
    </div>
@endif
