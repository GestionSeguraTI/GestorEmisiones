<?php

return [
    'insurers_selectables' => [3, 27, 30],

    'endosos' => [
        'cliente_id' => (int) env('DESGRAVAMEN_ENDOSO_CLIENTE_ID', 216160),
        'asegurado_id' => (int) env('DESGRAVAMEN_ENDOSO_ASEGURADO_ID', 216160),
        'pagador_id' => (int) env('DESGRAVAMEN_ENDOSO_PAGADOR_ID', 216160),
        'ramo_id' => (int) env('DESGRAVAMEN_ENDOSO_RAMO_ID', 11),
        'aseguradora' => env('DESGRAVAMEN_ENDOSO_ASEGURADORA', '1791282264001'),
        'sucursal' => env('DESGRAVAMEN_ENDOSO_SUCURSAL', 'Cuenca'),
        'sponsor' => env('DESGRAVAMEN_ENDOSO_SPONSOR', 'Banco del Austro'),
        'agencia' => env('DESGRAVAMEN_ENDOSO_AGENCIA', 'MATRIZ'),
        'linea_negocio' => env('DESGRAVAMEN_ENDOSO_LINEA_NEGOCIO', 'MASIVOS OBLIGATORIIO DESGRAVAMEN'),
        'commission_percentage' => 12,
        'emission_rights' => 0.50,
    ],

    'tipo_cartera' => [
        'consumo' => 'Consumo',
        'hipotecario' => 'Hipotecario',
    ],

    /*
     * Factores del endoso de consumo.
     * El IVA sigue en 0: el porcentaje y la base imponible están pendientes de validación.
     * Comisión y derechos se leen de endosos.commission_percentage y endosos.emission_rights.
     */
    'consumo' => [
        'premium_divisor' => 1.04,
        'superintendencia_rate' => 0.035,
        'seguro_campesino_rate' => 0.005,
        'iva' => 0,
        'otros' => 0,
    ],

    /*
     * Perfil propio del endoso hipotecario/inmobiliario.
     * No reutiliza los factores de consumo.
     * La cartera es prima neta más recargos. La comisión no entra en la cartera.
     */
    'hipotecario' => [
        'premium_divisor' => 1.04,
        'superintendencia_rate' => 0.035,
        'seguro_campesino_rate' => 0.005,
        'commission_percentage' => 12,
        'emission_rights' => 0.50,
        'iva' => 0,
        'otros' => 0,
    ],
];
