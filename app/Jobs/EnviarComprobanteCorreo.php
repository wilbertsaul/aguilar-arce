<?php

namespace App\Jobs;

use App\Models\Comprobante;
use App\Services\Facturacion\EnvioCorreo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Envío automático por correo al aceptarse el comprobante, si tiene el correo del cliente. */
class EnviarComprobanteCorreo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 90;

    public function __construct(public int $comprobanteId) {}

    public function handle(EnvioCorreo $envio): void
    {
        $c = Comprobante::find($this->comprobanteId);

        if (! $c || $c->correo_estado === 'enviado') {
            return;
        }

        $r = $envio->enviar($c);

        if (! $r['ok'] && ($r['reintentar'] ?? false) && $this->attempts() < $this->tries) {
            $this->release(120 * $this->attempts());
        }
    }
}
