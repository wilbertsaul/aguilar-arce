@php $enPrueba = (bool) $vigente?->plan?->esPrueba(); @endphp
<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs uppercase tracking-wide text-byt-grey">Plan de facturación</p>
                @if ($vigente)
                    <h1 class="font-byt font-extrabold text-2xl text-byt-navy">{{ $vigente->plan->nombre }} @if ($enPrueba)<span class="align-middle ml-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-semibold">Solo beta</span>@else<span class="text-base font-semibold text-byt-grey">({{ $vigente->periodo }})</span>@endif</h1>
                    <p class="text-sm text-byt-grey mt-1">Vigente hasta el {{ $vigente->expira_at->format('d/m/Y') }}
                        · {{ (int) ceil(now()->diffInDays($vigente->expira_at, false)) }} días restantes</p>
                    @if ($enPrueba)
                        <p class="text-sm text-byt-grey mt-1">Puedes configurar tu empresa y emitir comprobantes de prueba en el ambiente beta de SUNAT (sin validez tributaria). Para emitir de verdad, elige un plan.</p>
                    @endif
                @elseif ($ultima)
                    <h1 class="font-byt font-extrabold text-2xl text-red-700">Plan vencido</h1>
                    <p class="text-sm text-byt-grey mt-1">{{ $ultima->plan?->esPrueba() ? 'Tu prueba gratuita' : 'Tu plan '.$ultima->plan?->nombre }} venció el {{ $ultima->expira_at?->format('d/m/Y') }}. Puedes ver y descargar lo que ya tienes; renueva para emitir y descargar compras.</p>
                @else
                    <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Sin plan activo</h1>
                    <p class="text-sm text-byt-grey mt-1">Paga tu plan o empieza la prueba gratuita para emitir comprobantes.</p>
                @endif
            </div>
            @if ($cuenta->estaSuspendida())
                <span class="px-3 py-1 rounded-full bg-red-100 text-red-700 text-xs font-semibold">Cuenta suspendida</span>
            @elseif ($esDueno)
                <a href="{{ route('app.plan') }}" class="btn-byt">{{ $enPrueba ? 'Elegir un plan' : ($vigente ? 'Renovar o cambiar plan' : 'Ver planes') }}</a>
            @endif
        </div>
    </div>

    <div class="grid sm:grid-cols-3 gap-4">
        @foreach ($cupos as $c)
            @php $pct = $c['incluido'] > 0 ? min(100, round($c['usado'] * 100 / $c['incluido'])) : 0; @endphp
            <div class="bg-white rounded-2xl border border-byt-line p-5">
                <p class="text-xs text-byt-grey">{{ $c['etiqueta'] }} · {{ $enPrueba ? 'durante la prueba' : now()->translatedFormat('F') }}</p>
                <p class="font-byt font-bold text-2xl text-byt-navy mt-1">{{ number_format($c['disponible']) }}
                    <span class="text-sm font-normal text-byt-grey">de {{ number_format($c['incluido']) }}</span></p>
                <div class="h-2 rounded-full bg-byt-mist mt-3 overflow-hidden">
                    <div class="h-full {{ $pct >= 90 ? 'bg-red-500' : 'bg-byt-navy' }}" style="width: {{ $pct }}%"></div>
                </div>
                <p class="text-xs text-byt-grey mt-1">Usados: {{ number_format($c['usado']) }}</p>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border border-byt-line p-5 text-sm flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="font-semibold text-byt-navy">Plan de descargas SUNAT (adicional)</p>
            @if (auth()->user()->sinLimites())
                <p class="text-byt-grey">Usuario de prueba: descargas sin límite.</p>
            @elseif ($descargas)
                <p class="text-byt-grey">Saldo: {{ number_format($descargas->saldo()) }} consultas · vence {{ $descargas->expira_at?->format('d/m/Y') }}</p>
            @else
                <p class="text-byt-grey">No tienes un plan de descargas. Se contrata aparte.</p>
            @endif
        </div>
        @php $conDescargas = $descargas || auth()->user()->sinLimites(); @endphp
        <a href="{{ $conDescargas ? route('cliente.panel') : route('paquetes') }}" class="btn-byt-outline">{{ $conDescargas ? 'Ir a descargas' : 'Ver paquetes' }}</a>
    </div>
</div>
