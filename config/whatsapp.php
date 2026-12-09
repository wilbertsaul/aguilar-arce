<?php

return [

    /*
    |--------------------------------------------------------------------------
    | WhatsApp (WAHA - WhatsApp HTTP API, devlike.pro)
    |--------------------------------------------------------------------------
    |
    | Servidor WAHA propio de este proyecto (no el de otros sistemas). Cada
    | empresa vincula su número escaneando un QR: una sesión WAHA por empresa.
    | Desde WAHA 2026.6.1 la imagen gratuita admite varias sesiones y archivos.
    | Sin WHATSAPP_BASE_URL y WHATSAPP_API_KEY el envío queda desactivado.
    |
    */

    'base_url' => env('WHATSAPP_BASE_URL'),

    'api_key' => env('WHATSAPP_API_KEY'),

    'timeout' => (int) env('WHATSAPP_TIMEOUT', 20),

    'default_country_code' => env('WHATSAPP_DEFAULT_COUNTRY_CODE', '51'),

    // Tope de mensajes por empresa y minuto: protege el número de bloqueos por spam.
    'por_minuto' => (int) env('WHATSAPP_POR_MINUTO', 20),

];
