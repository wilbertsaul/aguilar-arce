<div class="space-y-6">
    @if ($cuenta->interna)
        <div class="bg-white rounded-2xl border border-byt-line p-6">
            <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Plan y pagos</h1>
            <p class="text-sm text-byt-grey mt-1">Esta es la cuenta interna de BYT SOLUTION: no lleva plan, no vence y no tiene límites.</p>
        </div>
    @else
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Plan y pagos</h1>
                <p class="text-sm text-byt-grey">
                    @if ($enPrueba)
                        Estás en la prueba gratuita hasta el {{ $vigente->expira_at->format('d/m/Y') }}. Elige un plan para seguir emitiendo y pasar a producción; el plan empieza el día que pagas.
                    @elseif ($vigente)
                        Tu plan vence el {{ $vigente->expira_at->format('d/m/Y') }}. Si renuevas ahora, el nuevo periodo se suma desde esa fecha.
                    @else
                        Elige tu plan y paga con tarjeta o Yape. La renovación es manual.
                    @endif
                </p>
            </div>
            <div class="inline-flex rounded-xl border border-byt-line p-1 text-sm">
                @foreach (['mensual' => 'Mensual', 'anual' => 'Anual (paga 10 meses)'] as $valor => $texto)
                    <button type="button" wire:click="verPeriodicidad('{{ $valor }}')"
                            class="px-4 py-1.5 rounded-lg {{ $periodicidad === $valor ? 'bg-byt-navy text-white' : 'text-byt-navy' }}">{{ $texto }}</button>
                @endforeach
            </div>
        </div>

        @unless ($esDueno)
            <div class="mb-4 bg-amber-50 border border-amber-200 rounded-xl p-3 text-sm text-amber-800">Solo el dueño de la cuenta puede pagar el plan.</div>
        @endunless
        @if ($esDueno && ! $verificado)
            <div class="mb-4 bg-amber-50 border border-amber-200 rounded-xl p-3 text-sm text-amber-800">
                Verifica tu correo para poder pagar. <a href="{{ route('verification.notice') }}" class="underline">Reenviar enlace</a>
            </div>
        @endif

        @if ($pruebaDisponible && $planPrueba && $esDueno && $verificado)
            <div class="mb-5 rounded-2xl border border-teal-300 bg-teal-50 p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="font-byt font-bold text-lg text-byt-navy">Prueba gratis {{ \App\Models\Plan::DIAS_PRUEBA }} días</p>
                    <p class="text-sm text-byt-grey">{{ collect($planPrueba->beneficios)->except(0)->implode(' · ') }}.</p>
                </div>
                <button type="button" wire:click="empezarPrueba" wire:loading.attr="disabled" class="btn-byt">Empezar prueba gratis</button>
            </div>
        @endif
        @if ($errorPrueba)
            <div class="mb-4 bg-red-50 border border-red-200 rounded-xl p-3 text-sm text-red-700">{{ $errorPrueba }}</div>
        @endif

        <div class="grid md:grid-cols-3 gap-4">
            @foreach ($planes as $p)
                @php $actual = $vigente && $vigente->plan_id === $p->id; @endphp
                <div wire:key="plan-{{ $p->id }}" class="rounded-2xl border p-5 flex flex-col {{ $p->slug === $elegido || $p->destacado ? 'border-byt-navy ring-1 ring-byt-navy' : 'border-byt-line' }}">
                    <p class="font-byt font-bold text-lg text-byt-navy">{{ $p->nombre }}</p>
                    <p class="mt-1"><span class="font-byt font-extrabold text-3xl text-byt-navy">{{ $p->precioFormateado() }}</span>
                        <span class="text-sm text-byt-grey">/ {{ $p->periodicidad === 'anual' ? 'año' : 'mes' }}</span></p>
                    <ul class="mt-4 space-y-1.5 text-sm text-on-surface flex-1">
                        @foreach ($p->beneficios ?? [] as $b)
                            <li class="flex gap-2"><span class="material-symbols-outlined text-[18px] text-teal-600">check</span>{{ $b }}</li>
                        @endforeach
                    </ul>
                    @if ((float) $p->precio > 2000)
                        <p class="text-xs text-byt-grey mt-3">Solo tarjeta: supera el tope de Yape (S/ 2,000).</p>
                    @endif
                    <button type="button" class="btn-byt w-full mt-4" data-pagar-plan="{{ $p->id }}" @disabled(! $esDueno || ! $verificado || $cuenta->estaSuspendida())>
                        {{ $actual ? 'Renovar' : ($vigente && ! $enPrueba ? 'Cambiar a este plan' : 'Pagar') }}
                    </button>
                </div>
            @endforeach
        </div>
        <p id="pago-estado" class="text-sm text-byt-navy mt-4 min-h-5" role="status"></p>
        <p class="text-xs text-byt-grey mt-1">Pagos procesados por Culqi. {{ $enPrueba ? 'Al pagar, el plan empieza hoy con sus cupos completos.' : 'Cambiar de plan aplica el nuevo plan desde hoy y conserva lo que ya usaste este mes.' }}</p>
    </div>

    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <h2 class="font-byt font-bold text-lg text-byt-navy mb-3">Historial de pagos</h2>
        @if ($pedidos->isEmpty())
            <p class="text-sm text-byt-grey">Aún no tienes pagos.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-byt-grey border-b border-byt-line">
                        <tr><th class="py-2 pr-4">Fecha</th><th class="pr-4">Plan</th><th class="pr-4">Monto</th><th class="pr-4">Medio</th><th>Estado</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($pedidos as $pd)
                            <tr wire:key="pedido-{{ $pd->id }}" class="border-b border-byt-line/60">
                                <td class="py-2 pr-4">{{ $pd->created_at->format('d/m/Y H:i') }}</td>
                                <td class="pr-4">{{ $pd->plan?->nombre }} ({{ $pd->plan?->periodicidad }})</td>
                                <td class="pr-4">S/ {{ number_format((float) $pd->monto, 2) }}</td>
                                <td class="pr-4">{{ $pd->metodo ? ucfirst($pd->metodo) : '—' }}</td>
                                <td>{{ ['pendiente' => 'Sin pagar', 'procesando' => 'En revisión', 'pagado' => 'Pagado', 'fallido' => 'Fallido', 'reembolsado' => 'Reembolsado'][$pd->estado] ?? $pd->estado }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @endif
</div>
