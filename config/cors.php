<?php
return [

    // Asegúrate de incluir las rutas de autenticación
    'paths' => ['api/*', 'login', 'logout', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // SOLO permite el origen del frontend
    'allowed_origins' => ['http://localhost:5173'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // ¡Debes activar esto para usar cookies (conCredentials)!
    'supports_credentials' => true,

];
