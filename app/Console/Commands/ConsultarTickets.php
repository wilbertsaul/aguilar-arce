<?php

namespace App\Console\Commands;

use App\Models\SunatOperacion;
use App\Services\Facturacion\AnulacionService;
use Illuminate\Console\Command;

/** Consulta los tickets de anulaciones que SUNAT aún no resolvió. */
class ConsultarTickets extends Command
{
    protected $signature = 'facturacion:tickets {--minutos=5 : Solo las enviadas hace al menos estos minutos}';

    protected $description = 'Consulta en SUNAT los tickets de anulaciones en proceso';

    public function handle(AnulacionService $anulaciones): int
    {
        $ops = SunatOperacion::query()
            ->where('estado', 'enviado')
            ->whereNotNull('ticket')
            ->where('updated_at', '<=', now()->subMinutes((int) $this->option('minutos')))
            ->orderBy('id')
            ->limit(100)
            ->get();

        foreach ($ops as $op) {
            $op = $anulaciones->consultar($op);
            $this->line($op->referencia.': '.$op->estado);
        }

        $this->info($ops->count().' ticket(s) consultado(s).');

        return self::SUCCESS;
    }
}
