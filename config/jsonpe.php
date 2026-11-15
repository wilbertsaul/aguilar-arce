<?php

return [
    /*
    | Presupuesto mensual de creditos json.pe por funcion.
    | Total recomendado: 20.000 (1 plan).
    */
    'presupuesto' => [
        'facturador' => (int) env('JSONPE_PRESUPUESTO_FACTURADOR', 2000),
        'descarga_simulador' => (int) env('JSONPE_PRESUPUESTO_SIMULADOR', 3000),
        'descarga_cliente' => (int) env('JSONPE_PRESUPUESTO_CLIENTE', 15000),
        'lote' => (int) env('JSONPE_PRESUPUESTO_LOTE', 15000),
    ],

    /*
    | TTL del cache de comprobantes (dias).
    */
    'cache_comprobantes_dias' => (int) env('JSONPE_CACHE_COMPROBANTES_DIAS', 30),
];
