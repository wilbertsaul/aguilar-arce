<?php

namespace App\Console\Commands;

use App\Services\SscoService;
use Illuminate\Console\Command;

/** Revisa las listas SSCO de SUNAT y las actualiza si el archivo cambió. */
class SincronizarSsco extends Command
{
    protected $signature = 'sunat:ssco {--forzar : Descargar aunque el archivo no haya cambiado}';

    protected $description = 'Actualiza las listas de sujetos sin capacidad operativa (SSCO) desde SUNAT';

    public function handle(SscoService $ssco): int
    {
        $falla = false;

        foreach ($ssco->sincronizarTodo((bool) $this->option('forzar')) as $lista => $r) {
            $this->line(sprintf('%-9s %-12s filas=%d contribuyentes=%d retirados=%d %s',
                $lista, $r->resultado, $r->filas, $r->sujetos, $r->retirados, $r->mensaje ?? ''));
            $falla = $falla || in_array($r->resultado, ['rechazado', 'error'], true);
        }

        return $falla ? self::FAILURE : self::SUCCESS;
    }
}
