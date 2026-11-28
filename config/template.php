<?php

return [
    'toast' => [
        'enabled' => (bool) env('TEMPLATE_TOAST_ENABLED', true),
        'duration_ms' => (int) env('TEMPLATE_TOAST_DURATION_MS', 2000),
        'position' => env('TEMPLATE_TOAST_POSITION', 'top-right'),
    ],
];
