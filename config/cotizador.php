<?php

return [
    'permission' => 'cotizador.view',

    'app_sponsor_slug' => env('APP_SPONSOR_SLUG', 'afs'),

    'channel_slugs' => [
        'hall-bancario',
        'ejecutivos-credivehiculos',
    ],

    'products' => [
        'VC_9900179' => [
            'icon' => 'car',
            'tabs' => [
                [
                    'key'      => 'initial',
                    'label'    => 'Datos iniciales',
                    'submit'   => 'initial',
                    'requires' => null,
                    'sections' => ['owner', 'beneficiaries', 'insurability', 'payment'],
                ],
                [
                    'key'      => 'plans',
                    'label'    => 'Planes',
                    'submit'   => 'plan',
                    'requires' => 'quotation',
                    'sections' => ['plans'],
                ],
                [
                    'key'      => 'summary',
                    'label'    => 'Resumen',
                    'submit'   => null,
                    'requires' => 'plan',
                    'sections' => ['summary', 'attachments', 'document_generation', 'sise'],
                ],
            ],
        ],
        'AFS-SEPREVI-EEUU' => [
            'icon' => 'hand-holding-heart',
            'tabs' => [
                [
                    'key'      => 'initial',
                    'label'    => 'Datos iniciales',
                    'submit'   => 'initial',
                    'requires' => null,
                    'sections' => ['owner', 'beneficiaries', 'insurability', 'payment'],
                ],
                [
                    'key'      => 'plans',
                    'label'    => 'Planes',
                    'submit'   => 'plan',
                    'requires' => 'quotation',
                    'sections' => ['plans'],
                ],
                [
                    'key'      => 'summary',
                    'label'    => 'Resumen',
                    'submit'   => null,
                    'requires' => 'plan',
                    'sections' => ['summary', 'attachments', 'document_generation', 'sise'],
                ],
            ],
        ],
        'AFS-SEPREVI-ESPANA' => [
            'icon' => 'heart-pulse',
            'tabs' => [
                [
                    'key'      => 'initial',
                    'label'    => 'Datos iniciales',
                    'submit'   => 'initial',
                    'requires' => null,
                    'sections' => ['owner', 'beneficiaries', 'insurability', 'payment'],
                ],
                [
                    'key'      => 'plans',
                    'label'    => 'Planes',
                    'submit'   => 'plan',
                    'requires' => 'quotation',
                    'sections' => ['plans'],
                ],
                [
                    'key'      => 'summary',
                    'label'    => 'Resumen',
                    'submit'   => null,
                    'requires' => 'plan',
                    'sections' => ['summary', 'attachments', 'document_generation', 'sise'],
                ],
            ],
        ],
    ],
];
