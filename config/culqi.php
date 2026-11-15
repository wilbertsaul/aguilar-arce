<?php

return [
    /*
    | Credenciales de la API de pagos Culqi (Yape / tarjeta).
    | En sandbox usa las claves de prueba; en produccion las de produccion.
    */
    'mode' => env('CULQI_MODE', 'sandbox'),
    'base_url' => env('CULQI_BASE_URL', 'https://api.culqi.com'),
    'public_key' => env('CULQI_PUBLIC_KEY', ''),
    'secret' => env('CULQI_SECRET', ''),
    'timeout' => (int) env('CULQI_TIMEOUT', 30),

    /*
    | Tope maximo por transaccion de pago (culquis Yape). En S/.
    */
    'monto_maximo' => (int) env('CULQI_MONTO_MAXIMO', 2000),
];
