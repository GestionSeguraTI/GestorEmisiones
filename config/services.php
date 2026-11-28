<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain'   => env('MAILGUN_DOMAIN'),
        'secret'   => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme'   => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key'    => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'teams' => [
        'webhook_url' => env('SINIESTROS_TEAMS_WEBHOOK_URL'),
    ],
    'datofast' => [
        'base_url'   => env('DATOMALL_URL'),
        'username'   => env('DATOMALL_USER'),
        'password'   => env('DATOMALL_PASS'),
        'timeout'    => env('DATOfAST_TIMEOUT', 15),
        'cache_days' => env('DATOfAST_CACHE_DAYS', 90),
    ],
    'sunidos' => [
        'base_url'               => env('SUNIDOS_BASE_URL', 'https://ovpruebas.sunidos.fin.ec'),
        'token_path'             => env('SUNIDOS_TOKEN_PATH', '/api/token/'),
        'claims_path'            => env('SUNIDOS_CLAIMS_PATH', '/consultar-siniestros-clientes'),
        'save_client_path'       => env('SUNIDOS_SAVE_CLIENT_PATH', '/guardar_cliente'),
        'policy_path'            => env('SUNIDOS_POLICY_PATH', '/ws_integracion_poliza'),
        'insurer_id'             => (int) env('SUNIDOS_INSURER_ID', 3),
        'username'               => env('SUNIDOS_USERNAME'),
        'password'               => env('SUNIDOS_PASSWORD'),
        'bootstrap_bearer_token' => env('SUNIDOS_BOOTSTRAP_BEARER_TOKEN'),
        'timeout'                => (int) env('SUNIDOS_TIMEOUT', 15),
        'retry_times'            => (int) env('SUNIDOS_RETRY_TIMES', 2),
        'retry_sleep_ms'         => (int) env('SUNIDOS_RETRY_SLEEP_MS', 300),
        'tls_verify'             => env('SUNIDOS_CA_BUNDLE')
            ?: filter_var(env('SUNIDOS_VERIFY_SSL', true), FILTER_VALIDATE_BOOL),
        'token_cache_key'    => env('SUNIDOS_TOKEN_CACHE_KEY', 'sunidos:claims:access_token'),
        'token_ttl_fallback' => (int) env('SUNIDOS_TOKEN_TTL_FALLBACK', 3300),
    ],

    'm360_proxy' => [
        'url'     => env('M360_PROXY_URL'),
        'timeout' => (int) env('M360_PROXY_TIMEOUT', 30),
    ],

    'm360_test_proxy' => [
        'url'     => env('M360_TEST_PROXY_URL'),
        'timeout' => (int) env('M360_TEST_PROXY_TIMEOUT', 30),
    ],

    'tandicorp' => [
        'base_url'   => env('TANDICORP_BASE_URL', 'https://config-gestion.tandicorp.com/api/brokerdo/massive'),
        'session_id' => env('TANDICORP_SESSION_ID'),
        'timeout'    => (int) env('TANDICORP_TIMEOUT', 30),
    ],

];
