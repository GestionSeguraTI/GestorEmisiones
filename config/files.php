<?php

return [
    'default_disk' => env('FILES_DEFAULT_DISK', env('FILESYSTEM_DISK', 'local')),

    'domains' => [
        'crm' => [
            'disk' => env('FILES_CRM_DISK', env('FILES_DEFAULT_DISK', 'local')),
            'base_path' => 'crm',
        ],
        'credivehiculos' => [
            'disk' => env('FILES_CREDIVEHICULOS_DISK', env('FILES_DEFAULT_DISK', 'local')),
            'base_path' => 'credivehiculos',
        ],
        'products' => [
            'disk' => env('FILES_PRODUCTS_DISK', env('FILES_DEFAULT_DISK', 'local')),
            'base_path' => 'products',
        ],
        'promotoria' => [
            'disk' => env('FILES_PROMOTORIA_DISK', env('FILES_DEFAULT_DISK', 'local')),
            'base_path' => 'promotoria',
        ],
        'desgravamen' => [
            'disk' => env('FILES_DESGRAVAMEN_DISK', env('FILES_DEFAULT_DISK', 'local')),
            'base_path' => 'desgravamen',
        ],
        'payment_orders' => [
            'disk' => env(
                'FILES_PAYMENT_ORDERS_DISK',
                env('FILES_DEFAULT_DISK', 'local')
            ),
            'base_path' => 'payment_orders',
        ],
    ],
];
