<?php

namespace App\Console\Commands;

use App\Models\Suscripcion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('suscripciones:vencer')]
#[Description('Marca como vencidas las suscripciones cuya fecha de vencimiento ya pasó.')]
class VencerSuscripciones extends Command
{
    public function handle(): int
    {
        $n = Suscripcion::where('estado', 'activa')
            ->whereNotNull('expira_at')
            ->where('expira_at', '<=', now())
            ->update(['estado' => 'vencida']);

        $this->info("Suscripciones vencidas: {$n}");

        return self::SUCCESS;
    }
}
