<?php

/*
|--------------------------------------------------------------------------
| Landing pública (ruta "/")
|--------------------------------------------------------------------------
| Datos de contenido de la página de inicio. Los valores de los planes son
| los de la maqueta; los marcados como PROVISIONAL deben confirmarse con el
| área comercial antes de salir a producción.
*/

$plans = [
    // PROVISIONAL: solo el Plan II viene en la maqueta.
    ['key' => 'I', 'label' => 'Plan I', 'life' => 15000, 'premium' => 189.90, 'hospitalization' => 2000, 'emergencies' => 500, 'repatriation' => 4000],
    ['key' => 'II', 'label' => 'Plan II', 'life' => 30000, 'premium' => 366.57, 'hospitalization' => 4000, 'emergencies' => 1000, 'repatriation' => 6000],
    // PROVISIONAL
    ['key' => 'III', 'label' => 'Plan III', 'life' => 50000, 'premium' => 589.00, 'hospitalization' => 6000, 'emergencies' => 2000, 'repatriation' => 8000],
    // PROVISIONAL
    ['key' => 'IV', 'label' => 'Plan IV', 'life' => 75000, 'premium' => 845.00, 'hospitalization' => 8000, 'emergencies' => 3000, 'repatriation' => 10000],
];

return [
    // Correo al que apuntan los botones "Contacto" y "Habla con un asesor".
    'contact_email' => env('LANDING_CONTACT_EMAIL', 'soporte@gestionsegura.com.ec'),

    'contact_subject' => env('LANDING_CONTACT_SUBJECT', 'Información sobre planes de protección AFS'),

    'contact_body' => env(
        'LANDING_CONTACT_BODY',
        'Hola, quiero información sobre los planes de protección de AFS.'
    ),

    'countries' => [
        ['key' => 'us', 'label' => 'Estados Unidos', 'flag' => 'us'],
        ['key' => 'es', 'label' => 'España', 'flag' => 'es'],
    ],

    // Por ahora ambos países comparten los mismos planes.
    'plans' => [
        'us' => $plans,
        'es' => $plans,
    ],

    'stats' => [
        ['icon' => 'calendar', 'value' => '25+', 'label' => 'años de trayectoria'],
        ['icon' => 'location', 'value' => '16', 'label' => 'oficinas'],
        ['icon' => 'users', 'value' => '5', 'label' => 'estados de EE. UU.'],
    ],

    // PROVISIONAL: textos de respuesta pendientes de validar.
    'faqs' => [
        [
            'question' => '¿Quiénes pueden acceder a estos seguros?',
            'answer'   => 'Están pensados para la comunidad ecuatoriana residente en Estados Unidos y España. Un asesor te confirmará los requisitos de elegibilidad.',
        ],
        [
            'question' => '¿Qué coberturas incluye el seguro?',
            'answer'   => 'Incluye protección de vida, renta por hospitalización, emergencias médicas y repatriación a Ecuador. El detalle varía según el plan que elijas.',
        ],
    ],
];
