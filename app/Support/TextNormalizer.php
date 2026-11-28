<?php

namespace App\Support;

class TextNormalizer
{
    public static function singleLine(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = preg_replace('/\s+/u', ' ', trim((string) $value));

        return filled($normalized) ? $normalized : null;
    }
}
