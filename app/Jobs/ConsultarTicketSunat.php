<?php

namespace App\Jobs;

use App\Models\SunatOperacion;
use App\Services\Facturacion\AnulacionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Consulta el ticket de una anulación mientras SUNAT la procesa. Si después
 * de los intentos sigue en proceso, la retoma el comando facturacion:tickets.
 */
class ConsultarTicketSunat implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 6;

    public int $timeout = 90;

    /** @var list<int> */
    public array $espera = [30, 60, 120, 300, 600];

    public function __construct(public int $operacionId) {}

    public function handle(AnulacionService $anulaciones): void
    {
        $op = SunatOperacion::find($this->operacionId);

        if (! $op || $op->estado !== 'enviado') {
            return;
        }

        $op = $anulaciones->consultar($op);

        if ($op->estado === 'enviado' && $this->attempts() < $this->tries) {
            $this->release($this->espera[$this->attempts() - 1] ?? 600);
        }
    }
}
