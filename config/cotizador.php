<?php

return [
    'permission' => 'cotizador.view',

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
    ],
];
