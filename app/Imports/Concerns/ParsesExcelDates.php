<?php

// app/Imports/Concerns/ParsesExcelDates.php

namespace App\Imports\Concerns;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

trait ParsesExcelDates
{
    protected function parseExcelDate($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Ya es DateTime/Carbon
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }

        // Serial numérico de Excel (ej. 45782 => 2025-05-05)
        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($value))->startOfDay();
            } catch (\Throwable) {
                // Fallback: días desde 1899-12-30
                return Carbon::createFromTimestampUTC(((int) $value - 25569) * 86400)->startOfDay();
            }
        }

        // Strings comunes
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'd.m.Y'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, trim((string) $value))->startOfDay();
            } catch (\Throwable) {
            }
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
