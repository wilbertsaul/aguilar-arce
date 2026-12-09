<?php

return [
    /*
    | Presupuesto mensual de creditos json.pe por funcion.
    | Total recomendado: 20.000 (1 plan).
    */
    'presupuesto' => [
        'facturador' => (int) env('JSONPE_PRESUPUESTO_FACTURADOR', 2000),
        // Sistema de facturación: consultas DNI/RUC de los clientes con plan.
        'facturacion' => (int) env('JSONPE_PRESUPUESTO_FACTURACION', 5000),
        'descarga_simulador' => (int) env('JSONPE_PRESUPUESTO_SIMULADOR', 3000),
        'descarga_cliente' => (int) env('JSONPE_PRESUPUESTO_CLIENTE', 15000),
        'lote' => (int) env('JSONPE_PRESUPUESTO_LOTE', 15000),
    ],

    /*
    | Créditos al mes del plan contratado en json.pe (Básico 20.000, Profesional
    | 50.000, Enterprise 150.000). El admin avisa cuando los cupos vendidos se acercan.
    */
    'capacidad_mes' => (int) env('JSONPE_CAPACIDAD_MES', 20000),

    /*
    | TTL del cache de comprobantes (dias).
    */
    'cache_comprobantes_dias' => (int) env('JSONPE_CACHE_COMPROBANTES_DIAS', 30),

    /*
    | Costo en creditos json.pe por llamada (confirmar contra la tarifa vigente
    | de json.pe). /sunat/xml devuelve un ZIP con el XML y normalmente el CDR.
    | Los flujos publicos no llaman a /sunat/pdf: el PDF se genera desde el XML.
    */
    'costo_xml' => (int) env('JSONPE_COSTO_XML', 10),
    'costo_pdf' => (int) env('JSONPE_COSTO_PDF', 10),
];
