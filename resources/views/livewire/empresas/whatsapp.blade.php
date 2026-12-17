@php
    $e = $estado['estado'];
    $esperando = in_array($e, ['qr', 'iniciando'], true);
@endphp
<div class="space-y-4" @if ($esperando) wire:poll.4s="refrescar" @endif>
    <p class="text-sm text-byt-grey">Envía el PDF de tus comprobantes al WhatsApp de tus clientes desde el número de tu negocio. Vincúlalo una sola vez escaneando un código QR, igual que WhatsApp Web.</p>

    @if ($ok)<p class="text-sm bg-green-50 border border-green-200 text-green-800 rounded-xl p-3">{{ $ok }}</p>@endif
    @if ($error)<p class="text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $error }}</p>@endif

    @if ($motivo && ! $empresa->whatsappVinculado())
        <p class="text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">{{ $motivo }}
            @if ($verPlan && str_contains($motivo, 'plan'))<a href="{{ route('app.plan') }}" class="underline font-semibold">Ver planes</a>@endif</p>
    @elseif ($e === 'vinculado')
        <div class="rounded-xl border border-green-200 bg-green-50 p-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-3xl text-green-700">check_circle</span>
                <div>
                    <p class="font-semibold text-green-900">WhatsApp vinculado</p>
                    <p class="text-sm text-green-800">{{ \App\Services\WhatsApp\Telefono::mostrar($estado['numero']) }}</p>
                </div>
            </div>
            @if ($puedeConfigurar)
                <button type="button" wire:click="desvincular" wire:confirm="¿Desvincular el WhatsApp de la empresa? Dejarán de enviarse comprobantes por WhatsApp." class="btn-byt-outline">Desvincular</button>
            @endif
        </div>

        <label class="flex items-start gap-3 text-sm cursor-pointer">
            <input type="checkbox" wire:click="alternarAutomatico" @checked($empresa->whatsapp_enabled) @disabled(! $puedeConfigurar) class="mt-0.5 h-4 w-4 accent-byt-navy">
            <span><strong class="text-byt-navy">Envío automático</strong><br>
                <span class="text-byt-grey">Cuando SUNAT acepta un comprobante con el celular del cliente, se le envía el PDF sin hacer nada más.</span></span>
        </label>

        @if ($puedeConfigurar)
            <div class="border-t border-byt-line pt-4">
                <label class="byt-label">Enviar un mensaje de prueba</label>
                <div class="flex flex-wrap gap-2">
                    <input wire:model="telefonoPrueba" type="tel" inputmode="tel" class="byt-input max-w-xs" placeholder="987 654 321">
                    <button type="button" wire:click="enviarPrueba" wire:loading.attr="disabled" class="btn-byt-outline">Enviar prueba</button>
                </div>
            </div>
        @endif
    @elseif ($e === 'qr')
        <div class="grid sm:grid-cols-[auto_1fr] gap-6 items-center">
            <img src="{{ $estado['qr'] }}" alt="Código QR para vincular WhatsApp" class="w-56 h-56 rounded-xl border border-byt-line bg-white p-2">
            <ol class="text-sm text-byt-navy space-y-2 list-decimal pl-5">
                <li>Abre WhatsApp en el celular de tu negocio.</li>
                <li>Toca <strong>Menú</strong> o <strong>Configuración</strong> → <strong>Dispositivos vinculados</strong>.</li>
                <li>Toca <strong>Vincular un dispositivo</strong> y escanea este código.</li>
                <li class="text-byt-grey list-none -ml-5">Esta pantalla se actualiza sola al vincularse. El código cambia cada cierto tiempo.</li>
            </ol>
        </div>
    @elseif ($e === 'iniciando')
        <p class="text-sm text-byt-grey flex items-center gap-2"><span class="material-symbols-outlined animate-spin">progress_activity</span>Preparando el código QR…</p>
    @else
        @if ($e === 'detenido')
            <p class="text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">La conexión con WhatsApp está detenida. Vuelve a conectarla; si el número sigue vinculado, no hará falta escanear otra vez.</p>
        @elseif ($e === 'error' && $estado['mensaje'])
            <p class="text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $estado['mensaje'] }}</p>
        @endif
        @if ($puedeConfigurar)
            <button type="button" wire:click="vincular" wire:loading.attr="disabled" class="btn-byt">
                <span wire:loading.remove wire:target="vincular">{{ $e === 'detenido' ? 'Reconectar WhatsApp' : 'Vincular WhatsApp' }}</span>
                <span wire:loading wire:target="vincular">Conectando…</span>
            </button>
        @else
            <p class="text-sm text-byt-grey">Solo el dueño de la cuenta puede vincular el WhatsApp.</p>
        @endif
    @endif

    <p class="text-xs text-byt-grey">Usa el WhatsApp de tu negocio y envía solo comprobantes a tus clientes: WhatsApp puede bloquear los números que envían mensajes masivos.</p>
</div>
