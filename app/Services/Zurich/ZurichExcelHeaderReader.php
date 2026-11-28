<?php

namespace App\Services\Zurich;

use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\Storage;

class ZurichExcelHeaderReader
{
    public static function read(string $storedPath): array
    {
        $spreadsheet = IOFactory::load(Storage::path($storedPath));
        $sheet = $spreadsheet->getActiveSheet();

        // Leer SOLO la fila 1 (A1 → ...)
        $row = $sheet->rangeToArray(
            'A1:' . $sheet->getHighestColumn() . '1',
            null,
            true,
            false
        );

        // Limpia valores nulos
        return array_values(array_filter($row[0], fn ($v) => trim((string)$v) !== ''));
    }
}
