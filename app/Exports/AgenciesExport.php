<?php

namespace App\Exports;

use App\Services\AgencyService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class AgenciesExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(
        private readonly AgencyService $service,
        private readonly array $filters
    ) {}

    public function collection(): Collection
    {
        return $this->service->items($this->filters);
    }

    public function headings(): array
    {
        return [
            'NOMBRE',
            'LATITUD',
            'LONGITUD',
            'CODIGO BANCO',
            'ULTIMA ACTUALIZACION',
        ];
    }

    public function map($agency): array
    {
        return [
            $agency->name,
            $agency->latitud,
            $agency->longitud,
            $agency->bank_code,
            optional($agency->updated_at)->format('Y-m-d H:i:s'),
        ];
    }
}
