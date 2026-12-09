<?php

namespace App\Jobs;

use App\Models\Comprobante;
use App\Services\WhatsApp\EnvioWhatsApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Envío automático del PDF por WhatsApp cuando SUNAT acepta el comprobante y
 * se indicó el celular del cliente. Reintenta solo si WAHA no respondió.
 */
class EnviarComprobanteWhatsapp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 90;

    public function __construct(public int $comprobanteId) {}

    public function handle(EnvioWhatsApp $envio): void
    {
        $c = Comprobante::find($this->comprobanteId);

        // Ya enviado (p. ej. a mano mientras esperaba en la cola): no se repite.
        if (! $c || $c->whatsapp_estado === 'enviado') {
            return;
        }

        $r = $envio->enviar($c);

        if (! $r['ok'] && ($r['reintentar'] ?? false) && $this->attempts() < $this->tries) {
            $this->release(60 * $this->attempts());
        }
    }
}
