<?php

namespace App\Console\Commands;

use App\Services\Facturacion\ComprobanteByt;
use Illuminate\Console\Command;

/** Emite los comprobantes de BYT que quedaron pendientes (pagos nuevos) o con error reciente. */
class EmitirComprobantesByt extends Command
{
    protected $signature = 'byt:comprobantes {--todos : También los pagos anteriores a la activación y los errores antiguos}';

    protected $description = 'Emite los comprobantes de BYT SOLUTION pendientes por el cobro de planes';

    public function handle(ComprobanteByt $byt): int
    {
        if (! $byt->activo()) {
            $this->info('El comprobante de BYT SOLUTION está desactivado.');

            return self::SUCCESS;
        }

        $consulta = $this->option('todos') ? $byt->pendientes() : $byt->automaticos();
        $conteo = [];

        foreach ($consulta->orderBy('id')->limit(200)->get() as $pedido) {
            $resultado = $byt->emitir($pedido);
            $conteo[$resultado] = ($conteo[$resultado] ?? 0) + 1;
        }

        $this->info($conteo ? collect($conteo)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', ') : 'Sin pendientes.');

        return self::SUCCESS;
    }
}
