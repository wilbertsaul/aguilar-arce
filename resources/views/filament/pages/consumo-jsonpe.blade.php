<x-filament-panels::page>
    @php
        $cap = $this->getCapacidad();
        $estilos = [
            'ok' => 'border-green-300 bg-green-50 text-green-900',
            'alerta' => 'border-amber-300 bg-amber-50 text-amber-900',
            'excedido' => 'border-red-300 bg-red-50 text-red-900',
        ];
    @endphp

    <div class="rounded-xl border p-4 {{ $estilos[$cap['nivel']] }}">
        <div class="text-sm font-semibold uppercase">Capacidad del plan json.pe</div>
        <div class="mt-2 text-2xl font-bold">{{ number_format($cap['comprometido']) }} / {{ number_format($cap['capacidad']) }} créditos ({{ $cap['porcentaje'] }}%)</div>
        <p class="mt-1 text-sm">
            Créditos que harían falta si todas las cuentas con plan vigente usaran su cupo completo de compras y DNI/RUC este mes.
            @if ($cap['nivel'] === 'excedido')
                <strong>Los cupos vendidos superan la capacidad contratada: sube de plan en json.pe y actualiza JSONPE_CAPACIDAD_MES.</strong>
            @elseif ($cap['nivel'] === 'alerta')
                <strong>Te acercas a la capacidad contratada: considera subir de plan en json.pe.</strong>
            @endif
        </p>
        <p class="mt-1 text-xs">
            Consumido este mes (todas las funciones): {{ number_format($cap['consumido']) }} créditos ·
            Suma de presupuestos por función: {{ number_format($cap['presupuestado']) }} créditos.
        </p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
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

    <div class="bg-white dark:bg-gray-800 rounded-xl shadow p-4">
        <div class="text-sm text-gray-500">Total consumido este mes: <strong>{{ number_format($this->getTotalConsumido()) }}</strong> créditos json.pe</div>
    </div>
</x-filament-panels::page>
