<?php

return [
    'file_domain' => 'credivehiculos',
    'connection' => 'mysql',
    'account_type' => 'AHO',
    'bank_code' => '0035',
    'operation_code' => 'CO',
    'currency' => 'USD',
    'response_sheet' => 'in',
    'response_headers' => [
        'Item', 'Pais', 'Banco', 'F_Pago', 'Cuenta', 'Contrapartida', 'Identificacion',
        'Referencia', 'Valor', 'N_Docum', 'Moneda', 'Estado', 'Descripcion',
        'Referencia_adicional', 'Id_Sobre',
    ],
    'products' => [
        'VC_9900179' => [
            'status_slug' => ['pendiente-envio-proveedor'],
            'amount_source' => 'plan.total_monthly_premium',
        ],
    ],
];
