<?php

namespace App\Services\Facturacion;

/** Estado del comprobante según el código del CDR (portado de IziPay: ResponseMapper). */
class RespuestaSunat
{
    /**
     * 0 aceptado; 4000+ observaciones (válido); 98/99, 0100-0999, vacío o no
     * numérico (p. ej. "HTTP" de un error HTTP de SUNAT): error (se reintenta);
     * 1000-3999: rechazado (el comprobante no vale).
     */
    public static function estado(?string $codigo): string
    {
        $codigo = trim((string) $codigo);

        // Solo un código numérico puede significar "aceptado": (int) "HTTP" sería 0.
        if ($codigo === '' || ! ctype_digit($codigo)) {
            return 'error';
        }

        $n = (int) $codigo;

        return match (true) {
            $n === 0 => 'aceptado',
            $n >= 4000 => 'observado',
            in_array($n, [98, 99], true) => 'error',
            // 0100-0999: errores del servicio o de acceso (p. ej. clave SOL): se reintenta tras corregir.
            $n >= 100 && $n < 1000 => 'error',
            default => 'rechazado',
        };
    }
}
