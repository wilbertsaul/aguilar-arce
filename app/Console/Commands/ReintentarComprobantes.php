<?php

namespace App\Console\Commands;

use App\Models\Comprobante;
use App\Services\Facturacion\EnvioSunat;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('facturacion:reintentar {--limite=50} {--minutos=5 : Espera desde el último intento} {--max-intentos=10}')]
#[Description('Reenvía a SUNAT los comprobantes pendientes o con error de envío (no los rechazados).')]
class ReintentarComprobantes extends Command
{
    public function handle(EnvioSunat $envio): int
    {
        $lista = Comprobante::whereIn('estado', Comprobante::REINTENTABLES)
            ->where('updated_at', '<=', now()->subMinutes((int) $this->option('minutos')))
            ->where('intentos', '<', (int) $this->option('max-intentos'))
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limite')))
            ->get();

        foreach ($lista as $c) {
            $c = $envio->enviar($c);
            $this->line($c->numeroCompleto().' → '.$c->estadoNombre());
        }

        $this->info('Procesados: '.$lista->count());

        return self::SUCCESS;
    }
}
