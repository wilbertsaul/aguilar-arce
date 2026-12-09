<?php

namespace App\Console\Commands;

use App\Models\Suscripcion;
use App\Notifications\RecordatorioRenovacion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('suscripciones:recordar')]
#[Description('Avisa por correo a los dueños de cuenta cuyo plan de facturación vence en 7 días o mañana.')]
class RecordarRenovaciones extends Command
{
    /** Días antes del vencimiento en que se avisa. Corre una vez al día. */
    private const DIAS = [7, 1];

    public function handle(): int
    {
        $enviados = 0;

        foreach (self::DIAS as $dias) {
            Suscripcion::with(['plan', 'cuenta.owner'])
                ->whereNotNull('cuenta_id')
                ->where('estado', 'activa')
                ->whereDate('expira_at', today()->addDays($dias))
                ->each(function (Suscripcion $s) use ($dias, &$enviados) {
                    $owner = $s->cuenta?->owner;

                    if ($owner && $owner->activo && ! $s->cuenta->estaSuspendida()) {
                        $owner->notify(new RecordatorioRenovacion($s, $dias));
                        $enviados++;
                    }
                });
        }

        $this->info("Recordatorios enviados: {$enviados}");

        return self::SUCCESS;
    }
}
