<?php

namespace App\Services\Zurich;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ZurichFeedResultExport implements FromArray, WithHeadings
{
    public function __construct(
        private readonly array $rows,
        private readonly array $headings
    ) {}

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return array_map(
            fn ($row) => array_values($row),
            $this->rows
        );
    }
}
