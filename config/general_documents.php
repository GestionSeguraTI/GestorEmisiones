<?php

return [
    'soffice_binary' => env('SOFFICE_BINARY', 'soffice'),
    'conversion_timeout_seconds' => (int) env('DOCX_PDF_TIMEOUT_SECONDS', 120),
    'max_template_bytes' => (int) env('DOCX_MAX_TEMPLATE_BYTES', 20971520),
];
