<?php

namespace App\Jobs;

use App\Models\Comprobante;
use App\Services\Facturacion\EnvioSunat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Envía un comprobante a SUNAT. Si no hubo respuesta (red, SUNAT caída), se
 * reintenta con el mismo número; un rechazo no se reintenta.
 */
class EnviarComprobante implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public int $comprobanteId) {}

    public function handle(EnvioSunat $envio): void
    {
        $c = Comprobante::find($this->comprobanteId);

        if (! $c) {
            return;
        }

        $c = $envio->enviar($c);

        if ($c->estado === 'error' && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 900);
        }
    }
}
