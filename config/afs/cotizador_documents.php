<?php

return [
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
    ],
];
