<?php

namespace App\Exports;

use App\Services\Nps\NpsPromotoriaResultsService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class NpsPromotoriaResultsExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(
        private readonly NpsPromotoriaResultsService $service,
        private readonly array $filters
    ) {}

    public function collection(): Collection
    {
        return $this->service->allItems($this->filters);
    }

    public function headings(): array
    {
        return ['TIPO', 'NPS ID', 'PROMOTORÍA', 'AGENCIA', 'IDENTIFICACIÓN', 'PROMOTOR', 'FECHA', 'PREGUNTA', 'RESPUESTA'];
    }

    public function map($row): array
    {
        return [
            $row->question_type_id,
            $row->nps_id,
            $row->provider_name,
            $row->agency_name,
            $row->identificacion,
            $row->promoter_name,
            $row->created_at,
            $row->question_text,
            $row->answer,
        ];
    }
}
