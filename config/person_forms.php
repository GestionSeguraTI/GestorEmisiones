<?php

$payerFields = [
    'identification_type_id' => [
        'label'                   => 'Tipo identificación',
        'required'                => true,
        'type'                    => 'select',
        'catalog'                 => 'documentTypes',
        'select_first_by_default' => true,
    ],
    'identification' => [
        'label'     => 'Identificación',
        'required'  => true,
        'type'      => 'text',
        'transform' => 'uppercase',
    ],
    'first_name' => [
        'label'     => 'Primer Nombre',
        'required'  => true,
        'type'      => 'text',
        'transform' => 'uppercase',
    ],
    'middle_name' => [
        'label'     => 'Segundo Nombre',
        'required'  => false,
        'type'      => 'text',
        'transform' => 'uppercase',
    ],
    'first_surname' => [
        'label'     => 'Primer Apellido',
        'required'  => true,
        'type'      => 'text',
        'transform' => 'uppercase',
    ],
    'second_surname' => [
        'label'     => 'Segundo Apellido',
        'required'  => false,
        'type'      => 'text',
        'transform' => 'uppercase',
    ],
    'birth_date' => [
        'label'      => 'Fecha Nacimiento',
        'required'   => true,
        'type'       => 'date',
        'break' => 'after',
        'validation' => [
            'hint'    => 'Edad máxima permitida: 60 años.',
            'message' => 'La fecha de nacimiento no puede corresponder a una persona mayor de 60 años.',
        ],
    ],
    'marital_status_id' => [
        'label'    => 'Estado Civil',
        'required' => true,
        'type'     => 'select',
        'catalog'  => 'maritalStatuses',
    ],
    'gender_id' => [
        'label'                   => 'Género',
        'required'                => true,
        'type'                    => 'select',
        'catalog'                 => 'genders',
        'select_first_by_default' => true,
    ],
    'residence_phone' => [
        'label'      => 'Teléfono Residencia',
        'required'   => false,
        'type'       => 'tel',
        'validation' => [
            'digits'     => true,
            'max_length' => 9,
            'hint'       => 'Máximo 9, solo números.',
            'message'    => 'El teléfono de residencia debe contener solo números y máximo 9 dígitos.',
        ],
    ],
    'phone' => [
        'label'      => 'Celular',
        'required'   => true,
        'type'       => 'tel',
        'validation' => [
            'digits'     => true,
            'min_length' => 10,
            'max_length' => 10,
            'hint'       => 'Máximo 10 dígitos, solo números.',
            'message'    => 'El celular debe contener exactamente 10 dígitos numéricos.',
        ],
    ],
    'email' => [
        'label'    => 'Correo electrónico',
        'required' => true,
        'type'     => 'email',
        'validation' => [
            'hint'    => 'Ej: correo@servidor.com',
        ],
    ],
    'residence_address' => [
        'label'      => 'Dirección Residencia',
        'required'   => true,
        'type'       => 'textarea',
        'wide'       => false,
        'transform'  => 'uppercase',
        'validation' => [
            'min_length' => 15,
            'hint'       => 'Mínimo 15 caracteres.',
            'message'    => 'La dirección de residencia debe tener al menos 15 caracteres.',
        ],
    ],
];

