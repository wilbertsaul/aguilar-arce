<?php

namespace App\Services\Sunat;

use RuntimeException;
use Throwable;

/**
 * La llamada a json.pe se hizo y falló. json.pe puede haber cobrado los
 * créditos igualmente, así que cuenta como intento consumido.
 */
class LlamadaJsonpeFallida extends RuntimeException
{
    public function __construct(Throwable $previa)
    {
        parent::__construct($previa->getMessage(), 0, $previa);
    }
}
