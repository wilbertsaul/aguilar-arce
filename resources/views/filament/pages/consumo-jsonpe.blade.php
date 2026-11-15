<x-filament-panels::page>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ($this->getResumen() as $funcion => $d)
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow p-4">
                <div class="text-sm font-semibold text-gray-500 uppercase">{{ $funcion }}</div>
                <div class="mt-2 text-2xl font-bold">{{ number_format($d['consumido']) }} / {{ number_format($d['presupuesto']) }}</div>
                <div class="mt-1 text-xs text-gray-500">restante: {{ number_format($d['restante']) }} ({{ $d['porcentaje'] }}%)</div>
                <div class="mt-3 w-full bg-gray-200 rounded-full h-2">
                    <div class="h-2 rounded-full {{ $d['porcentaje'] >= 80 ? 'bg-red-500' : 'bg-blue-500' }}" style="width: {{ min(100, $d['porcentaje']) }}%"></div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-6 bg-white dark:bg-gray-800 rounded-xl shadow p-4">
        <div class="text-sm text-gray-500">Total consumido este mes: <strong>{{ number_format($this->getTotalConsumido()) }}</strong> créditos json.pe</div>
    </div>
</x-filament-panels::page>
