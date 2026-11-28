<?php

return [
    'access' => [
        'cartera' => [
            'permission'   => 'crm.status.cartera',
            'status_slugs' => ['cerrado', 'finalizado', 'cobrado'],
        ],
    ],

    'dashboard' => [
        'closed_status_slugs'   => ['finalizado'],
        'open_status_slugs'     => ['prospecto', 'contactado', 'ganado', 'emitido', 'cobrado', 'cerrado'],
        'gestion_status_slugs'  => ['prospecto', 'contactado', 'cotizado', 'esperando-respuesta'],
        'lost_status_slugs'     => ['perdido'],
        'inactive_status_slugs' => ['perdido', 'cancelado', 'anulado'],
        'analytics'             => [
            'losses' => [
                'cause_limit' => 6,
            ],
        ],
        'alerts' => [
            'status_slugs' => [
                'prospecto',
                'contactado',
                'cotizado',
                'esperando-respuesta',
            ],
            'levels' => [
                [
                    'daysRemaining' => ['min' => null, 'max' => -1],
                    'tag'           => 'VENCIDO',
                    'slug_tag'      => 'overdue',
                ],
                [
                    'daysRemaining' => ['min' => 0, 'max' => 15],
                    'tag'           => 'CRÍTICO',
                    'slug_tag'      => 'critical',
                ],
                [
                    'daysRemaining' => ['min' => 16, 'max' => 30],
                    'tag'           => 'ALERTA',
                    'slug_tag'      => 'alert',
                ],
                [
                    'daysRemaining' => ['min' => 31, 'max' => null],
                    'tag'           => 'A TIEMPO',
                    'slug_tag'      => 'on_time',
                ],
            ],
        ],
        'executive_commission_rates' => [
            'default'             => 0,
            'business_categories' => [
                'negocios-directos' => [
                    'nuevo'      => 22,
                    'renovacion' => 12,
                    'default'    => 22,
                ],
                'retenidos' => [
                    'nuevo'      => 22,
                    'renovacion' => 12,
                    'default'    => 22,
                ],
                'referidos-banca-seguros' => [
                    'nuevo'                  => 12,
                    'renovacion'             => 7,
                    'pronto-pago-nuevo'      => 12,
                    'pronto-pago-renovacion' => 7,
                    'default'                => 12,
                ],
                'referidos-banco-austro' => [
                    'nuevo'      => 12,
                    'renovacion' => 7,
                    'default'    => 12,
                ],
                'referidos-gestion-segura' => [
                    'nuevo'      => 12,
                    'renovacion' => 7,
                    'default'    => 12,
                ],
                'campania-ba' => [
                    'default'    => 12,
                    'nuevo'      => 12,
                    'renovacion' => 7,
                ],
            ],
        ],
    ],

    'campaign_business_category_slug' => 'campania-ba',

    'conditional_fields' => [
        'application_number' => [
            'label'        => 'Número de aplicación',
            'type'         => 'text',
            'max_length'   => 255,
            'visible_when' => [
                'ramo_slugs'              => ['transporte'],
                'status_slugs'            => ['emitido','cobrado','cerrado','finalizado'],
                'business_category_slugs' => [],
                'opportunity_type_slugs'  => [],
            ],
        ],
    ],

    'status_requirements' => [
        'perdido' => [
            'lost_reason',
        ],
        'emitido' => [
            'valid_from',
            'valid_to',
            'client_payment_date',
            'accounting_document_type',
            'accounting_document_number',
            'policy_issued_at',
            'policy_number',
            'endorsement_number',
        ],
        'cobrado' => [
            'valid_from',
            'valid_to',
            'client_payment_date',
            'accounting_document_type',
            'accounting_document_number',
            'policy_issued_at',
            'policy_number',
            'endorsement_number',
        ],
        'cerrado' => [
            'valid_from',
            'valid_to',
            'client_payment_date',
            'accounting_document_type',
            'accounting_document_number',
            'policy_issued_at',
            'policy_number',
            'endorsement_number',
        ],
        'finalizado' => [
            'valid_from',
            'valid_to',
            'client_payment_date',
            'accounting_document_type',
            'accounting_document_number',
            'policy_issued_at',
            'policy_number',
            'endorsement_number',
            'actual_completed_at',
        ],
    ],

    'audit' => [
        'fields' => [
            'commission_percentage' => [
                'label'    => 'Comisión %',
                'type'     => 'percentage',
                'decimals' => 4,
            ],
            'net_premium' => [
                'label'    => 'Prima neta',
                'type'     => 'currency',
                'decimals' => 2,
            ],
        ],
    ],

    'documents' => [
        'payment_type_slug' => 'documento-pago',
        'types'             => [
            'carta-presentacion' => [
                'label'         => 'Carta de presentación',
                'multiple'      => false,
                'max_files'     => 1,
                'keep_previous' => true,
                'max_kb'        => 2048,
                'mimes'         => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
            ],
            'copia-agente' => [
                'label'         => 'Copia Agente',
                'multiple'      => false,
                'max_files'     => 1,
                'keep_previous' => true,
                'max_kb'        => 2048,
                'mimes'         => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
            ],
            'poliza-cliente' => [
                'label'         => 'Póliza cliente',
                'multiple'      => false,
                'max_files'     => 1,
                'keep_previous' => true,
                'max_kb'        => 2048,
                'mimes'         => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
            ],
            'documento-vinculacion' => [
                'label'         => 'Documento de vinculación',
                'multiple'      => false,
                'max_files'     => 1,
                'keep_previous' => true,
                'max_kb'        => 2048,
                'mimes'         => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
            ],
            'documento-pago' => [
                'label'         => 'Documento de pago',
                'multiple'      => false,
                'max_files'     => 1,
                'keep_previous' => true,
                'max_kb'        => 2048,
                'mimes'         => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
            ],
            'factura' => [
                'label'         => 'Factura',
                'multiple'      => false,
                'max_files'     => 1,
                'keep_previous' => true,
                'max_kb'        => 2048,
                'mimes'         => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
            ],
        ],
        'status_requirements' => [
            'cobrado' => [
                'required' => ['documento-pago'],
                'optional' => [],
            ],
            'cerrado' => [
                'required' => [],
                'optional' => ['documento-pago'],
            ],
            'finalizado' => [
                'required' => ['poliza-cliente','documento-pago'],
                'optional' => ['documento-vinculacion', 'carta-presentacion', 'copia-agente', 'factura'],
            ],
        ],
    ],

    'accounting_document_types' => [
        'factura'      => 'Factura',
        'nota_credito' => 'Nota de crédito',
    ],

    'identification_types' => [
        'cedula'    => 'Cédula',
        'ruc'       => 'RUC',
        'pasaporte' => 'Pasaporte',
    ],

    'attachment' => [
        'max_kb' => 2048,
        'mimes'  => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx'],
    ],

];
