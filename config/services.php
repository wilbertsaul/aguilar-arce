<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    | Consulta DNI / RUC (RENIEC y SUNAT) vía json.pe.
    | Token propio de BYTFACT; no se expone nunca al navegador.
    */
    'jsonpe' => [
        'key' => env('JSONPE_API_KEY'),
        'base_url' => env('JSONPE_BASE_URL', 'https://api.json.pe/api'),
        'timeout' => (int) env('JSONPE_TIMEOUT', 15),
    ],

    /*
    | Listas públicas de SUNAT de sujetos sin capacidad operativa (SSCO).
    | Se revisan una vez al día (comando sunat:ssco).
    */
    'sunat_ssco' => [
        'base_url' => env('SUNAT_SSCO_BASE_URL', 'https://www.sunat.gob.pe/padronesnotificaciones'),
        'archivos' => [
            'ssco' => 'ssco/sujesincapacidadOperativa.xlsx',
            'relacion' => 'relacion-ssco/relacion-ssco.xlsx',
        ],
        'paginas' => [
            'ssco' => 'https://www.sunat.gob.pe/padronesnotificaciones/sujeSinCapacidadOperativa.html',
            'relacion' => 'https://www.sunat.gob.pe/padronesnotificaciones/relacion-ssco.html',
        ],
        'timeout' => (int) env('SUNAT_SSCO_TIMEOUT', 60),
        'max_mb' => 20,
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
