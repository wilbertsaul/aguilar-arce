<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Caché de consultas DNI / RUC
    |--------------------------------------------------------------------------
    |
    | La tabla `consultas_documento` es neutral: hoy vive en esta base de
    | datos y mañana puede apuntar a la BD compartida `consultas_pe` sin
    | cambiar el código (solo la conexión y CONSULTAS_KEY).
    |
    */

    'cache_key' => env('CONSULTAS_KEY', env('APP_KEY')),

    'ttl_dias' => (int) env('CONSULTAS_TTL_DIAS', 30),

    // Días que se recuerda un DNI/RUC inexistente, para no pagar de nuevo su consulta.
    'ttl_no_encontrado_dias' => (int) env('CONSULTAS_TTL_NO_ENCONTRADO_DIAS', 7),

    /*
    | Límites del simulador público. Una consulta resuelta desde caché no
    | consume cupo ni créditos: solo las consultas nuevas cuentan.
    */
    'por_ip_dia' => (int) env('CONSULTAS_POR_IP_DIA', 2),

    'global_dia' => (int) env('CONSULTAS_GLOBAL_DIA', 50),

    'rafaga_por_minuto' => (int) env('CONSULTAS_RAFAGA_MINUTO', 10),

    /*
    | Límites del simulador de descarga SUNAT (consulta individual real).
    | 1 consulta por día por IP y 10 consultas globales por día.
    */
    'sunat_por_ip_dia' => (int) env('CONSULTAS_SUNAT_POR_IP_DIA', 1),
    'sunat_global_dia' => (int) env('CONSULTAS_SUNAT_GLOBAL_DIA', 10),

    /*
    | Listado por mes (SIRE) de la pagina publica. Comparte el cupo global
    | `sunat_global_dia` con la consulta individual. Solo `sunat_preview_validos`
    | comprobantes se pueden descargar y solo 1 descarga de muestra por listado.
    */
    'sunat_preview_por_ip_ruc_dia' => (int) env('CONSULTAS_SUNAT_PREVIEW_POR_IP_RUC_DIA', 1),
    'sunat_preview_por_pagina' => 10,
    'sunat_preview_validos' => 2,
    // json.pe cobra también los intentos fallidos: tope de intentos de la muestra.
    'sunat_preview_intentos_muestra' => (int) env('CONSULTAS_SUNAT_PREVIEW_INTENTOS_MUESTRA', 2),
    'sunat_preview_ttl_minutos' => (int) env('CONSULTAS_SUNAT_PREVIEW_TTL_MINUTOS', 120),
];
