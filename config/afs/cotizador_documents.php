<?php

$commonMapping = [
    'values' => [
        'payer_full_name' => ['source' => 'payer.full_name'],
        'payer_identification' => ['source' => 'payer.identification'],
        'owner_full_name' => ['source' => 'owner.full_name'],
        'owner_identification' => ['source' => 'owner.identification'],
        'owner_birth_date' => ['source' => 'owner.birth_date', 'format' => 'date'],
        'owner_residence_address' => ['source' => 'owner.residence_address'],
        'owner_mobile' => ['source' => 'owner.phone'],
        'owner_email' => ['source' => 'owner.email'],
        'payment_method' => ['source' => 'payment_method'],
        'payment_account_number' => ['source' => 'payment.account_number'],
        'payment_financial_entity' => ['source' => 'payment.financial_entity'],
        'payment_account_type' => ['source' => 'payment.account_type'],
        'plan_name' => ['source' => 'plan.display_name'],
        'plan_net_premium' => ['source' => 'plan.net_premium', 'format' => 'currency_usd'],
        'plan_scvs' => ['source' => 'plan.scvs_amount', 'format' => 'currency_usd'],
        'plan_farmer_insurance' => ['source' => 'plan.farmer_insurance_amount', 'format' => 'currency_usd'],
        'plan_issuance_fee' => ['source' => 'plan.issuance_fee', 'format' => 'currency_usd'],
        'plan_total_premium' => ['source' => 'plan.total_premium', 'format' => 'currency_usd'],
    ],
    'rows' => [
        'beneficiary_name' => [
            'source' => 'beneficiaries',
            'columns' => [
                'beneficiary_name' => ['source' => 'name'],
                'beneficiary_identification' => ['source' => 'identification'],
                'beneficiary_address' => ['source' => 'address'],
            ],
        ],
        'coverage_name' => [
            'source' => 'coverages',
            'columns' => [
                'coverage_name' => ['source' => 'name'],
                'coverage_limit' => ['source' => 'limit'],
            ],
        ],
        'deductible_name' => [
            'source' => 'deductibles',
            'columns' => [
                'deductible_name' => ['source' => 'name'],
                'deductible_limit' => ['source' => 'limit'],
            ],
        ],
    ],
];

$applicationMapping = $commonMapping;
$applicationMapping['values'] = array_merge($commonMapping['values'], [
    'document_date' => ['source' => 'document_date', 'format' => 'date'],
]);

$requiredPremiumContext = [
    'plan.net_premium',
    'plan.scvs_amount',
    'plan.farmer_insurance_amount',
    'plan.issuance_fee',
    'plan.total_premium',
];
$requiredPaymentContext = [
    'payment_method',
    'payment.account_number',
    'payment.financial_entity',
    'payment.account_type',
];

$afsDocumentSet = static function (string $productSuffix) use ($commonMapping, $applicationMapping, $requiredPremiumContext, $requiredPaymentContext): array {
    return [
        'cotizacion-vida-socios' => [
            'label' => 'Generar cotización Vida Socios',
            'template' => resource_path('templates/afs/afs-cotizacion-v1.docx'),
            'version' => '1',
            'file_name' => 'cotizacion-vida-socios-'.$productSuffix.'.pdf',
            'document_type' => 'cotizacion_vida_socios_'.$productSuffix,
            'status_slug' => 'pendiente-respaldo',
            'required_sections' => ['owner', 'payment', 'beneficiaries', 'plans'],
            'required_context' => array_merge($requiredPremiumContext, $requiredPaymentContext),
            'mapping' => $commonMapping,
        ],
        'solicitud-vida-socios' => [
            'label' => 'Generar solicitud Vida Socios',
            'template' => resource_path('templates/afs/afs-solicitud-v1.docx'),
            'version' => '1',
            'file_name' => 'solicitud-vida-socios-'.$productSuffix.'.pdf',
            'document_type' => 'solicitud_vida_socios_'.$productSuffix,
            'status_slug' => 'pendiente-respaldo',
            'required_sections' => ['owner', 'payment', 'beneficiaries', 'plans'],
            'required_context' => array_merge($requiredPremiumContext, $requiredPaymentContext),
            'mapping' => $applicationMapping,
        ],
    ];
};

