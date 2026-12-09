<x-filament-panels::page>
    @php($e = $this->getEstado())

    <div class="rounded-xl border p-4 {{ $e['activo'] ? 'border-green-300 bg-green-50 text-green-900' : 'border-gray-300 bg-white text-gray-800 dark:bg-gray-800 dark:text-gray-100' }}">
        <div class="text-sm font-semibold uppercase">{{ $e['activo'] ? 'Activo' : 'Desactivado' }}</div>
        @if ($e['empresa'])
            <p class="mt-1 text-sm">Emisora: <strong>{{ $e['empresa']->razon_social }}</strong> (RUC {{ $e['empresa']->ruc }}) · ambiente <strong>{{ $e['empresa']->ambiente() }}</strong>
                @unless ($e['empresa']->produccion) — en beta los comprobantes no tienen validez tributaria: úsalo solo para probar.@endunless</p>
        @endif
        @if ($e['motivo'])
            <p class="mt-1 text-sm text-amber-700">{{ $e['motivo'] }}</p>
        @endif
        @if ($e['activo'] && $e['desde'])
            <p class="mt-1 text-xs">Emite solo los pagos confirmados desde el {{ $e['desde']->timezone(config('app.timezone'))->format('d/m/Y H:i') }}.</p>
        @endif
        <p class="mt-2 text-sm">Pagos sin comprobante: <strong>{{ $e['pendientes'] }}</strong> pendientes · <strong>{{ $e['errores'] }}</strong> con error
            (se ven en <a class="underline" href="{{ \App\Filament\Resources\Pedidos\PedidoResource::getUrl('index') }}">Pagos</a>).</p>
    </div>

    <form wire:submit="save" class="space-y-4">
        {{ $this->form }}
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit">Guardar</x-filament::button>
            @if ($e['activo'] && ($e['pendientes'] + $e['errores']) > 0)
                <x-filament::button color="gray" type="button" wire:click="emitirPendientes"
                    wire:confirm="Se emitirán {{ $e['pendientes'] + $e['errores'] }} comprobantes, incluidos los de pagos anteriores a la activación (con fecha de hoy). ¿Continuar?">
                    Emitir pendientes ahora
                </x-filament::button>
            @endif
        </div>
    </form>
</x-filament-panels::page>
