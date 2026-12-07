<?php

namespace App\Services\Sunat;

use RuntimeException;

/**
 * Error con un mensaje apto para mostrar al usuario y su código HTTP.
 */
class DescargaException extends RuntimeException
{
    public function __construct(string $mensaje, public readonly int $status = 422)
    {
        parent::__construct($mensaje);
    }
}
