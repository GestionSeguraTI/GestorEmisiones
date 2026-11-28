<?php

namespace App\Services\Zurich;

use Closure;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Row;

class ZurichFeedChunkImport implements OnEachRow, WithHeadingRow, WithChunkReading
{
    public function __construct(
        private readonly Closure $onRow,
        private readonly int $headingRow = 1,
        private readonly int $chunkSize = 500,
    ) {}

    public function headingRow(): int
    {
        return $this->headingRow;
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    public function onRow(Row $row): void
    {
        // toArray() => keys snake_case por default
        ($this->onRow)($row->toArray());
    }
}
