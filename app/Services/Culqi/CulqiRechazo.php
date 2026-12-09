<?php

namespace App\Services\Culqi;

use RuntimeException;

/**
 * Culqi rechazó el pago. getMessage() es apto para mostrar al cliente;
 * $detalle es el mensaje técnico para el log.
 */
class CulqiRechazo extends RuntimeException
{
    public function __construct(string $mensaje, public readonly string $detalle = '')
    {
        parent::__construct($mensaje);
    }
}
