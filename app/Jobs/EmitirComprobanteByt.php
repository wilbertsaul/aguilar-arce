<?php

namespace App\Jobs;

use App\Models\Pedido;
use App\Services\Facturacion\ComprobanteByt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Emite el comprobante de BYT SOLUTION de un pago confirmado (no hace nada si la función está apagada). */
class EmitirComprobanteByt implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $pedidoId) {}

    public function handle(ComprobanteByt $byt): void
    {
        $pedido = Pedido::find($this->pedidoId);

        if ($pedido) {
            $byt->emitir($pedido);
        }
    }
}