return [
    'costs' => [
        'scvs_rate' => 0.035,
        'farmer_insurance_rate' => 0.005,
        'issuance_fee_strategy' => 'reconcile_to_total',
    ],
    'products' => [
        'VC_9900179' => [
            'documents' => [
                'respaldo-tranquilidad' => [
                    'label' => 'Imprimir solicitud de seguro',
                    'template' => resource_path('templates/afs/respaldo-tranquilidad-v1.docx'),
                    'version' => '1',
                    'file_name' => 'solicitud-respaldo-tranquilidad.pdf',
                    'document_type' => 'solicitud_respaldo_tranquilidad',
                    'status_slug' => 'pendiente-respaldo',
                    'required_sections' => [
                        'owner',
                        'payment',
                        'beneficiaries',
                        'insurability',
                        'plans',
                    ],
                    'mapping' => [
                      'values' => [
                        'payer_full_name' => ['source' => 'payer.full_name'],
                        'payer_identification' => ['source' => 'payer.identification'],
                        'owner_first_surname' => ['source' => 'owner.first_surname'],
                        'owner_second_surname' => ['source' => 'owner.second_surname'],
                        'owner_full_name' => ['source' => 'owner.full_name'],
                        'owner_identification' => ['source' => 'owner.identification'],
                        'owner_marital_status' => ['source' => 'owner.marital_status'],
                        'owner_gender' => ['source' => 'owner.gender'],
                        'owner_birth_date' => ['source' => 'owner.birth_date', 'format' => 'date'],
                        'owner_nationality' => ['source' => 'owner.nationality'],
                        'owner_birth_place' => ['source' => 'owner.birth_place'],
                        'owner_occupation' => ['source' => 'owner.occupation'],
                        'owner_income' => ['source' => 'owner.income', 'format' => 'currency_ec'],
                        'owner_residence_address' => ['source' => 'owner.residence_address'],
                        'owner_office_address' => ['source' => 'owner.office_address'],
                        'owner_residence_phone' => ['source' => 'owner.residence_phone'],
                        'owner_mobile' => ['source' => 'owner.phone'],
                        'owner_email' => ['source' => 'owner.email'],
                        'owner_office_phone' => ['source' => 'owner.office_phone'],
                        'insurability_answer' => ['source' => 'insurability.answer', 'format' => 'yes_no'],
                        'insurability_details' => ['source' => 'insurability.details'],
                        'plan_name' => ['source' => 'plan.name'],
                        'plan_net_monthly_premium' => ['source' => 'plan.net_monthly_premium', 'format' => 'currency_usd'],
                        'plan_total_monthly_premium' => ['source' => 'plan.total_monthly_premium', 'format' => 'currency_usd'],
                        'payment_method' => ['source' => 'payment_method'],
                        'document_date' => ['source' => 'document_date', 'format' => 'date'],
                      ],
                      'rows' => [
                        'beneficiary_name' => [
                            'source' => 'beneficiaries',
                            'columns' => [
                                'beneficiary_name' => ['source' => 'name'],
                                'beneficiary_participation' => ['source' => 'participation'],
                                'beneficiary_identification' => ['source' => 'identification'],
                                'beneficiary_kinship' => ['source' => 'kinship'],
                                'beneficiary_phone' => ['source' => 'phone'],
                                'beneficiary_address' => ['source' => 'address'],
                            ],
                        ],
                        'coverage_name' => [
                            'source' => 'coverages',
                            'columns' => [
                                'coverage_name' => ['source' => 'name'],
                                'coverage_limit' => ['source' => 'limit'],
                            ],
                        ],
                        'assistance_name' => [
                            'source' => 'assistances',
                            'columns' => [
                                'assistance_name' => ['source' => 'name'],
                                'assistance_limit' => ['source' => 'limit'],
                            ],
                        ],
                      ],
                    ],
                ],
            ],
        ],
        'AFS-SEPREVI-EEUU' => [
            'documents' => $afsDocumentSet('eeuu'),
        ],
        'AFS-SEPREVI-ESPANA' => [
            'documents' => $afsDocumentSet('espana'),
        ],
    ],
];