$clientFields = [

    ...$payerFields,

    'residence_province_id' => [
        'label'    => 'Provincia Residencia',
        'required' => true,
        'type'     => 'select',
        'catalog'  => 'residenceProvinces',
    ],
    'residence_city_id' => [
        'label'    => 'Ciudad Residencia',
        'required' => true,
        'type'     => 'select',
        'catalog'  => 'cities',
    ],
    'birth_date' => [
        'label'      => 'Fecha Nacimiento',
        'required'   => true,
        'type'       => 'date',
        'validation' => [
                    'max_age' => 60,
                    'hint'    => 'Edad máxima permitida: 60 años.',
                    'message' => 'La fecha de nacimiento no puede corresponder a una persona mayor de 60 años.',
                ],
    ],

    'nationality' => [
        'label'     => 'Nacionalidad',
        'required'  => true,
        'type'      => 'text',
        'transform' => 'uppercase',
    ],
    'birth_country_id' => [
        'label'    => 'País Nacimiento',
        'required' => true,
        'type'     => 'select',
        'catalog'  => 'countries',
    ],
    'birth_province_id' => [
        'label'    => 'Provincia Nacimiento',
        'required' => true,
        'allow_empty_when_no_options' => true,
        'type'     => 'select',
        'catalog'  => 'provinces',
    ],
    'birth_city_id' => [
        'label'    => 'Ciudad Nacimiento',
        'break' => 'after',
        'required' => true,
        'allow_empty_when_no_options' => true,
        'type'     => 'select',
        'catalog'  => 'cities',
    ],
    'occupation_id' => [
        'label'    => 'Ocupación',
        'required' => true,
        'type'     => 'select',
        'catalog'  => 'occupations',
    ],
    'income' => [
        'label'    => 'Ingresos',
        'required' => true,
        'type'     => 'number',
    ],

    'office_phone' => [
        'label'      => 'Teléfono Oficina',
        'required'   => true,
        'type'       => 'tel',
        'validation' => [
            'digits'     => true,
            'max_length' => 9,
            'hint'       => 'Máximo 9 dígitos, solo números.',
            'message'    => 'El teléfono de oficina debe contener solo números y máximo 9 dígitos.',
        ],
    ],
    'office_address' => [
        'label'      => 'Dirección Oficina',
        'required'   => false,
        'type'       => 'textarea',
        'transform'  => 'uppercase',
        'validation' => [
            'min_length' => 15,
            'hint'       => 'Mínimo 15 caracteres.',
            'message'    => 'La dirección de oficina debe tener al menos 15 caracteres.',
        ],
    ],

];



return [
    'owner' => [
        'title'  => 'Datos del propietario',
        'fields' => $clientFields,
    ],
    'payer' => [
        'title'  => 'Datos del pagador',
        'order' => [
            'identification_type_id',    
            'identification',         
            'first_name',
            'middle_name',
            'first_surname',
            'second_surname',
            'birth_date',
            'marital_status_id',
            'gender_id',
            'residence_phone',
            'phone',
            'email',
            'residence_address',
        ],
        'fields' => $payerFields,
    ],
    'beneficiary' => [
        'title' => 'Datos personales',
        'order' => [
            'identification_type_id',
            'identification',
            'first_name',
            'first_surname',
            'birth_date',
            'gender_id',
            'phone',
            'residence_address',
        ],
        'fields' => [
            'identification_type_id' => [
                'label' => 'Tipo identificación',
                'required' => true,
                'type' => 'select',
                'catalog' => 'documentTypes',
                'select_first_by_default' => true,
            ],
            'identification' => [
                'label' => 'Identificación',
                'required' => true,
                'type' => 'text',
                'transform' => 'uppercase',
            ],
            'first_name' => [
                'label' => 'Nombres',
                'required' => true,
                'type' => 'text',
                'transform' => 'uppercase',
            ],
            'first_surname' => [
                'label' => 'Apellidos',
                'required' => true,
                'type' => 'text',
                'transform' => 'uppercase',
            ],
            'birth_date' => [
                'label' => 'Fecha nacimiento',
                'required' => true,
                'type' => 'date',
            ],
            'gender_id' => [
                'label' => 'Sexo',
                'required' => true,
                'type' => 'select',
                'catalog' => 'genders',
                'select_first_by_default' => true,
            ],
            'phone' => [
                'label' => 'Celular',
                'required' => true,
                'type' => 'tel',
                'validation' => [
                    'digits' => true,
                    'min_length' => 10,
                    'max_length' => 10,
                    'hint' => 'Ingrese 10 dígitos.',
                    'message' => 'El celular debe contener exactamente 10 dígitos numéricos.',
                ],
            ],
            'residence_address' => [
                'label' => 'Dirección',
                'required' => true,
                'type' => 'textarea',
                'transform' => 'uppercase',
            ],
        ],
    ],
];
