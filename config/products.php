<?php

return [
    'rate_basis' => [
        'default' => 'per_hundred',
        'per_thousand_ramo_slugs' => [
            'accidentes-personales',
            'vida-colectiva',
            'desgravamen',
            'vida',
            'incendio',
            'hogar',
        ],
    ],

    'ramo_aliases' => [
        'desgravamen' => ['desgravamen', 'salud', 'vida-deudores'],
        'salud' => ['desgravamen', 'salud'],
        'vida-deudores' => ['vida-deudores', 'desgravamen'],
        'vida' => ['vida', 'accidentes-personales'],
        'accidentes-personales' => ['accidentes-personales', 'vida'],
        'vida-colectiva' => ['vida-colectiva'],
        'incendio' => ['hogar'],
        'hogar' => ['hogar'],
        'multiriesgo' => ['multiriesgo', 'otros', 'miltirriesgo', 'multirriesgo'],
        'otros' => ['multiriesgo', 'otros'],
        'miltirriesgo' => ['multiriesgo'],
        'multirriesgo' => ['multiriesgo'],
    ],

    'tabs' => [
        'vehicle_layout_ramo_slugs' => ['vehiculos'],
        'ranges_mode' => 'all',
        'deductibles_mode' => 'all',
        'ranges_ramo_slugs' => [],
        'deductibles_ramo_slugs' => [],
        'order' => ['general', 'coverages', 'assistances', 'plans', 'ranges', 'deductibles', 'documents'],
        'labels' => [
            'general' => 'General y Comisiones',
            'coverages' => 'Coberturas',
            'assistances' => 'Asistencias',
            'plans' => 'Planes y Primas',
            'ranges' => 'Rangos y Tasas',
            'deductibles' => 'Deducibles',
            'documents' => 'Documentos',
        ],
    ],

    'ramos' => [
        [
            'slug' => 'salud',
            'name' => 'DESGRAVAMEN',
            'sort' => 5,
            'match_names' => ['DESGRAVAMEN'],
        ],
        [
            'slug' => 'vida-deudores',
            'name' => 'VIDA DEUDORES',
            'sort' => 6,
            'create_if_missing' => true,
        ],
        [
            'slug' => 'vida',
            'name' => 'ACCIDENTES PERSONALES',
            'sort' => 7,
            'match_names' => ['ACCIDENTES PERSONALES'],
        ],
        [
            'slug' => 'vida-colectiva',
            'name' => 'VIDA COLECTIVA',
            'sort' => 8,
            'match_names' => ['VIDA COLECTIVA'],
        ],
        [
            'slug' => 'hogar',
            'name' => 'INCENDIO Y LINEAS ALIADAS',
            'sort' => 2,
            'match_names' => [
                'INCENDIO Y LINEAS ALIADAS',
                'INCENDIO Y LÍNEAS ALIADAS',
            ],
        ],
        [
            'slug' => 'otros',
            'name' => 'MULTIRIESGO',
            'sort' => 9,
            'match_names' => ['MULTIRIESGO', 'MILTIRRIESGO', 'MULTIRRIESGO'],
        ],
    ],

    'product_types' => [
        ['slug' => 'seguro', 'name' => 'Seguro'],
        ['slug' => 'programa-de-asistencia', 'name' => 'Programa de Asistencia'],
    ],

    'channels' => [
        ['slug' => 'telemercadeo', 'name' => 'Telemercadeo'],
        ['slug' => 'app', 'name' => 'App'],
        ['slug' => 'web', 'name' => 'Web'],
        ['slug' => 'ventanilla', 'name' => 'Ventanilla'],
        ['slug' => 'ejecutivo-de-finanzas-integradas', 'name' => 'Ejecutivo de finanzas integradas'],
    ],

    'detail_groups' => [
        'ranges' => [
            'desgravamen' => [
                ['slug' => 'titular-solo', 'name' => 'TITULAR SOLO'],
                ['slug' => 'titular-mas-codeudor', 'name' => 'TITULAR MAS CODEUDOR'],
                ['slug' => 'deudor-solidario', 'name' => 'DEUDOR SOLIDARIO'],
            ],
            'incendio' => [],
            'multiriesgo' => [],
            'vida-deudores' => [
                ['slug' => 'titular-solo', 'name' => 'TITULAR SOLO'],
                ['slug' => 'titular-mas-codeudor', 'name' => 'TITULAR MAS CODEUDOR'],
                ['slug' => 'deudor-solidario', 'name' => 'DEUDOR SOLIDARIO'],
            ],
        ],
        'deductibles' => [
            'desgravamen' => [
                ['slug' => 'titular-solo', 'name' => 'TITULAR SOLO'],
                ['slug' => 'titular-mas-codeudor', 'name' => 'TITULAR MAS CODEUDOR'],
                ['slug' => 'deudor-solidario', 'name' => 'DEUDOR SOLIDARIO'],
            ],
            'vida-deudores' => [
                ['slug' => 'titular-solo', 'name' => 'TITULAR SOLO'],
                ['slug' => 'titular-mas-codeudor', 'name' => 'TITULAR MAS CODEUDOR'],
                ['slug' => 'deudor-solidario', 'name' => 'DEUDOR SOLIDARIO'],
            ],
            'incendio' => [],
            'multiriesgo' => [
                ['slug' => 'incendio', 'name' => 'INCENDIO'],
                ['slug' => 'robo', 'name' => 'ROBO'],
                ['slug' => 'equipo-electronico', 'name' => 'EQUIPO ELECTRONICO'],
            ],
        ],
    ],

    'insurance_types_by_ramo' => [
        'desgravamen' => [
            ['slug' => 'titular-solo', 'name' => 'TITULAR SOLO', 'sort' => 1],
            ['slug' => 'titular-mas-codeudor', 'name' => 'TITULAR MAS CODEUDOR', 'sort' => 2],
            ['slug' => 'deudor-solidario', 'name' => 'DEUDOR SOLIDARIO', 'sort' => 3],
        ],
        'vida-deudores' => [
            ['slug' => 'titular-solo', 'name' => 'TITULAR SOLO', 'sort' => 1],
            ['slug' => 'titular-mas-codeudor', 'name' => 'TITULAR MAS CODEUDOR', 'sort' => 2],
            ['slug' => 'deudor-solidario', 'name' => 'DEUDOR SOLIDARIO', 'sort' => 3],
        ],
        'multiriesgo' => [
            ['slug' => 'incendio', 'name' => 'INCENDIO', 'sort' => 1],
            ['slug' => 'robo', 'name' => 'ROBO', 'sort' => 2],
            ['slug' => 'equipo-electronico', 'name' => 'EQUIPO ELECTRONICO', 'sort' => 3],
        ],
    ],

    'type_slug_aliases' => [
        'deudor-solidario' => ['deudor-solitario'],
    ],

    'provider_branches' => [
        ['slug' => 'cuenca', 'name' => 'Cuenca'],
        ['slug' => 'quito', 'name' => 'Quito'],
        ['slug' => 'guayaquil', 'name' => 'Guayaquil'],
    ],

    'document_types' => [
        'poliza' => [
            'slug' => 'poliza',
            'label' => 'Póliza',
            'placeholder' => 'Campo para Póliza',
            'multiple' => false,
        ],
        'anexo' => [
            'slug' => 'anexo',
            'label' => 'Anexo aclaratorio',
            'placeholder' => 'Campo para Anexos Aclaratorios',
            'multiple' => true,
        ],
    ],

    'commission_input_modes' => [
        ['slug' => 'percent', 'name' => '%'],
        ['slug' => 'amount', 'name' => 'Valor'],
    ],

    'commission_bases' => [
        ['slug' => 'net_premium', 'name' => 'Prima Neta'],
        ['slug' => 'subtotal', 'name' => 'Subtotal'],
    ],

    'commission_sections' => [
        ['slug' => 'channel', 'name' => 'Comisión canal', 'value_field' => 'channel_commission'],
        ['slug' => 'assistance', 'name' => 'Comisión asistencia', 'value_field' => 'assistance_commission'],
        ['slug' => 'gs', 'name' => 'Comisión GS', 'value_field' => 'gs_commission'],
    ],
];
